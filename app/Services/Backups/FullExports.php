<?php

namespace App\Services\Backups;

use App\Models\FullBackup;
use App\Models\FullExport;
use App\Models\User;
use App\Support\FileBadge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * P06 (owner, 2026-12-08): «Εξαγωγή σε φακέλους» on the backups page. An administrator asks; the scheduler (backups:full,
 * after the test restore) writes the backup out as ordinary folders, as `./ops.sh export-full` does (FullBackupExport):
 *
 *   <the backup's folder: directory>/exports/<name>/{database.sql.gz, files/<path>, manifest.json, README.txt}
 *
 * exports/ is inside the full backups' folder, so it is never part of a full backup (listFiles() leaves the folder out),
 * nor of `./ops.sh backup`'s archive (it leaves full-backups out), and nothing that cleans the backups looks into it
 * (collect() reads copies/ and store/ only, closeStale() copies/.*.partial, BackupLayout renames plires only). From
 * there the folder can be copied anywhere. An encrypted backup is written out decrypted (the page's confirmation says
 * so). One at a time, holding the full backups' lock; cancelled between files; deleted on the page (only its own
 * folder). Deleting the backup leaves its exports: they are independent copies.
 */
final class FullExports
{
    public const DIR = 'exports';

    /** Room kept free besides the export itself */
    public const MARGIN = 64 * 1048576;

    /** @var (callable(string): (int|float|false))|null the free space of a folder (tests) */
    public static $freeSpace = null;

    public function __construct(private FullBackups $backups, private FullBackupExport $export) {}

    /** Where the exports of the backups in $directory go */
    public static function folderOf(string $directory): string
    {
        return rtrim($directory, '/').'/'.self::DIR;
    }

    /** About what an export of $backup takes: its database, its files, a margin */
    public static function needed(FullBackup $backup): int
    {
        return (int) $backup->database_bytes + (int) $backup->files_bytes + self::MARGIN;
    }

    /** Why $backup cannot be written out now (the button is not shown), or null */
    public static function unavailable(FullBackup $backup): ?string
    {
        if ($backup->status !== FullBackup::OK || $backup->busy() || $backup->databasePath() === null) {
            return 'Αυτό το αντίγραφο δεν μπορεί να εξαχθεί τώρα.';
        }
        if ($backup->key_fingerprint !== null && BackupKey::find($backup->key_fingerprint) === null) {
            return 'Το αντίγραφο είναι κρυπτογραφημένο με το κλειδί '.BackupKey::display($backup->key_fingerprint)
                .', που δεν υπάρχει στο .env του διακομιστή.';
        }
        if ($backup->verify_status === FullBackup::FAILED) {
            return 'Ο έλεγχος αυτού του αντιγράφου βρήκε προβλήματα: δεν εξάγεται.';
        }

        return null;
    }

    /**
     * «Εξαγωγή σε φακέλους»: asked for; the scheduler writes it within a minute.
     *
     * @return string|null why not
     */
    public function request(FullBackup $backup, User $user): ?string
    {
        if (($problem = self::unavailable($backup)) !== null) {
            return $problem;
        }
        $directory = rtrim((string) $backup->directory, '/');
        $out = self::folderOf($directory).'/'.$backup->name;
        if (file_exists($out)) {
            return 'Η εξαγωγή αυτού του αντιγράφου υπάρχει ήδη ('.$out.')· διαγράψτε την πρώτα.';
        }
        // P21: the drive's real free space from the server's report, as before without a recent one
        $free = self::$freeSpace !== null ? (self::$freeSpace)($directory) : (\App\Services\Disks\HostDisks::freeFor($directory) ?? @disk_free_space($directory));
        $need = self::needed($backup);
        if ($free !== false && $free < $need) {
            return 'Δεν χωράει: χρειάζονται περίπου '.FileBadge::size($need).', ο δίσκος των αντιγράφων έχει ελεύθερα '
                .FileBadge::size((int) $free).'.';
        }

        return DB::transaction(function () use ($backup, $user, $directory) {
            if (FullExport::whereIn('status', [FullExport::QUEUED, FullExport::RUNNING])->lockForUpdate()->exists()) {
                return 'Μια εξαγωγή περιμένει ή γίνεται ήδη· μία κάθε φορά.';
            }
            FullExport::create(['full_backup_id' => $backup->id, 'backup_name' => $backup->name, 'directory' => $directory,
                'status' => FullExport::QUEUED, 'requested_at' => CarbonImmutable::now(), 'user_id' => $user->id]);

            return null;
        });
    }

    /**
     * «Ακύρωση»: waiting, cancelled at once; being written, it stops before its next file (or now, when nobody works on
     * it: the scheduler is not running).
     *
     * @return string|null the message for the page; null when nothing waits or runs
     */
    public function cancel(int $id, User $user): ?string
    {
        $now = CarbonImmutable::now();
        if (FullExport::whereKey($id)->where('status', FullExport::QUEUED)->update(['status' => FullExport::CANCELLED,
            'finished_at' => $now, 'cancel_requested_at' => $now, 'cancelled_by' => $user->id, 'progress' => null]) > 0) {
            return 'Ακυρώθηκε η εξαγωγή.';
        }
        // (not by the update's count: a second «Ακύρωση» in the same second changes nothing, yet is one)
        if (! FullExport::whereKey($id)->where('status', FullExport::RUNNING)->exists()) {
            return null;
        }
        FullExport::whereKey($id)->where('status', FullExport::RUNNING)
            ->update(['cancel_requested_at' => $now, 'cancelled_by' => $user->id, 'progress' => 'Ακύρωση…']);
        // the lock free: nobody writes it (the scheduler stopped mid-way)
        if ($this->backups->exclusively(function () {
            $this->closeStale();

            return true;
        }) === true) {
            return 'Ακυρώθηκε η εξαγωγή.';
        }

        return 'Ζητήθηκε ακύρωση· σταματά πριν από το επόμενο αρχείο.';
    }

    /**
     * «Διαγραφή» of an export that ended: its folder (only <directory>/exports/<backup name>, and only while no later
     * export of the same backup names it), what an export cut off left, then the row. The full backup stays.
     *
     * P06 review: the folder is first renamed out of the way (.<name>.deleting-<id>, at once), the row deleted, then the
     * folder: a whole archive on a slow disk can take longer than a web request may, and what a request cut off leaves
     * is hidden and removed by the next «Διαγραφή» (sweep()), never a half-deleted folder shown as «Ολοκληρώθηκε».
     *
     * @return string|null why not
     */
    public function delete(int $id): ?string
    {
        $row = FullExport::findOrFail($id);
        if ($row->busy()) {
            return 'Η εξαγωγή είναι σε εξέλιξη· ακυρώστε την πρώτα.';
        }
        $exports = self::folderOf((string) $row->directory);
        $named = preg_match(FullBackups::NAME_PATTERN, (string) $row->backup_name) === 1;
        $out = $exports.'/'.$row->backup_name;
        // P06 review: the first export moved away by hand and the backup exported again: the folder is the later row's
        $later = $named && FullExport::where('directory', $row->directory)->where('backup_name', $row->backup_name)
            ->where('id', '>', $row->id)->whereIn('status', [FullExport::OK, FullExport::QUEUED, FullExport::RUNNING])->exists();
        $doomed = null;
        if ($named && ! $later && $row->status === FullExport::OK && $row->folder === $out && ! is_link($out) && is_dir($out)) {
            $doomed = $exports.'/.'.$row->backup_name.'.deleting-'.$row->id;
            if (! @rename($out, $doomed)) {
                return 'Ο φάκελος '.$out.' δεν διαγράφηκε (δικαιώματα;).';
            }
        }
        // a half-written one, unless another export of the same backup is being written into it
        $partial = $exports.'/.'.$row->backup_name.'.partial';
        if ($named && is_dir($partial) && ! is_link($partial) && ! FullExport::where('directory', $row->directory)
            ->where('backup_name', $row->backup_name)->whereIn('status', [FullExport::QUEUED, FullExport::RUNNING])->exists()) {
            File::deleteDirectory($partial);
        }
        $row->delete();
        self::sweep($exports);
        if ($doomed !== null && file_exists($doomed)) {
            return 'Η εξαγωγή διαγράφηκε, αλλά ο φάκελός της δεν διαγράφηκε όλος ('.$doomed.'· δικαιώματα;).';
        }

        return null;
    }

    /** The folders a «Διαγραφή» renamed (.<name>.deleting-<id>) and did not finish deleting */
    private static function sweep(string $exports): void
    {
        @set_time_limit(0);
        foreach (glob($exports.'/.*.deleting-*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (preg_match('/^\.(.+)\.deleting-\d+$/', basename($dir), $m) && preg_match(FullBackups::NAME_PATTERN, $m[1])
                && ! is_link($dir)) {
                File::deleteDirectory($dir);
            }
        }
    }

    /**
     * The scheduler's call: the export asked for, holding the full backups' lock (no backup is written and the store is
     * not cleaned while it reads it). Null when none waits or the lock is taken (it waits for the next minute).
     */
    public function work(): ?FullExport
    {
        if (! FullExport::whereIn('status', [FullExport::QUEUED, FullExport::RUNNING])->exists()) {
            return null;
        }
        // AR01c: never while a year's removal is half-way (it resumes first)
        if (\App\Services\Archive\DetachedYears::removalUnderway()) {
            return null;
        }

        return $this->backups->exclusively(function () {
            $this->closeStale();
            $next = FullExport::where('status', FullExport::QUEUED)->orderBy('id')->first();
            // claimed only if still waiting (it may have been cancelled since it was read)
            if ($next === null || FullExport::whereKey($next->id)->where('status', FullExport::QUEUED)
                ->update(['status' => FullExport::RUNNING, 'started_at' => CarbonImmutable::now(), 'progress' => 'Ξεκινά…']) === 0) {
                return null;
            }

            return $this->perform($next->fresh());
        });
    }

    private function perform(FullExport $row): FullExport
    {
        try {
            $backup = FullBackup::find($row->full_backup_id);
            if ($backup === null || $backup->status !== FullBackup::OK || $backup->name !== $row->backup_name) {
                // P06 review: deleted while it waited (by the tiers or by hand): nothing failed, no red banner
                $row->update(['status' => FullExport::CANCELLED, 'finished_at' => CarbonImmutable::now(), 'progress' => null,
                    'error' => 'Το πλήρες αντίγραφο '.$row->backup_name.' διαγράφηκε πριν γραφτεί η εξαγωγή.']);

                return $row->fresh();
            }
            $exports = self::folderOf((string) $row->directory);
            if (! is_dir($exports) && ! @mkdir($exports, 0775, true) && ! is_dir($exports)) {
                throw new RuntimeException("Δεν δημιουργείται ο φάκελος $exports.");
            }
            $done = $this->export->exportLocked($backup, $exports,
                function (string $line) use ($row) {
                    // «Αρχεία: 500 από 3.000…» (the numbers as the page writes them)
                    $line = preg_replace_callback('/\d{4,}/', fn ($m) => number_format((int) $m[0], 0, ',', '.'), $line);
                    FullExport::whereKey($row->id)->whereNull('cancel_requested_at')->update(['progress' => mb_substr($line, 0, 255)]);
                },
                function () use ($row) {
                    if (FullExport::whereKey($row->id)->whereNotNull('cancel_requested_at')->exists()) {
                        throw new Cancelled();
                    }
                });
            $row->update(['status' => FullExport::OK, 'finished_at' => CarbonImmutable::now(), 'progress' => null,
                'folder' => $done['folder'], 'files' => $done['files'], 'bytes' => $done['bytes'], 'renamed' => count($done['renamed'])]);
        } catch (Cancelled) {
            // the partial folder is already removed (FullBackupExport)
            $row->update(['status' => FullExport::CANCELLED, 'finished_at' => CarbonImmutable::now(), 'progress' => null]);
        } catch (\Throwable $e) {
            Log::error('Full backup export failed', ['id' => $row->id, 'error' => $e->getMessage()]);
            $row->update(['status' => FullExport::FAILED, 'finished_at' => CarbonImmutable::now(), 'progress' => null,
                'error' => mb_substr($e->getMessage(), 0, 2000)]);
        }

        return $row->fresh();
    }

    /** Holding the lock nothing else runs: an export still «running» was cut off (the server switched off) */
    private function closeStale(): void
    {
        $now = CarbonImmutable::now();
        foreach (FullExport::where('status', FullExport::RUNNING)->get() as $row) {
            $partial = self::folderOf((string) $row->directory).'/.'.$row->backup_name.'.partial';
            if (preg_match(FullBackups::NAME_PATTERN, (string) $row->backup_name) && is_dir($partial) && ! is_link($partial)) {
                File::deleteDirectory($partial);
            }
            $row->update($row->cancel_requested_at !== null
                ? ['status' => FullExport::CANCELLED, 'finished_at' => $now, 'progress' => null]
                : ['status' => FullExport::FAILED, 'finished_at' => $now, 'progress' => null,
                    'error' => 'Διακόπηκε πριν ολοκληρωθεί (π.χ. κλείσιμο του διακομιστή).']);
        }
    }

    /**
     * The banner for administrators: the last export failed and nobody clicked «Το είδα».
     *
     * @return array{type: string, message: string, id: int, kind: string}|null
     */
    public static function alert(): ?array
    {
        $last = FullExport::whereIn('status', [FullExport::OK, FullExport::FAILED])->orderByDesc('id')->first();
        if ($last === null || $last->status !== FullExport::FAILED || $last->alert_seen_at !== null) {
            return null;
        }

        return ['type' => 'danger', 'id' => $last->id, 'kind' => 'export',
            'message' => 'Η εξαγωγή σε φακέλους του αντιγράφου '.$last->backup_name.' απέτυχε: '.strtok((string) $last->error, "\n")];
    }
}
