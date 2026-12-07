<?php

namespace App\Services\Archive;

use App\Models\DetachedYear;
use App\Services\Backups\FullBackups;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * AR01c: deletes one detached year from ΘΗΣΕΑΣ: its rows (protocols, assignments, attachments also in the trash, the
 * deleted protocols, their history, the dates set aside by D04) and its files, never anything of another year. Used by
 * the removal (AR01b), by a restore (DetachedYears::reapply()), by the guard after a raw load and by the monthly test
 * restore (rows only, on its scratch database).
 *
 * - The year always comes from the detached_years row, never from what a user typed.
 * - Rows: chunks of protocol ids selected again by year in their own transaction, each checked by a canary (the rows of
 *   every other year counted before and after: any difference rolls the chunk back). Idempotent and resumable.
 * - Files: only paths no row of another year refers to, inside storage/app and outside the backups' folders; each
 *   deleted only when its content is the package's (SHA-256). Files first, then rows (AR01b); a file on disk that no
 *   row refers to is never touched (its year cannot be known).
 * - Queries, not models: the model safety net (DetachedYears::boot()) never sees them.
 */
final class YearRemover
{
    /** Protocols per chunk (tests make it smaller) */
    public static int $chunk = 500;

    /** Tests: called inside each chunk's transaction after its deletes (a faulty delete), and after it commits (a crash) */
    public static ?\Closure $duringChunk = null;

    public static ?\Closure $afterChunk = null;

    /** Tests (AR01b): called after each file of purgeFiles() is done (a crash after k files) */
    public static ?\Closure $afterFile = null;

    /** Tests (AR01b review): called right after a file is unlinked, before it is marked done (a crash there) */
    public static ?\Closure $afterUnlink = null;

    /**
     * What the year holds: its protocol ids (P), its deleted protocols' ids (T: one whose id is live again in another
     * year is left out), the attachments of both (A), and the files of A that no other attachment refers to (F).
     *
     * @return array{protocols: list<int>, trashed: list<int>, attachments: list<int>, history: int, files: list<string>}
     */
    public function plan(int $year, ?ConnectionInterface $db = null): array
    {
        $db ??= DB::connection();
        $p = $db->table('protocols')->where('etos', $year)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $t = $this->trashedIds($year, $db)->all();
        $ids = array_merge($p, $t);
        $rows = [];
        $history = 0;
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ($db->table('attachments')->whereIn('protocol_id', $chunk)->orderBy('id')->get(['id', 'savedPath', 'trashed_from', 'deleted_at']) as $a) {
                $rows[(int) $a->id] = $a;
            }
            $history += $db->table('audit_log')->whereIn('protocol_id', $chunk)->count();
        }
        $candidates = [];
        foreach ($rows as $a) {
            foreach (self::pathsOfRow($a) as $path) {
                $candidates[$path] = true;
            }
        }
        $files = [];
        foreach (array_chunk(array_keys($candidates), 500) as $chunk) {
            $shared = $this->referencedOutside($chunk, $rows, $db);
            foreach ($chunk as $path) {
                if (! isset($shared[$path]) && self::safe($path) !== null) {
                    $files[] = $path;
                }
            }
        }

        return ['protocols' => $p, 'trashed' => $t, 'attachments' => array_keys($rows), 'history' => $history, 'files' => $files];
    }

    /**
     * The year's rows deleted, chunk by chunk, each checked by the canary.
     *
     * @param  callable|null  $betweenChunks  (AR01b) called after each committed chunk, outside its transaction: it may
     *                                        throw to stop the run (the work budget); the next run goes on from there
     * @return array{protocols: int, assignments: int, attachments: int, trashed: int, history: int, invalid_dates: int}
     */
    public function purgeRows(int $year, ?ConnectionInterface $db = null, ?callable $inChunk = null, ?callable $betweenChunks = null): array
    {
        $db ??= DB::connection();
        $counts = ['protocols' => 0, 'assignments' => 0, 'attachments' => 0, 'trashed' => 0, 'history' => 0, 'invalid_dates' => 0];
        $invalid = $db->getSchemaBuilder()->hasTable('legacy_invalid_dates');
        $k = 0;
        while (true) {
            $more = $db->transaction(function () use ($year, $db, $invalid, &$counts, $inChunk) {
                $before = $this->canary($year, $db);
                $ids = $db->table('protocols')->where('etos', $year)->orderBy('id')->limit(self::$chunk)->lockForUpdate()->pluck('id')->all();
                if ($ids === []) {
                    return false;
                }
                $c = ['history' => $db->table('audit_log')->whereIn('protocol_id', $ids)->delete(),
                    'assignments' => $db->table('protocol_assignments')->whereIn('protocol_id', $ids)->delete(),
                    'attachments' => $db->table('attachments')->whereIn('protocol_id', $ids)->delete()];
                if ($invalid) {
                    $c['invalid_dates'] = $db->table('legacy_invalid_dates')->where('table_name', 'protocols')->whereIn('row_id', $ids)->delete();
                }
                $c['protocols'] = $db->table('protocols')->whereIn('id', $ids)->where('etos', $year)->delete();
                $this->check($year, $db, $before);
                $this->add($counts, $c, $inChunk);

                return true;
            });
            if (! $more) {
                break;
            }
            self::$afterChunk && (self::$afterChunk)(++$k);
            $betweenChunks && $betweenChunks();
        }
        while (true) {
            $more = $db->transaction(function () use ($year, $db, &$counts, $inChunk) {
                $before = $this->canary($year, $db);
                $ids = $this->trashedIds($year, $db)->take(self::$chunk)->all();
                if ($ids === []) {
                    // deleted protocols left whose id is live in another year: only their trash record goes
                    $c = ['trashed' => $db->table('trashed_protocols')->where('etos', $year)->delete()];
                    $this->check($year, $db, $before);
                    $this->add($counts, $c, $inChunk);

                    return false;
                }
                $c = ['attachments' => $db->table('attachments')->whereIn('protocol_id', $ids)->delete(),
                    'history' => $db->table('audit_log')->whereIn('protocol_id', $ids)->delete(),
                    'trashed' => $db->table('trashed_protocols')->where('etos', $year)->whereIn('protocol_id', $ids)->delete()];
                $this->check($year, $db, $before);
                $this->add($counts, $c, $inChunk);

                return true;
            });
            if (! $more) {
                break;
            }
            self::$afterChunk && (self::$afterChunk)(++$k);
            $betweenChunks && $betweenChunks();
        }

        return $counts;
    }

    /**
     * A chunk's counts added to the run's; $inChunk (AR01b) records them inside the chunk's transaction, so a crash
     * never loses a committed chunk's counts.
     */
    private function add(array &$counts, array $chunk, ?callable $inChunk): void
    {
        foreach ($chunk as $k => $n) {
            $counts[$k] += $n;
        }
        $inChunk && $inChunk($chunk);
    }

    /**
     * The removal's files (AR01b), from the plan in detached_year_files: each deleted only when its content is the
     * package's; a file another row refers to now is kept; a mismatch, or a file that was missing when the package was
     * written and is there now, stops everything with the rows untouched.
     *
     * @param  callable(int, int, array): void|null  $progress  after each file (done, total, the counts so far); it may
     *                                                    throw to stop (AR01b: the work budget), what is done stays done
     * @return array{deleted: int, bytes: int, skipped: int}
     * @throws RuntimeException with the reason, when it stops
     */
    public function purgeFiles(int $year, ?callable $progress = null): array
    {
        $done = ['deleted' => 0, 'bytes' => 0, 'skipped' => 0];
        $rows = DB::table('detached_year_files')->where('year', $year)->where('done', false)->orderBy('id')->get();
        $own = $rows->isEmpty() ? [] : $this->rowsOfYear($year);
        foreach ($rows as $i => $row) {
            $full = self::safe((string) $row->path);
            if ($full === null || ! is_file($full)) {
                DB::table('detached_year_files')->where('id', $row->id)->update(['done' => true]);

                continue;
            }
            if ($this->referencedOutside([(string) $row->path], $own, DB::connection()) !== []) {
                $done['skipped']++;
                DB::table('detached_year_files')->where('id', $row->id)->update(['done' => true, 'kept' => true]);

                continue;
            }
            if (! $row->in_package) {
                throw new RuntimeException('Υπάρχει αρχείο που δεν είναι στο πακέτο: '.$row->path);
            }
            if (hash_file('sha256', $full) !== $row->sha256) {
                throw new RuntimeException('Το αρχείο διαφέρει από το αντίγραφό του στο πακέτο: '.$row->path);
            }
            $size = (int) filesize($full);
            // AR01b review: the file's bytes recorded before it is deleted (one row per path: never counted twice), so
            // a crash right after the unlink still counts it; a path not on the disk at the start keeps bytes null
            DB::table('detached_year_files')->where('id', $row->id)->update(['bytes' => $size]);
            if (! @unlink($full)) {
                throw new RuntimeException('Δεν διαγράφηκε το αρχείο '.$row->path.'.');
            }
            self::$afterUnlink && (self::$afterUnlink)($row->path);
            $done['deleted']++;
            $done['bytes'] += $size;
            DB::table('detached_year_files')->where('id', $row->id)->update(['done' => true]);
            if ($row->attachment_id) {
                self::forgetStamped((int) $row->attachment_id);
            }
            self::$afterFile && (self::$afterFile)($done['deleted']);
            $progress && $progress($i + 1, count($rows), $done);
        }
        // AR01b review: the stamped copies (a cache) of every attachment of the year, whatever became of its file
        // (missing, kept for another row, or deleted before a crash); never another year's: the ids are the year's
        foreach (array_keys($this->rowsOfYear($year)) as $id) {
            self::forgetStamped($id);
        }

        return $done;
    }

    /**
     * After a raw load brought a removed year's rows back (DetachedYears::guard()): the files of $paths deleted only
     * when their content is one of the year's package files; the others are kept and counted.
     *
     * @param  list<string>  $paths  the plan's files
     * @return array{deleted: int, kept: int}
     */
    public function deleteMatchingPackage(int $year, array $paths): array
    {
        $result = ['deleted' => 0, 'kept' => 0];
        $row = DB::table('detached_years')->where('year', $year)->first();
        $dir = rtrim((string) ($row->package_directory ?? YearPackages::root()), '/').'/'.$year;
        $manifestFile = $dir.'/manifest.json';
        $manifest = is_file($manifestFile) && ($row->package_manifest_sha256 ?? null) === hash_file('sha256', $manifestFile)
            ? json_decode((string) file_get_contents($manifestFile), true) : null;
        $inPackage = array_flip(array_column(is_array($manifest) ? ($manifest['files'] ?? []) : [], 'sha256'));
        foreach ($paths as $path) {
            $full = self::safe($path);
            if ($full === null || ! is_file($full)) {
                continue;
            }
            if (isset($inPackage[hash_file('sha256', $full)]) && @unlink($full)) {
                $result['deleted']++;
            } else {
                $result['kept']++;
            }
        }
        foreach ($this->plan($year)['attachments'] as $id) {
            self::forgetStamped($id);
        }

        return $result;
    }

    /** @return list<string> the paths an attachment row refers to: its file, the trash's place of it, where it came from */
    public static function pathsOfRow(object $a): array
    {
        $saved = (string) ($a->savedPath ?? '');
        $paths = [$saved, (string) ($a->trashed_from ?? '')];
        // a row trashed before R4b kept its arxeio/ path; its file is under trash/
        if (($a->deleted_at ?? null) !== null && str_starts_with($saved, 'arxeio/')) {
            $paths[] = 'trash/'.substr($saved, strlen('arxeio/'));
        }

        return array_values(array_unique(array_filter($paths, fn ($p) => $p !== '')));
    }

    /**
     * A path as a file under storage/app, or null: «..», an absolute path, the backups' folders, the stamped copies and
     * uploads in flight (FullBackups::EXCLUDED) and anything resolving outside storage/app are refused.
     */
    public static function safe(string $path): ?string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || preg_match('~(^|/)\.\.?(/|$)~', $path) || str_contains($path, "\0")) {
            return null;
        }
        foreach (FullBackups::EXCLUDED as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return null;
            }
        }
        $root = realpath(FullBackups::storageRoot());
        $full = FullBackups::storageRoot().'/'.$path;
        $real = realpath($full);
        if ($root === false || ($real !== false && ! str_starts_with($real, $root.'/'))) {
            return null;
        }

        return $full;
    }

    /** The year's deleted protocols' ids, less any id live again in another year */
    private function trashedIds(int $year, ConnectionInterface $db)
    {
        return $db->table('trashed_protocols as t')->where('t.etos', $year)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('protocols as p')->whereColumn('p.id', 't.protocol_id')->where('p.etos', '<>', $year))
            ->orderBy('t.protocol_id')->distinct()->pluck('t.protocol_id')->map(fn ($i) => (int) $i);
    }

    /** @return array<int, true> the year's attachment ids (as keys) */
    private function rowsOfYear(int $year): array
    {
        $plan = $this->plan($year);

        return array_fill_keys($plan['attachments'], true);
    }

    /**
     * Which of $paths a row outside $rows (attachment id => row) refers to.
     *
     * @return array<string, true>
     */
    private function referencedOutside(array $paths, array $rows, ConnectionInterface $db): array
    {
        $lookup = $paths;
        foreach ($paths as $p) {
            if (str_starts_with($p, 'trash/')) {
                $lookup[] = 'arxeio/'.substr($p, strlen('trash/'));
            }
        }
        $wanted = array_flip($paths);
        $shared = [];
        $others = $db->table('attachments')->where(fn ($q) => $q->whereIn('savedPath', $lookup)->orWhereIn('trashed_from', $lookup))
            ->get(['id', 'savedPath', 'trashed_from', 'deleted_at']);
        foreach ($others as $o) {
            if (isset($rows[(int) $o->id])) {
                continue;
            }
            foreach (self::pathsOfRow($o) as $p) {
                if (isset($wanted[$p])) {
                    $shared[$p] = true;
                }
            }
        }

        return $shared;
    }

    /**
     * The canary: the rows of every other year. Equal before and after each chunk, or the chunk is rolled back.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function canary(int $year, ConnectionInterface $db): array
    {
        return [
            $db->table('protocols')->where('etos', '<>', $year)->count(),
            $db->table('trashed_protocols')->where('etos', '<>', $year)->count(),
            // attachments of no protocol of the year, live or deleted (one whose deleted protocol's id is live in another
            // year belongs to that year)
            $db->table('attachments as a')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('protocols as p')->whereColumn('p.id', 'a.protocol_id')->where('p.etos', $year))
                ->where(fn ($w) => $w->whereNotExists(fn ($q) => $q->selectRaw('1')->from('trashed_protocols as t')->whereColumn('t.protocol_id', 'a.protocol_id')->where('t.etos', $year))
                    ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('protocols as p2')->whereColumn('p2.id', 'a.protocol_id')->where('p2.etos', '<>', $year)))
                ->count(),
        ];
    }

    private function check(int $year, ConnectionInterface $db, array $before): void
    {
        self::$duringChunk && (self::$duringChunk)($db);
        $after = $this->canary($year, $db);
        if ($after !== $before) {
            throw new RuntimeException("Η αφαίρεση του έτους $year σταμάτησε: θα άλλαζαν εγγραφές άλλου έτους (".json_encode($before).' → '.json_encode($after).'). Τίποτα από αυτό το βήμα δεν άλλαξε.');
        }
    }

    /** The stamped copies of an attachment (stamped/<id>-*) */
    public static function forgetStamped(int $id): void
    {
        foreach (glob(Storage::disk('local')->path('stamped').'/'.$id.'-*') ?: [] as $file) {
            @unlink($file);
        }
    }

    /** @return list<string> the states whose rows YearRemover may delete */
    public static function states(): array
    {
        return DetachedYear::PURGEABLE;
    }
}
