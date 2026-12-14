<?php

namespace App\Services\Backups;

use App\Models\Config;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Models\User;
use App\Services\DatabaseBackup;
use App\Support\AppVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * R6s (owner, 2026-12-04): restore a full backup from the backups page.
 *
 * An administrator asks for it (password and the backup's date typed again); the scheduler's `backups:full` does it in
 * one process, holding the backups' lock (no backup, check or daily backup meanwhile):
 *   1. the backup is checked before anything changes: every file and the database against the manifest's SHA-256,
 *      and not made by a newer version of the application (its last migration is not newer than ours);
 *   2. the application is closed for everyone (`artisan down`);
 *   3. a safety backup of the present state (kind «before-restore»);
 *   4. the database replaced by the backup's (every table dropped, the dump loaded), `migrate` to this version, the
 *      backups' own records and settings put back as they were now, every session ended (everyone signs in again);
 *   5. storage/app made to match the manifest: each file from the store unless already identical, files the backup does
 *      not have removed (the safety backup holds them), the stamped copies emptied;
 *   6. the application opened again.
 * A failure after step 2 puts the safety backup back the same way and opens the application (status rolled_back); if
 * that fails too, the application stays closed and the administrators are told what to run (status failed).
 *
 * The backups' records are kept as they are now, so restoring an old backup does not make the application forget the
 * newer backups (or this restore).
 */
final class FullRestores
{
    /** The backups' own records: kept as they are now across a restore */
    public const KEPT_TABLES = ['full_backups', 'full_restores', 'daily_backups', 'year_archives', 'restore_tests',   // R6v: the test restores
        'detached_years', 'year_packages',   // AR01c: the record of the detached years, and the packages (they describe the archive disk)
        'full_exports'];   // P06: the exports to folders (they describe the backups' disk)

    /** The backups' settings: kept as they are now (the backups' folder, schedules, tiers) */
    public const KEPT_SETTINGS = '/^(dailyBackup|fullBackup|fullKeep|yearArchive|restoreTest|ariadne)/';   // AR01c: ariadneUrl

    /** AR01c: the removed years as they were before the load (a roll-back reads no table) */
    private ?array $removedNow = null;

    public function __construct(private FullBackups $backups, private DatabaseBackup $database, private BackupNotifier $notifier) {}

    /**
     * «Επαναφορά»: asked for by an administrator who gives their password and types the backup's date.
     *
     * @return string|null why it was not asked for
     */
    public function request(FullBackup $backup, User $user, string $password, string $typedDate): ?string
    {
        // Z35 (P12): wrong passwords limited (5 a minute, 20 in 15 minutes with the other re-checks), as YearDetach's
        if (($why = \App\Services\Auth\PasswordReconfirm::check($user, $password, 'restore')) !== null) {
            return $why;
        }
        if (trim($typedDate) !== self::dateOf($backup)) {
            return 'Γράψτε την ημερομηνία του αντιγράφου ακριβώς: '.self::dateOf($backup).'.';
        }
        if ($backup->status !== FullBackup::OK || $backup->busy() || $backup->databasePath() === null) {
            return 'Αυτό το αντίγραφο δεν μπορεί να επαναφερθεί τώρα.';
        }
        if ($backup->verify_status === FullBackup::FAILED) {
            return 'Ο έλεγχος αυτού του αντιγράφου βρήκε προβλήματα: δεν επαναφέρεται.';
        }
        if (($why = self::detaching()) !== null) {
            return $why;
        }

        return DB::transaction(function () use ($backup, $user) {
            if (FullRestore::whereIn('status', [FullRestore::QUEUED, FullRestore::RUNNING])->lockForUpdate()->exists()) {
                return 'Μια επαναφορά περιμένει ή γίνεται ήδη.';
            }
            FullRestore::create(['full_backup_id' => $backup->id, 'backup_name' => $backup->name, 'status' => FullRestore::QUEUED,
                'requested_at' => CarbonImmutable::now(), 'user_id' => $user->id]);

            return null;
        });
    }

    /** AR01c: a year being locked or removed: no restore until that step ends (recover() does not wait: the emergency) */
    public static function detaching(bool $english = false): ?string
    {
        \App\Services\Archive\DetachedYears::forget();
        $year = \App\Services\Archive\DetachedYears::activeYear();
        if ($year === null) {
            return null;
        }

        return $english ? "The year {$year} is being detached: try again when it is done." : "Γίνεται απόσπαση του έτους {$year}· δοκιμάστε όταν τελειώσει.";
    }

    /** The date to type: the backup's own, as the page shows it */
    public static function dateOf(FullBackup $backup): string
    {
        return ($backup->finished_at ?? $backup->requested_at)->format('d/m/Y');
    }

    /** A waiting restore cancelled (a running one cannot be: the application is closed and changing) */
    public function cancel(FullRestore $restore): bool
    {
        return FullRestore::whereKey($restore->id)->where('status', FullRestore::QUEUED)
            ->update(['status' => FullRestore::CANCELLED, 'finished_at' => CarbonImmutable::now()]) > 0;
    }

    /**
     * The scheduler's call (every minute, before the backups): the restore asked for, if any.
     *
     * @return FullRestore|null the restore done (or failed), null when none waits or the lock is taken
     */
    public function work(): ?FullRestore
    {
        if (! FullRestore::where('status', FullRestore::QUEUED)->exists()) {
            $this->closeStale();

            return null;
        }
        return $this->locked(function () {
            $next = FullRestore::where('status', FullRestore::QUEUED)->orderBy('id')->first();
            // claimed only if still waiting (it may have been cancelled since it was read)
            if ($next === null || FullRestore::whereKey($next->id)->where('status', FullRestore::QUEUED)
                ->update(['status' => FullRestore::RUNNING, 'started_at' => CarbonImmutable::now()]) === 0) {
                return null;
            }

            return $this->perform($next->fresh());
        });
    }

    /**
     * $work holding the daily backups' lock and the full backups' lock (review of R6s: the same for the scheduler's and
     * the system operator's restore): no daily or full backup, or check, reads the database or the files meanwhile.
     * Null (and $work not run) when either is taken.
     */
    private function locked(callable $work): mixed
    {
        $daily = Cache::lock('daily-backup', 3 * 3600);
        if (! $daily->get()) {
            return null;
        }
        try {
            return $this->backups->exclusively($work);
        } finally {
            $daily->release();
        }
    }

    /** A restore that waits for the scheduler can also be done here at once (ops.sh restore-full, tests) */
    public function performNow(FullBackup $backup, ?int $userId = null): FullRestore
    {
        if (($why = self::detaching()) !== null) {
            throw new \App\Exceptions\TwoLanguageException($why, self::detaching(true));   // AR01c
        }
        $restore = FullRestore::create(['full_backup_id' => $backup->id, 'backup_name' => $backup->name, 'status' => FullRestore::QUEUED,
            'requested_at' => CarbonImmutable::now(), 'user_id' => $userId]);
        $done = $this->locked(function () use ($restore) {
            FullRestore::whereKey($restore->id)->update(['status' => FullRestore::RUNNING, 'started_at' => CarbonImmutable::now()]);

            return $this->perform($restore->fresh());
        });
        if ($done === null) {
            // not left waiting: the scheduler would then do it by itself later, after the operator saw an error
            FullRestore::whereKey($restore->id)->update(['status' => FullRestore::CANCELLED, 'finished_at' => CarbonImmutable::now(),
                'error' => 'Δεν ξεκίνησε: γινόταν ένα αντίγραφο ή ένας έλεγχος.']);
            throw new \App\Exceptions\TwoLanguageException('Γίνεται ένα αντίγραφο ή ένας έλεγχος· δοκιμάστε ξανά όταν τελειώσει.',
                'A backup or a check is under way: try again when it is done.');
        }

        return $done;
    }

    private function perform(FullRestore $restore): FullRestore
    {
        $backup = FullBackup::find($restore->full_backup_id);
        $this->removedNow = null;
        // review of R6s: who is told, read while the tables are there (a failed load and roll-back leave none)
        $audience = $this->notifier->audience();
        // 1. checked before anything changes
        try {
            $manifest = $this->check($restore, $backup);
        } catch (\Throwable $e) {
            return $this->finish($restore, FullRestore::FAILED, 'Δεν έγινε καμία αλλαγή: '.$e->getMessage(), $audience);
        }

        // 2. closed for everyone
        $this->step($restore, 'Κλείσιμο της εφαρμογής…');
        Artisan::call('down', ['--retry' => 60, '--refresh' => 30]);
        $safety = null;
        $kept = null;
        $changed = false;
        try {
            // 3. the present state kept
            $this->step($restore, 'Αντίγραφο της τωρινής κατάστασης…');
            $safety = $this->backups->makeLocked('before-restore', $restore->user_id);
            FullRestore::whereKey($restore->id)->update(['safety_backup_id' => $safety->id]);
            if ($safety->status !== FullBackup::OK) {
                throw new RuntimeException('το αντίγραφο της τωρινής κατάστασης απέτυχε: '.strtok((string) $safety->error, "\n"));
            }
            $this->secure($restore, $safety);
            // the backups' records and settings as they are now: taken once, put back after this load and after a roll-back's
            $kept = $this->keep();
            $this->removedNow = \App\Services\Archive\DetachedYears::removed();   // AR01c: for the roll-back's check
            // 4 – 5
            $changed = true;
            $this->apply($restore, $backup, $manifest, $kept);
        } catch (\Throwable $e) {
            Log::error('Restore failed', ['restore' => $restore->id, 'error' => $e->getMessage()]);
            if (! $changed) {
                // nothing was changed yet: the database and the files are as they were
                Artisan::call('up');

                return $this->finish($restore, FullRestore::FAILED, 'Δεν έγινε καμία αλλαγή: '.$e->getMessage(), $audience);
            }
            try {
                $this->step($restore, 'Επαναφορά της προηγούμενης κατάστασης…');
                // review of R6s: nothing here may need a table of the half-replaced database (the version check is
                // skipped: the safety backup was made by this version minutes ago)
                $this->apply($restore, $safety, $this->check($restore, $safety, verify: false), $kept ?? $this->keep());
                Artisan::call('up');

                return $this->finish($restore, FullRestore::ROLLED_BACK, 'Η επαναφορά απέτυχε και η εφαρμογή γύρισε όπως ήταν πριν: '.$e->getMessage(), $audience);
            } catch (\Throwable $back) {
                Log::critical('Restore and roll-back failed', ['restore' => $restore->id, 'error' => $back->getMessage()]);

                // the application stays closed: its data may be half-replaced
                return $this->finish($restore, FullRestore::FAILED, 'Η επαναφορά απέτυχε ('.$e->getMessage().') και η επιστροφή στην '
                    .'προηγούμενη κατάσταση επίσης ('.$back->getMessage().'). Η εφαρμογή έμεινε κλειστή. Ο υπεύθυνος του διακομιστή: '
                    .'./ops.sh restore-full --recover '.$safety->folder(), $audience);
            }
        }
        // 6. open again
        Artisan::call('up');

        return $this->finish($restore, FullRestore::OK, null, $audience);
    }

    /**
     * Review of R6s: the safety backup is the only way back, so every object it names is re-hashed before anything is
     * replaced. A file reused unread from an earlier backup (same path, size and time) may point to a stored copy
     * damaged without changing its size: it is copied again from the file itself, which nobody changes now (the
     * application is closed). One that cannot be made good stops the restore with nothing changed.
     */
    private function secure(FullRestore $restore, FullBackup $safety): void
    {
        $this->step($restore, 'Έλεγχος του αντιγράφου της τωρινής κατάστασης…');
        $folder = $safety->folder();
        $manifest = FullBackups::manifestOf($safety);
        if ($manifest === null) {
            throw new RuntimeException('το αντίγραφο της τωρινής κατάστασης δεν διαβάζεται.');
        }
        $manifest = \App\Services\Archive\DetachedYears::filterManifest($manifest);   // AR01c
        $db = $folder.'/'.$manifest['database']['file'];
        if (Sealed::hashFile($db) !== $manifest['database']['sha256']) {
            throw new RuntimeException('η βάση δεδομένων του αντιγράφου της τωρινής κατάστασης έχει αλλοιωθεί.');
        }
        $store = FileStore::for((string) $safety->directory, $manifest);
        $base = FullBackups::storageRoot();
        $checked = [];
        foreach ($manifest['files'] as $f) {
            if (isset($checked[$f['sha256']]) || $store->intact($f['sha256'], (int) $f['size'])) {
                $checked[$f['sha256']] = true;

                continue;
            }
            $source = $base.'/'.$f['path'];
            $put = is_file($source) ? $store->put($source) : null;
            if ($put === null || $put['sha256'] !== $f['sha256']) {
                throw new RuntimeException('το αντίγραφο της τωρινής κατάστασης δεν έχει σωστό το αρχείο '.$f['path'].'.');
            }
            Log::warning('Restore: a damaged stored copy was made again from its file', ['path' => $f['path']]);
            $checked[$f['sha256']] = true;
        }
    }

    /**
     * The backup read and checked: the manifest, every file and the database against their SHA-256, the version.
     *
     * @return array the manifest
     */
    private function check(FullRestore $restore, ?FullBackup $backup, bool $verify = true): array
    {
        if ($backup === null || $backup->status !== FullBackup::OK || ($folder = $backup->folder()) === null) {
            throw new RuntimeException('το αντίγραφο δεν υπάρχει πια.');
        }
        $manifest = FullBackups::manifestOf($backup);   // Z33: the one the application wrote, or refused
        if ($manifest === null) {
            // R6u: an encrypted backup whose key is not in .env is said so
            throw new RuntimeException(FullBackups::manifestProblemOf($backup));
        }
        // AR01c: the files of removed years are let go of by the store: neither checked nor restored
        $manifest = \App\Services\Archive\DetachedYears::filterManifest($manifest, $this->removedNow ?? null);
        if (! $verify) {
            return $manifest;   // the safety backup of a roll-back: this version's, and the database may be half-replaced
        }
        $ours = AppVersion::lastMigration();
        $theirs = $manifest['last_migration'] ?? null;
        if (is_string($theirs) && is_string($ours) && strcmp($theirs, $ours) > 0) {
            throw new RuntimeException('το αντίγραφο φτιάχτηκε από νεότερη έκδοση της εφαρμογής ('.$theirs.'): ενημερώστε πρώτα την εφαρμογή.');
        }
        $this->step($restore, 'Έλεγχος του αντιγράφου…');
        self::verifyContents($folder, (string) $backup->directory, $manifest);

        return $manifest;
    }

    /** The database and every file of a backup against the manifest's SHA-256 (reads no table) */
    private static function verifyContents(string $folder, string $directory, array $manifest): void
    {
        $store = FileStore::for($directory, $manifest);   // R6u: the key of an encrypted backup, or why it is missing
        $db = $folder.'/'.$manifest['database']['file'];
        if (Sealed::hashFile($db) !== $manifest['database']['sha256']) {
            throw new RuntimeException('η βάση δεδομένων του αντιγράφου λείπει ή έχει αλλοιωθεί.');
        }
        $checked = [];
        foreach ($manifest['files'] as $f) {
            if (! ($checked[$f['sha256']] ??= $store->intact($f['sha256'], (int) $f['size']))) {
                throw new RuntimeException('το αρχείο '.$f['path'].' του αντιγράφου λείπει ή έχει αλλοιωθεί.');
            }
        }
    }

    /**
     * Review of R6s: the way back when a restore and its roll-back both failed and the database is half-replaced (no
     * table may be left), for the system operator (`./ops.sh restore-full --recover <folder>`, the folder the failure's
     * message names). The backup is found by its folder, checked, and loaded with nothing read from the database
     * first; no safety backup (the present state is the broken one) and no records kept (the backup's own are loaded:
     * backups made after it stay in their folder, not listed).
     *
     * @return array the manifest
     */
    public function recover(string $folder): array
    {
        $folder = rtrim($folder, '/');
        // R6z: a folder named in the old layout (…/plires/antigrafa/<name>): renamed first, then read under its new path
        if (basename(dirname($folder)) === 'antigrafa' && basename(dirname($folder, 2)) === BackupLayout::LEGACY_ROOT) {
            $parent = dirname($folder, 3);
            BackupLayout::adopt($parent);
            $folder = $parent.'/'.BackupDestination::FULL_SUBDIR.'/'.FullBackups::DIR.'/'.basename($folder);
        }
        $manifest = FullBackups::readManifest($folder);
        if ($manifest === null) {
            if (is_file($folder.'/'.FullBackups::MANIFEST.Sealed::SUFFIX)) {
                throw new RuntimeException(FullBackups::manifestProblem($folder));
            }
            throw new \App\Exceptions\TwoLanguageException('Ο φάκελος '.$folder.' δεν έχει πλήρες αντίγραφο (manifest.json).',
                'The folder '.$folder.' holds no full backup (manifest.json).');
        }
        // <directory>/copies/<name>: the store is <directory>/store
        $directory = dirname($folder, 2);
        // AR01c: the removed years as the table (if it can be read) and the signed ledgers say: their files are let go of
        $removed = \App\Services\Archive\DetachedYears::removedForRecovery($directory);
        if (($problem = \App\Services\Archive\DetachedYears::recoveryProblem($removed, $directory)) !== null) {
            throw new RuntimeException($problem);
        }
        self::verifyContents($folder, $directory, \App\Services\Archive\DetachedYears::filterManifest($manifest, $removed));
        $done = $this->locked(function () use ($folder, $directory, $manifest) {
            Artisan::call('down', ['--retry' => 60, '--refresh' => 30]);
            $this->database->load($folder.'/'.$manifest['database']['file']);
            Artisan::call('migrate', ['--force' => true]);
            \App\Services\Archive\DetachedYears::forget();
            // R6z: a database dumped before the English names holds the old folders' paths (the migration cannot take
            // the lock this restore holds)
            BackupLayout::adopt(dirname($directory));
            $now = CarbonImmutable::now();
            // the backup's own records: a restore that was running when it was made ended; this backup itself done
            DB::table('full_restores')->whereIn('status', [FullRestore::QUEUED, FullRestore::RUNNING])->update(['status' => FullRestore::FAILED,
                'finished_at' => $now, 'progress' => null,
                'error' => 'Η εφαρμογή επανήλθε από τον υπεύθυνο του διακομιστή με το αντίγραφο '.basename($folder).'.']);
            // the backup's own row was «running», still without its name, when its database was dumped (one backup at a
            // time): completed from the manifest, so it is listed again
            $row = ['name' => basename($folder), 'status' => FullBackup::OK, 'finished_at' => $now, 'progress' => null,
                'directory' => $directory, 'app_commit' => $manifest['app_commit'] ?? null,
                'last_migration' => $manifest['last_migration'] ?? null, 'protocols' => (int) ($manifest['counts']['protocols'] ?? 0),
                'files' => (int) ($manifest['counts']['files'] ?? 0), 'files_bytes' => (int) ($manifest['counts']['bytes'] ?? 0),
                'database_bytes' => (int) ($manifest['database']['size'] ?? 0),
                'key_fingerprint' => $manifest['encryption']['key'] ?? null];
            if (! DB::table('full_backups')->where('name', basename($folder))->exists()
                && DB::table('full_backups')->where('status', FullBackup::RUNNING)->update($row) === 0) {
                $created = CarbonImmutable::parse($manifest['created_at'] ?? $now);
                DB::table('full_backups')->insert($row + ['kind' => (string) ($manifest['kind'] ?? 'manual'),
                    'requested_at' => $created, 'started_at' => $created]);
            }
            // AR01c: the record merged from the ledgers (this store's too), the removed years' rows deleted again
            $re = \App\Services\Archive\DetachedYears::reapply(DB::connection(), $directory, basename($folder));
            $this->signEveryoneOut();
            $this->restoreFiles($directory, \App\Services\Archive\DetachedYears::filterManifest($manifest, null, $re['keep']), $re['skip']);
            Artisan::call('up');

            return true;
        });
        if ($done === null) {
            throw new \App\Exceptions\TwoLanguageException('Γίνεται ένα αντίγραφο ή ένας έλεγχος· δοκιμάστε ξανά όταν τελειώσει.',
                'A backup or a check is under way: try again when it is done.');
        }

        return $manifest;
    }

    /**
     * The backups' records and settings as they are now (before any load: review of the roll-back, a snapshot taken
     * after a failed load would be the old backup's and lose this restore's own row and the newer backups).
     *
     * Z33 (C27): also `./ops.sh restore` (backups:keep-records), before it loads an older database.
     * Z33 (R5): only what exists is kept. A table that is missing is left out (putBack() leaves the loaded one as it is),
     * and a database with no backups' records at all keeps **nothing**, settings included: that is a new PC (install.md
     * steps 1–4, no tables; or step 5's `migrate --seed`, empty ones) about to load the old server's dump, whose records
     * (its full backups on the NAS, the years moved to ΑΡΙΑΔΝΗ) must stay, not be replaced by empty tables. A server in
     * use has rows (the daily backups; a restore from the page has its own `full_restores` row); one that has none is
     * no worse off than before C27 (the loaded records stay).
     *
     * @return array{tables: array<string, list<array>>, settings: list<array>}
     */
    public function keep(): array
    {
        $tables = [];
        foreach (self::KEPT_TABLES as $table) {
            if (Schema::hasTable($table)) {
                $tables[$table] = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
            }
        }
        if (array_filter($tables) === []) {
            return ['tables' => [], 'settings' => []];
        }
        if (! Schema::hasTable('configs')) {
            return ['tables' => $tables, 'settings' => []];
        }
        $settings = DB::table('configs')->get()->filter(fn ($r) => preg_match(self::KEPT_SETTINGS, (string) $r->key))
            ->map(fn ($r) => (array) $r)->values()->all();

        return ['tables' => $tables, 'settings' => $settings];
    }

    /** The database and the files of $backup put in place (steps 4 and 5), the records and settings of $kept put back */
    private function apply(FullRestore $restore, FullBackup $backup, array $manifest, array $kept): void
    {
        $this->step($restore, 'Η βάση δεδομένων…');
        $this->database->load($backup->folder().'/'.$manifest['database']['file']);
        Artisan::call('migrate', ['--force' => true]);

        $this->putBack($kept);
        // AR01c: a removed year never comes back: its rows deleted again, its files not restored
        \App\Services\Archive\DetachedYears::forget();
        $re = \App\Services\Archive\DetachedYears::reapply(DB::connection(), (string) $backup->directory, $backup->name);
        $this->signEveryoneOut();

        $this->step($restore, 'Τα αρχεία…');
        $this->restoreFiles((string) $backup->directory, \App\Services\Archive\DetachedYears::filterManifest($manifest, null, $re['keep']), $re['skip']);
    }

    /**
     * The records and settings of keep() put back after a load and `migrate` (the tables as they were, the settings by
     * key). Z33 (C27): also `./ops.sh restore` (backups:keep-records --put-back).
     * Z33 (R6): only the tables in $kept are replaced; each row narrowed to the columns the table has now (`update --back`
     * runs the older code's put-back with the rows a newer version kept, with its added columns); all of it one
     * transaction, so a failure leaves the loaded records as they were instead of an emptied table.
     *
     * @param  array{tables: array<string, list<array>>, settings: list<array>}  $kept
     */
    public function putBack(array $kept): void
    {
        DB::transaction(function () use ($kept) {
            foreach ($kept['tables'] as $table => $rows) {
                if (! in_array($table, self::KEPT_TABLES, true) || ! Schema::hasTable($table)) {
                    continue;
                }
                $columns = array_flip(Schema::getColumnListing($table));
                DB::table($table)->delete();
                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($table)->insert(array_map(fn ($row) => array_intersect_key((array) $row, $columns), $chunk));
                }
            }
            $columns = array_flip(Schema::getColumnListing('configs'));
            foreach ($kept['settings'] as $row) {
                if (preg_match(self::KEPT_SETTINGS, (string) ($row['key'] ?? ''))) {
                    DB::table('configs')->updateOrInsert(['key' => $row['key']], array_diff_key(array_intersect_key($row, $columns), ['id' => true]));
                }
            }
        });
    }

    /** After a load: everyone signs in again, and the cache's marks that point into the old database forgotten */
    private function signEveryoneOut(): void
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->delete();   // everyone signs in again (the restored users and passwords)
        }
        // review of R6s: a «Να με θυμάσαι» cookie would still match the restored remember_token (even one revoked by a
        // password change after the backup): cleared, as UserAccounts does when it revokes access
        DB::table('users')->update(['remember_token' => null]);
        // review of R6s: the inbox's «already registered» marks are in the cache, not the database: forgotten, so an e-mail
        // whose protocol the restore removed can be registered again
        \App\Services\Mail\InboxClaims::forgetAll();
    }

    /**
     * storage/app made to match the manifest (the backups' folders, stamped copies and uploads in flight left out).
     * AR01c: $skip (the files of a removed year's rows deleted again) is neither written nor kept.
     *
     * @param  list<string>  $skip
     */
    private function restoreFiles(string $directory, array $manifest, array $skip = []): void
    {
        $base = FullBackups::storageRoot();
        $store = FileStore::for($directory, $manifest);
        $wanted = [];
        $skip = array_flip($skip);
        foreach ($manifest['files'] as $f) {
            if (isset($skip[$f['path']])) {
                continue;
            }
            $wanted[$f['path']] = true;
            $target = $base.'/'.$f['path'];
            if (is_file($target) && filesize($target) === (int) $f['size'] && hash_file('sha256', $target) === $f['sha256']) {
                continue;
            }
            if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0775, true) && ! is_dir(dirname($target))) {
                throw new RuntimeException('δεν δημιουργείται ο φάκελος '.dirname($f['path']).'.');
            }
            $tmp = $target.'.restore-'.bin2hex(random_bytes(4));
            if (! self::copyOut($store, $f['sha256'], $tmp) || hash_file('sha256', $tmp) !== $f['sha256'] || ! @rename($tmp, $target)) {
                @unlink($tmp);
                throw new RuntimeException('δεν γράφτηκε το αρχείο '.$f['path'].'.');
            }
            // review of R6s: its modification time is left as now, not set back to the backup's: a time older than the
            // safety backup's listing would let the next backup take it for the safety backup's version, unread
        }
        foreach (array_keys(FullBackups::listFiles()) as $rel) {
            if (! isset($wanted[$rel]) && ! @unlink($base.'/'.$rel) && is_file($base.'/'.$rel)) {
                throw new RuntimeException('δεν διαγράφηκε το αρχείο '.$rel.'.');
            }
        }
        // stamped copies are named by the attachment's id: after a restore an id may be another file's
        File::cleanDirectory($base.'/'.'stamped');
    }

    /** A stored file copied out (R6u: decrypted on the way); false when it cannot be */
    private static function copyOut(FileStore $store, string $hash, string $target): bool
    {
        try {
            return @copy($store->source($hash), $target);
        } catch (RuntimeException) {
            return false;
        }
    }

    /** The progress shown on the page; never a reason to stop (during a roll-back the table may be gone) */
    private function step(FullRestore $restore, string $text): void
    {
        try {
            FullRestore::whereKey($restore->id)->update(['progress' => $text]);
        } catch (\Throwable) {
        }
    }

    /** @param  array{to: list<string>, office: string}|null  $audience  read before the tables were replaced */
    private function finish(FullRestore $restore, string $status, ?string $error, ?array $audience = null): FullRestore
    {
        $values = ['status' => $status, 'finished_at' => CarbonImmutable::now(), 'progress' => null,
            'error' => $error === null ? null : mb_substr($error, 0, 2000)];
        try {
            // by query: the table was just replaced, the model in memory may be older than the row
            FullRestore::whereKey($restore->id)->update($values);
            $restore = FullRestore::find($restore->id) ?? $restore->forceFill($values);
        } catch (\Throwable $e) {
            // review of R6s: the database is half-replaced (its table gone): the e-mail still tells what to do
            Log::critical('Restore: the result could not be recorded', ['restore' => $restore->id, 'status' => $status, 'error' => $error]);
            $restore->forceFill($values);
        }
        try {
            $this->notifier->sendRestore($restore, $audience);
        } catch (\Throwable $e) {
            Log::critical('Restore: the e-mail could not be sent', ['error' => $e->getMessage()]);
        }

        return $restore;
    }

    /** Holding no lock, nothing runs: a restore still «running» was cut off (the server switched off) */
    private function closeStale(): void
    {
        if (! FullRestore::where('status', FullRestore::RUNNING)->exists()) {
            return;
        }
        $this->backups->exclusively(function () {
            FullRestore::where('status', FullRestore::RUNNING)->update(['status' => FullRestore::FAILED, 'finished_at' => CarbonImmutable::now(),
                'progress' => null, 'error' => 'Διακόπηκε πριν ολοκληρωθεί (π.χ. κλείσιμο του διακομιστή). Ελέγξτε την εφαρμογή· '
                    .'το αντίγραφο της προηγούμενης κατάστασης είναι στη λίστα («πριν από επαναφορά»).']);
        });
    }

    /**
     * The banner for administrators: a restore waiting, or one that ended and nobody clicked «Το είδα».
     *
     * @return array{type: string, message: string, id: ?int, kind: string}|null
     */
    public static function alert(): ?array
    {
        $r = FullRestore::orderByDesc('id')->first();
        if ($r === null) {
            return null;
        }
        if ($r->status === FullRestore::QUEUED) {
            return ['type' => 'warning', 'id' => null, 'kind' => 'restore',
                'message' => 'Ζητήθηκε επαναφορά του αντιγράφου της '.($r->backup ? self::dateOf($r->backup) : $r->backup_name)
                    .': μέσα σε ένα λεπτό η εφαρμογή κλείνει για όλους για λίγα λεπτά.'];
        }
        if ($r->alert_seen_at !== null || ! in_array($r->status, [FullRestore::OK, FullRestore::FAILED, FullRestore::ROLLED_BACK], true)) {
            return null;
        }

        return match ($r->status) {
            FullRestore::OK => ['type' => 'success', 'id' => $r->id, 'kind' => 'restore',
                'message' => 'Έγινε επαναφορά του αντιγράφου '.$r->backup_name.'. Ελέγξτε τα πρωτόκολλα και τα συνημμένα.'],
            default => ['type' => 'danger', 'id' => $r->id, 'kind' => 'restore', 'message' => strtok((string) $r->error, "\n")],
        };
    }
}
