<?php

namespace App\Services\Attachments;

use App\Models\Attachment;
use App\Models\AttachmentProblem;
use App\Models\FileCheckRun;
use App\Models\Protocol;
use App\Services\Archive\DetachedYears;
use App\Services\Integrity\Finding;
use App\Support\ScheduledJobs;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A15 (owner, 2026-12-22): are the attachments' files still on the disk, and still the same? Once a day, outside the working
 * hours, after the backups (ScheduledJobs):
 *   1. every file looked for, with its size;
 *   2. a part of them read whole and compared with the SHA-256 kept since D03, so that all are read in about READ_DAYS runs.
 * It only reads: no file and no fingerprint is changed. What it finds is kept (attachment_problems) and shown on «Έλεγχοι»
 * for all years; the administrators get a banner until «Το είδα».
 *
 * Only a file whose fingerprint is known can be newly lost. One without a fingerprint that is not there was already missing
 * when this version first looked (the old application's losses): counted apart, never listed among the new ones.
 * When the files' folder is not there, or more than half of the files are missing at once, it is the disk and not the files:
 * the run says so and leaves what was known as it was.
 * Left out: the trash, ΑΔΑ rows (no file), the detached years.
 */
final class FileChecks
{
    /** All the files are read whole in about this many runs */
    public const READ_DAYS = 25;

    /** A run stops reading after this long; also when the working hours start or a backup waits. The next one reads on. */
    public const MAX_SECONDS = 20 * 60;

    /** Of a run's time, at most this for the suspects and the problems known before; the rest is the day's part's (review of #455) */
    public int $suspectSeconds = self::MAX_SECONDS / 2;

    /** Fewer known files than these: many missing is no sign of a missing disk */
    private const MANY = 10;

    private const KEEP_DAYS = 90;

    /** Today's look has not been done and may be done now */
    public static function due(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return ! WorkingHours::holds($now)
            && ! FileCheckRun::where('started_at', '>=', $now->startOfDay())->whereNotNull('finished_at')->exists();
    }

    public static function lastRun(): ?FileCheckRun
    {
        return FileCheckRun::whereNotNull('finished_at')->orderByDesc('id')->first();
    }

    /** @param  (callable(): bool)|null  $stop  asked now and then while reading: stop here? (null: the scheduler's rules)
     *  @param  bool  $all  read every file whole, not only the run's part
     *  @return FileCheckRun|null  null: a check is already running (one by hand and the scheduler's never run together) */
    public function run(?callable $stop = null, bool $all = false): ?FileCheckRun
    {
        // MySQL's own lock and not the cache's: it goes with the connection, so a run cut off never blocks the next ones
        $lock = self::lockName();
        if ((int) DB::scalar('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return null;
        }
        try {
            return $this->runLocked($stop, $all);
        } finally {
            DB::scalar('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** One per database: the demo and the real-data copy may share the server */
    public static function lockName(): string
    {
        return 'file-check:'.md5((string) DB::connection()->getDatabaseName());
    }

    private function runLocked(?callable $stop, bool $all): FileCheckRun
    {
        $from = (int) FileCheckRun::orderByDesc('id')->value('last_id');
        FileCheckRun::whereNull('finished_at')->delete();   // cut off (the server went down): this one does its work
        $run = FileCheckRun::create(['started_at' => now(), 'last_id' => $from]);
        try {
            $this->look($run, $stop ?? $this->stopper(), $all);
        } catch (\Throwable $e) {
            report($e);
            $run->error = mb_substr($e->getMessage(), 0, 1000);
        }
        $run->finished_at = now();
        $run->save();
        FileCheckRun::where('started_at', '<', now()->subDays(self::KEEP_DAYS))->where('id', '!=', $run->id)->delete();

        return $run;
    }

    private function look(FileCheckRun $run, callable $stop, bool $all): void
    {
        clearstatcache();
        $suspects = [];
        $missing = 0;
        self::files()->select(['id', 'savedPath', 'size', 'sha256'])->chunkById(1000, function ($rows) use ($run, &$suspects, &$missing) {
            foreach ($rows as $a) {
                $there = is_file(Storage::path($a->savedPath));
                if ($a->sha256 === null) {
                    $there ? $run->unmeasured++ : $run->old_missing++;

                    continue;
                }
                $run->files++;
                if (! $there) {
                    $missing++;
                }
                if (! $there || ($a->size !== null && @filesize(Storage::path($a->savedPath)) !== $a->size)) {
                    $suspects[$a->id] = $there;   // there: it has to be read
                }
            }
        });
        if (($run->files > 0 && ! is_dir(Storage::path('arxeio'))) || ($run->files >= self::MANY && $missing * 2 > $run->files)) {
            $run->unavailable = true;

            return;
        }
        // what was found before is looked at again whole: corrected, or still so; one no longer in the check goes
        // The new ones first, the known in any order, so each gets its turn also when the time is not enough for all
        $known = [];
        foreach (AttachmentProblem::pluck('attachment_id')->shuffle() as $id) {
            $known[$id] = $suspects[$id] ?? true;
        }
        $start = microtime(true);
        foreach (array_diff_key($suspects, $known) + $known as $id => $reads) {
            if ($reads && ($stop() || (! $all && microtime(true) - $start > $this->suspectSeconds))) {
                continue;   // no more reading; a file that is not there is still noted
            }
            $this->examine((int) $id, $run);
        }
        $this->readPart($run, $stop, $all ? $run->files : (int) ceil($run->files / self::READ_DAYS));
    }

    /** The night's part of the files, read whole, on from where the last run stopped and round again */
    private function readPart(FileCheckRun $run, callable $stop, int $left): void
    {
        $wrapped = false;
        while ($left > 0 && ! $stop()) {
            $id = self::files()->whereNotNull('sha256')->where('id', '>', $run->last_id)->min('id');
            if ($id === null) {
                if ($wrapped) {
                    return;
                }
                $wrapped = true;
                $run->last_id = 0;

                continue;
            }
            $this->examine((int) $id, $run);
            $run->last_id = (int) $id;
            $run->save();   // a run cut off loses nothing: the next one reads on
            $left--;
        }
    }

    /** One file compared with what is known of it now (the row read again: it may have been moved or deleted meanwhile) */
    private function examine(int $id, FileCheckRun $run): void
    {
        $a = self::files()->whereNotNull('sha256')->find($id);
        if ($a === null) {
            AttachmentProblem::where('attachment_id', $id)->delete();

            return;
        }
        $path = Storage::path($a->savedPath);
        clearstatcache(true, $path);
        $found = null;
        if (! is_file($path)) {
            $problem = AttachmentProblem::MISSING;
        } else {
            $found = @hash_file('sha256', $path) ?: null;
            $run->files_read++;
            $run->bytes_read += (int) @filesize($path);
            $problem = match ($found) {
                null => AttachmentProblem::UNREADABLE,
                $a->sha256 => null,
                default => AttachmentProblem::CHANGED,
            };
        }
        if ($problem !== null) {
            $again = self::files()->whereNotNull('sha256')->find($id, ['id', 'savedPath', 'sha256']);
            if ($again === null || $again->savedPath !== $a->savedPath || $again->sha256 !== $a->sha256) {
                return;   // changed by a user while it was read: the next run looks at it
            }
        }
        $known = AttachmentProblem::where('attachment_id', $id)->first();
        if ($problem === null) {
            $known?->delete();
        } elseif ($known === null || $known->problem !== $problem) {
            AttachmentProblem::updateOrCreate(['attachment_id' => $id],
                ['problem' => $problem, 'found_sha256' => $found, 'found_at' => now(), 'alert_seen_at' => null]);
        } elseif ($known->found_sha256 !== $found) {
            $known->update(['found_sha256' => $found]);
        }
    }

    /** @return callable(): bool */
    private function stopper(): callable
    {
        $start = microtime(true);
        $asked = $start;

        return function () use ($start, &$asked): bool {
            $now = microtime(true);
            if ($now - $start > self::MAX_SECONDS) {
                return true;
            }
            if ($now - $asked < 10) {
                return false;
            }
            $asked = $now;

            return WorkingHours::holds() || ScheduledJobs::waitingBefore(ScheduledJobs::FILE_CHECK) !== null;
        };
    }

    /**
     * The attachments the check is about: with a stored file, not in the trash, of a protocol that is there, not detached.
     *
     * @return Builder<Attachment>
     */
    private static function files(): Builder
    {
        return DetachedYears::excludeAttachments(Attachment::query())
            ->whereNotNull('savedPath')->where('savedPath', '!=', '')
            ->whereIn('protocol_id', Protocol::query()->select('id'));
    }

    /** The row is saved while its file has an open problem and is still as it was found: its fingerprint stays (Attachment) */
    public static function keepsFingerprint(Attachment $attachment, string $path): bool
    {
        $known = AttachmentProblem::where('attachment_id', $attachment->id)->where('problem', AttachmentProblem::CHANGED)->value('found_sha256');

        return $known !== null && @hash_file('sha256', $path) === $known;
    }

    /** What is open now, one finding per file, by year and number: for «Έλεγχοι» (Checks::filesFor() hides what a user may not see) */
    public static function findings(): array
    {
        return AttachmentProblem::whereIn('attachment_id', self::files()->select('id'))->with('attachment.protocol')->get()
            ->filter(fn (AttachmentProblem $p) => $p->attachment?->protocol !== null)
            ->sortBy(fn (AttachmentProblem $p) => [$p->attachment->protocol->etos, $p->attachment->protocol->protocolnum, $p->attachment_id])
            ->map(fn (AttachmentProblem $p) => Finding::about($p->attachment->protocol, match ($p->problem) {
                AttachmentProblem::MISSING => 'Λείπει',
                AttachmentProblem::CHANGED => 'Άλλαξε',
                default => 'Δεν διαβάζεται',
            }.' το αρχείο «'.$p->attachment->name.'» (βρέθηκε στις '.$p->found_at->format('d/m/Y').').'))
            ->values()->all();
    }

    /**
     * The administrators' banner, or null.
     *
     * @return array{type: string, message: string, id: ?int, kind: string}|null
     */
    public static function alert(): ?array
    {
        try {
            $run = self::lastRun();
            if ($run?->unavailable) {
                return ['type' => 'danger', 'id' => null, 'kind' => 'files',
                    'message' => 'Στον έλεγχο της '.$run->started_at->format('d/m/Y H:i').' ο φάκελος με τα συνημμένα δεν ήταν διαθέσιμος ή έλειπαν '
                        .'τα περισσότερα αρχεία. Ελέγξτε τον δίσκο του διακομιστή.'];
            }
            $new = AttachmentProblem::whereNull('alert_seen_at')->whereIn('attachment_id', self::files()->select('id'));
            $count = (clone $new)->count();
        } catch (\Illuminate\Database\QueryException) {
            return null;   // the tables come with the next migration
        }

        return $count === 0 ? null : ['type' => 'danger', 'id' => (int) $new->max('id'), 'kind' => 'files',
            'message' => $count === 1 ? 'Το αρχείο ενός συνημμένου λείπει ή άλλαξε στον δίσκο του διακομιστή.'
                : 'Τα αρχεία '.$count.' συνημμένων λείπουν ή άλλαξαν στον δίσκο του διακομιστή.'];
    }

    /** «Το είδα»: the problems up to $id; one found later shows the banner again */
    public static function seen(int $id): void
    {
        AttachmentProblem::where('id', '<=', $id)->whereNull('alert_seen_at')->update(['alert_seen_at' => now()]);
    }
}
