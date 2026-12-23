<?php

namespace App\Services\Backups;

use App\Models\FullBackup;
use App\Services\DatabaseBackup;
use App\Support\AppVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * R6q (owner, 2026-12-04): the full backup: everything needed to put the system back as it was at that moment, the
 * whole database and every file of storage/app (attachments, trash, stamp, logo …; not the backups themselves and not
 * the disposable stamped copies). `.env` is not in it (owner): the page says so.
 *
 * Layout, in BackupDestination::fullRoot() (<chosen folder>/full-backups, or storage/app/arxeio/backups/full-backups;
 * R6z: English names, BackupLayout renames an older one):
 *   copies/<name>/manifest.json      what the backup holds: versions, protocol years, every file (path, sha256, size)
 *   copies/<name>/database.sql.gz    the database (DatabaseBackup: mysqldump, checked)
 *   store/<ab>/<sha256>              the shared store (FileStore): each file once, for every backup that has it
 * A backup is written as «.<name>.partial» and renamed when complete and checked.
 *
 * It runs in the scheduler container (`backups:full`, every minute), never in a web request: the first one copies
 * every file of every year. The page only asks for one (request()); the work() call makes it, and checks backups
 * asked to be checked. One at a time (a cache lock), so deleting a backup never removes a file a backup being written
 * still needs.
 *
 * R6t (owner, 2026-12-04): a backup or a check can be cancelled (cancel()): one waiting at once; one being made stops at
 * its next step (between files, after the database copy) and its half-written folder is removed; with nobody working on
 * it (the scheduler not running) it is closed at once. A cancelled backup sends no e-mail and raises no banner.
 *
 * R6u (owner, 2026-12-04): optional encryption (Ρυθμίσεις, `fullBackupEncrypt`, off by default) with the key of .env
 * (BackupKey): the database as database.sql.gz.enc, the manifest as manifest.json.enc and every file of the store
 * encrypted under a keyed name (FileStore); the manifest keeps the contents' SHA-256 and names the key's fingerprint.
 * Nothing is written unencrypted on the backup disk (the dump is made in storage/framework and encrypted from there).
 * Backups made before, or with the setting off, stay as they were and readable.
 *
 * P06 (owner, 2026-12-08): each backup's folder holds a README.txt (BackupTools: how to get ordinary folders from it),
 * and the root the conversion tools (convert-to-folders.*); exports/ (FullExports) holds backups written out as folders.
 *
 * Shaped for later (BACKLOG AR01/AR02, owner 2026-12-04): the manifest lists the protocol years it holds and each
 * file's year, so old years can be moved to a read-only archive warehouse from a checked backup.
 */
final class FullBackups
{
    public const FORMAT = 1;

    public const MANIFEST = 'manifest.json';

    public const DATABASE = 'database.sql.gz';

    /** R6z: the database file of a backup made before the English names (the manifest names it) */
    public const LEGACY_DATABASE = 'vasi.sql.gz';

    public const DIR = 'copies';

    /** R6u: the cipher named in an encrypted backup's manifest */
    public const CIPHER = 'xchacha20poly1305-secretstream';

    /** full-<Y-m-d_His>; R6z: plires-… before the English names */
    public const NAME_PATTERN = '/^(full|plires)-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?$/';

    /** Paths under storage/app left out: the backups themselves, the stamped copies (made again on demand), uploads in flight */
    public const EXCLUDED = ['arxeio/backups/', 'stamped/', 'livewire-tmp/'];

    /**
     * R5zj: also left out of new backups, but NOT in EXCLUDED: a manifest naming an EXCLUDED path is refused, and older
     * backups hold these (the inbox's e-mails kept from the mail server: they are still there, or were registered)
     */
    public const NOT_COPIED = ['mail-cache/', 'forwards/'];   // FR04: e-mails about to be sent: after a restore never by themselves

    private const LOCK = 'full-backup';

    private const LOCK_SECONDS = 12 * 3600;

    public function __construct(private DatabaseBackup $database, private BackupNotifier $notifier) {}

    /**
     * «Πλήρες αντίγραφο τώρα»: asked for; the scheduler makes it within a minute. Null when one is already waiting or running.
     * Z51: an administrator's is not refused for a scheduled one that only waits for the working hours to end.
     */
    public function request(?int $userId, string $kind = 'manual', ?CarbonImmutable $coveredAt = null): ?FullBackup
    {
        return DB::transaction(function () use ($userId, $kind, $coveredAt) {
            $busy = FullBackup::whereIn('status', [FullBackup::QUEUED, FullBackup::RUNNING])->lockForUpdate();
            if (! in_array($kind, ScheduledFullBackups::SCHEDULED, true) && \App\Support\WorkingHours::holds()) {
                $busy->where(fn ($q) => $q->where('status', FullBackup::RUNNING)->orWhereNotIn('kind', ScheduledFullBackups::SCHEDULED));
            }
            if ($busy->exists()) {
                return null;
            }

            return FullBackup::create(['kind' => $kind, 'status' => FullBackup::QUEUED, 'requested_at' => CarbonImmutable::now(),
                'covered_at' => $coveredAt, 'user_id' => $userId]);
        });
    }

    /** «Έλεγχος»: every file of the backup read again against its manifest, by the scheduler */
    public function requestVerify(FullBackup $backup): bool
    {
        if ($backup->status !== FullBackup::OK || $backup->busy()) {
            return false;
        }
        $backup->update(['verify_status' => FullBackup::QUEUED, 'verify_error' => null, 'alert_seen_at' => null,
            'cancel_requested_at' => null, 'cancelled_by' => null]);

        return true;
    }

    /**
     * R6t: «Ακύρωση». A backup waiting is cancelled at once; one being made, or a check, stops at its next step (the
     * scheduler sees cancel_requested_at); when nobody holds the lock (the scheduler is not running) it is closed now.
     *
     * @return string|null the message for the page; null when nothing waits or runs
     */
    public function cancel(FullBackup $backup, ?int $userId): ?string
    {
        $now = CarbonImmutable::now();
        $queued = DB::transaction(function () use ($backup, $userId, $now) {
            $row = FullBackup::whereKey($backup->id)->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }
            if ($row->status === FullBackup::QUEUED) {
                $row->update(['status' => FullBackup::CANCELLED, 'finished_at' => $now, 'cancel_requested_at' => $now,
                    'cancelled_by' => $userId, 'progress' => null]);

                return 'backup';
            }
            if ($row->verify_status === FullBackup::QUEUED) {
                $row->update(['verify_status' => null, 'progress' => null]);

                return 'check';
            }
            if ($row->status === FullBackup::RUNNING || $row->verify_status === FullBackup::RUNNING) {
                $row->update(['cancel_requested_at' => $now, 'cancelled_by' => $userId, 'progress' => 'Ακύρωση…']);

                return 'running';
            }

            return 'idle';
        });
        if ($queued === 'backup') {
            return 'Ακυρώθηκε το πλήρες αντίγραφο.';
        }
        if ($queued === 'check') {
            return 'Ακυρώθηκε ο έλεγχος.';
        }
        if ($queued !== 'running') {
            return null;
        }
        // nobody works on it (the lock is free): the scheduler is not running, or was stopped mid-way
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if ($lock->get()) {
            try {
                $this->closeStale();
            } finally {
                $lock->release();
            }

            return 'Ακυρώθηκε.';
        }

        return 'Ζητήθηκε ακύρωση· σταματά στο επόμενο βήμα του.';
    }

    /**
     * Z51 (Codex review R05): the backups that may start now. The working hours stopped only new requests: a scheduled
     * or catch-up backup already waiting (behind a busy lock, a long daily backup, a restart) started when the lock was
     * free, also in the working hours. It now waits for their end; an administrator's starts at once.
     *
     * @return \Illuminate\Database\Eloquent\Builder<FullBackup>
     */
    public static function claimable(): \Illuminate\Database\Eloquent\Builder
    {
        return FullBackup::where('status', FullBackup::QUEUED)
            ->when(\App\Support\WorkingHours::holds(), fn ($q) => $q->whereNotIn('kind', ScheduledFullBackups::SCHEDULED));
    }

    /**
     * The scheduler's call (every minute): the backups asked for, then the checks asked for.
     *
     * @return list<FullBackup> the backups made or checked (none when nothing waits or another run holds the lock)
     */
    public function work(): array
    {
        // AR01c: no backup captures a year half-removed (its removal resumes first, even after a crash freed the lock)
        if (\App\Services\Archive\DetachedYears::removalUnderway()) {
            return [];
        }
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if (! $lock->get()) {
            return [];
        }
        try {
            // R6z: folders of the old layout (a chosen disk not available at the update) renamed when it is here again
            BackupLayout::adoptAll();
            // P06: the conversion tools kept up to date in every backups' folder, and a README.txt in each backup made
            // before them; at most once an hour (a USB disk is not read every minute); never stops a backup
            if (Cache::add('backup-tools-refreshed', true, 3600)) {
                BackupTools::refresh();
            }
            $this->closeStale();
            $done = [];
            while ($next = self::claimable()->orderBy('id')->first()) {
                // R6t: started only if still waiting (it may have been cancelled since it was read)
                if (FullBackup::whereKey($next->id)->where('status', FullBackup::QUEUED)
                    ->update(['status' => FullBackup::RUNNING, 'started_at' => CarbonImmutable::now()]) === 0) {
                    continue;
                }
                $done[] = $this->make($next->fresh());
            }
            while ($next = FullBackup::where('verify_status', FullBackup::QUEUED)->orderBy('id')->first()) {
                // review of R6t: claimed only if still waiting (a check cancelled after it was read is not run)
                if (FullBackup::whereKey($next->id)->where('verify_status', FullBackup::QUEUED)
                    ->update(['verify_status' => FullBackup::RUNNING]) === 0) {
                    continue;
                }
                $next->refresh();
                try {
                    $done[] = $this->verify($next);
                } catch (Cancelled) {
                    // R6t: a check cancelled goes back to «not checked»
                    // by query: the model read before the cancel has no flag in memory, so update() would skip it
                    FullBackup::whereKey($next->id)->update(['verify_status' => null, 'progress' => null, 'cancel_requested_at' => null, 'cancelled_by' => null]);
                } catch (\Throwable $e) {
                    // review of R6q: a check that cannot finish is a failed check, never one left «running» for ever
                    Log::error('Full backup check failed', ['id' => $next->id, 'error' => $e->getMessage()]);
                    $next->update(['verify_status' => FullBackup::FAILED, 'verified_at' => CarbonImmutable::now(), 'progress' => null,
                        'verify_error' => 'Ο έλεγχος δεν ολοκληρώθηκε: '.mb_substr($e->getMessage(), 0, 500)]);
                    $this->notifier->sendFull($next, verified: true);
                    $done[] = $next;
                }
            }

            return $done;
        } finally {
            $lock->release();
        }
    }

    /**
     * R6s: a full backup made at once by a caller that already holds the lock (the safety backup before a restore):
     * no request row waits for work(), which would find the lock taken.
     */
    public function makeLocked(string $kind, ?int $userId = null): FullBackup
    {
        $now = CarbonImmutable::now();
        $backup = FullBackup::create(['kind' => $kind, 'status' => FullBackup::RUNNING, 'requested_at' => $now,
            'started_at' => $now, 'user_id' => $userId]);

        return $this->make($backup)->fresh();
    }

    /** Asked for and made at once, in this process (`backups:full --now`, ops.sh, tests) */
    public function makeNow(?int $userId = null, string $kind = 'manual'): ?FullBackup
    {
        $backup = $this->request($userId, $kind);
        if ($backup === null) {
            return null;
        }
        $this->work();

        return $backup->fresh();
    }

    /**
     * Deletes a backup (its folder) and then (unless $collect is false) the files of the store no remaining backup lists.
     *
     * @return string|null why it was not deleted
     */
    public function delete(FullBackup $backup, bool $collect = true, bool $locked = false): ?string
    {
        if ($backup->busy()) {
            return 'Το αντίγραφο είναι σε εξέλιξη.';
        }
        // $locked: the caller holds the lock (exclusively(): the tiers delete several and clean once, under one lock)
        $lock = $locked ? null : Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if ($lock !== null && ! $lock->get()) {
            return 'Γίνεται ένα αντίγραφο ή ένας έλεγχος· δοκιμάστε όταν τελειώσει.';
        }
        try {
            $folder = $backup->folder();
            if ($folder !== null && ! self::removeInside($folder, (string) $backup->directory)) {
                return 'Ο φάκελος '.$folder.' δεν επιτρέπει διαγραφή.';
            }
            $backup->delete();
            // R6r: the tiers delete several, then clean once
            if ($collect && $backup->directory && is_dir($backup->directory)) {
                $this->collect($backup->directory);
            }

            return null;
        } finally {
            $lock?->release();
        }
    }

    /**
     * Review of R6r: $work runs holding the lock no backup or check runs without, so a clean-up of the store never meets
     * a backup being written. Null (and $work not run) when the lock is held.
     */
    public function exclusively(callable $work): mixed
    {
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if (! $lock->get()) {
            return null;
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /**
     * Removes the store's files that no backup in it lists. Skipped when a manifest cannot be read (a damaged one would
     * otherwise make its files look unneeded).
     *
     * @return array{files: int, bytes: int}|null
     */
    public function collect(string $root): ?array
    {
        $dir = $root.'/'.self::DIR;
        // review of R6q: a folder that cannot be listed (permissions) must not look like «no backups», or every stored
        // file would be removed
        $names = @scandir($dir);
        if ($names === false) {
            Log::warning('Full backup: the backups folder cannot be listed, the store is not cleaned', ['folder' => $dir]);

            return null;
        }
        $keep = [];
        $read = 0;
        $removed = \App\Services\Archive\DetachedYears::removed();   // AR01c: the table's, never a ledger's
        foreach ($names as $name) {
            if (! preg_match(self::NAME_PATTERN, $name) || ! is_dir($dir.'/'.$name)) {
                continue;
            }
            $manifest = self::readManifest($dir.'/'.$name);
            if ($manifest === null) {
                Log::warning('Full backup: a manifest cannot be read, the store is not cleaned', ['folder' => $dir.'/'.$name]);

                return null;
            }
            $read++;
            try {
                $names = FileStore::for($root, $manifest);   // R6u: an encrypted backup's files have keyed names
            } catch (RuntimeException) {
                Log::warning('Full backup: a backup\'s key is not in .env, the store is not cleaned', ['folder' => $dir.'/'.$name]);

                return null;
            }
            foreach ($manifest['files'] as $f) {
                // AR01c: the files of a removed year are let go of (the year is in its package); one shared by content
                // with any other entry stays, through that entry
                if (! \App\Services\Archive\DetachedYears::released($f, $manifest, $removed)) {
                    $keep[$names->name($f['sha256'])] = true;
                }
            }
        }
        // every good backup the database knows in this store must have been read
        $known = FullBackup::where('status', FullBackup::OK)->where('directory', $root)->whereNotNull('name')->count();
        if ($read < $known) {
            Log::warning('Full backup: fewer manifests than backups, the store is not cleaned', ['read' => $read, 'known' => $known]);

            return null;
        }

        return (new FileStore($root))->collect($keep);
    }

    /**
     * R6u: the key new backups are encrypted with; null when encryption is off. On without a usable key: the backup fails
     * (never written unencrypted when the administrators asked for it encrypted).
     */
    public static function encryptionKey(): ?BackupKey
    {
        if ((string) \App\Models\Config::getConfigValueOf('fullBackupEncrypt') !== '1') {
            return null;
        }

        return BackupKey::current() ?? throw new RuntimeException('Η κρυπτογράφηση των αντιγράφων είναι ενεργή, αλλά: '.BackupKey::problem());
    }

    /** R6u: a temporary file of the server (storage/framework), never on the backup disk; removed by the caller */
    public static function tempPath(string $name): string
    {
        return storage_path('framework').'/backup-'.bin2hex(random_bytes(6)).'-'.$name;
    }

    private function make(FullBackup $backup): FullBackup
    {
        $root = BackupDestination::fullRoot();
        $backup->update(['status' => FullBackup::RUNNING, 'started_at' => $backup->started_at ?? CarbonImmutable::now(), 'directory' => $root,
            'progress' => 'Αρχεία…']);
        $partial = null;
        $plainDump = null;
        try {
            $key = self::encryptionKey();
            $chosen = BackupDestination::chosen();
            if ($chosen !== null && ($problem = BackupDestination::problem($chosen)) !== null) {
                throw new RuntimeException('Φάκελος '.$chosen.': '.$problem);
            }
            // review of R6z: the old folder (plires) still there means its rename failed (permissions): writing a new
            // layout next to it would make the rename refuse for ever (both exist) and leave the old backups unreachable
            $legacy = dirname($root).'/'.BackupLayout::LEGACY_ROOT;
            if (is_dir($legacy) && ! BackupLayout::adopt(dirname($root))) {
                throw new RuntimeException('Ο φάκελος '.$legacy.' των προηγούμενων αντιγράφων δεν μετονομάστηκε σε '
                    .BackupDestination::FULL_SUBDIR.' (δικαιώματα;). Ζητήστε από τον υπεύθυνο του διακομιστή να το ελέγξει· '
                    .'το επόμενο αντίγραφο θα γίνει μόλις μετονομαστεί.');
            }
            $dir = $root.'/'.self::DIR;
            if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new RuntimeException("Δεν δημιουργείται ο φάκελος $dir.");
            }
            $name = $this->name($dir);
            $partial = $dir.'/.'.$name.'.partial';
            if (! @mkdir($partial, 0775)) {
                throw new RuntimeException("Δεν δημιουργείται ο φάκελος $partial.");
            }

            // review of R6q: the files are copied BEFORE the database, then what changed or appeared during it. A path
            // gone by then keeps the content copied before: the database may still point to it (a file moved to the
            // trash after the dump). An extra old path on a restore is harmless; a missing one is not.
            $store = new FileStore($root, $key);
            $yearsBefore = self::yearsOfFiles();
            $stats = ['new_files' => 0, 'new_bytes' => 0];
            // the real clock (not Carbon's): a file is trusted unchanged only if its mtime is older than a listing
            [$previous, $previousListedAt] = $this->previousFiles($root);
            $listedAt = time();
            $before = $this->capture(self::listFiles(), $store, $previous, $previousListedAt, $stats, $backup);
            $this->stopIfCancelled($backup);
            $backup->update(['progress' => 'Η βάση δεδομένων…']);
            // review of R6v: the rows counted just before and just after the dump; equal, they are the dump's own (its
            // snapshot is between), and the test restore may hold the loaded database to them
            $countsBefore = self::rowCounts(DB::connection());
            if ($key === null) {
                $dbFile = self::DATABASE;
                $this->database->dump($partial.'/'.$dbFile);
                $dbHash = hash_file('sha256', $partial.'/'.$dbFile);
                $dbSize = filesize($partial.'/'.$dbFile);
            } else {
                // R6u: made on the server, encrypted onto the backup disk, the plain copy removed
                $plainDump = self::tempPath(self::DATABASE);
                $this->database->dump($plainDump);
                $dbFile = self::DATABASE.Sealed::SUFFIX;
                ['sha256' => $dbHash, 'size' => $dbSize] = Sealed::sealFile($plainDump, $partial.'/'.$dbFile, $key);
                @unlink($plainDump);
                $plainDump = null;
            }
            $countsAfter = self::rowCounts(DB::connection());
            $this->stopIfCancelled($backup);
            $files = array_replace($before, $this->capture(self::listFiles(), $store, $before, $listedAt, $stats, $backup));
            // a file moved to the trash while this backup ran, and not copied at its old path (moved during the dump):
            // also under the path it came from
            // AR01c: a file's year only when the lists before and after the dump agree (else null: never let go of)
            $years = self::agreeing($yearsBefore, self::yearsOfFiles());
            foreach (DB::table('attachments')->whereNotNull('trashed_from')->whereNotNull('savedPath')
                ->where('deleted_at', '>=', $backup->started_at)->pluck('savedPath', 'trashed_from') as $from => $now) {
                if (! isset($files[$from]) && isset($files[$now])) {
                    $files[$from] = ['path' => $from] + $files[$now];
                }
            }
            ksort($files, SORT_STRING);
            $entries = [];
            foreach ($files as $rel => $e) {
                $entries[] = ['path' => $rel, 'sha256' => $e['sha256'], 'size' => $e['size'], 'mtime' => $e['mtime'], 'year' => $years[$rel] ?? null];
            }
            $stats['files'] = count($entries);
            $stats['files_bytes'] = array_sum(array_column($entries, 'size'));

            $this->stopIfCancelled($backup);
            $backup->update(['progress' => 'Έλεγχος…']);
            foreach ($entries as $e) {
                if (! $store->has($e['sha256'], $e['size'])) {
                    throw new RuntimeException('Το αρχείο '.$e['path'].' δεν γράφτηκε σωστά στον φάκελο των αντιγράφων.');
                }
            }
            $protocolYears = DB::table('protocols')->distinct()->orderBy('etos')->pluck('etos')
                ->map(fn ($y) => (int) $y)->filter()->values()->all();
            $manifest = [
                'format' => self::FORMAT,
                'application' => 'Ηλεκτρονικό Πρωτόκολλο',
                'name' => $name,
                'kind' => $backup->kind,
                'created_at' => CarbonImmutable::now()->toIso8601String(),
                'listed_at' => $listedAt,
                'app_commit' => AppVersion::commit(),
                'last_migration' => AppVersion::lastMigration(),
                'env_included' => false,
                // R6u: an encrypted backup's file is database.sql.gz.enc; sha256 and size are of the content
                'database' => ['file' => $dbFile, 'sha256' => $dbHash, 'size' => $dbSize],
                // AR01c: each file's year by years_rule 2 (yearsOfFiles(): live and deleted protocols, a path of two years
                // or moved meanwhile null); the years removed for good (not in it) and locked (still in it). FORMAT stays
                // 1: these keys are additive, and a new FORMAT would make every older backup unreadable
                'years_rule' => 2,
                'scope' => ['years' => $protocolYears, 'detached_years' => \App\Services\Archive\DetachedYears::removed(),
                    'locked_years' => array_values(array_diff(\App\Services\Archive\DetachedYears::frozen(), \App\Services\Archive\DetachedYears::removed()))],
                // R6v: users and protocols per year too, for the test restore's comparison; counts_exact: nothing changed
                // while the database was dumped, so these are the dump's counts (else the test does not compare them)
                'counts' => $countsAfter + ['files' => $stats['files'], 'bytes' => $stats['files_bytes'],
                    'counts_exact' => $countsBefore === $countsAfter],
                'store' => FileStore::DIR,
                'files' => $entries,
            ];
            if ($key !== null) {
                $manifest['encryption'] = ['cipher' => self::CIPHER, 'key' => $key->fingerprint];
            }
            $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if ($key !== null) {
                Sealed::sealString($json, $partial.'/'.self::MANIFEST.Sealed::SUFFIX, $key);
            } elseif (@file_put_contents($partial.'/'.self::MANIFEST, $json) !== strlen($json)) {
                throw new RuntimeException('Δεν γράφτηκε το manifest.json (γεμάτος δίσκος;).');
            }
            // P06: what this folder is and how to get ordinary folders from it; no data in it, so an encrypted backup has it
            // too; in the partial folder, so it appears with the backup (a README not written never stops the backup)
            $readme = BackupTools::readme($name, CarbonImmutable::now(), $key !== null);
            if (@file_put_contents($partial.'/'.BackupTools::README, $readme) !== strlen($readme)) {
                Log::warning('Full backup: its README.txt was not written', ['folder' => $partial]);
            }
            $this->stopIfCancelled($backup);
            if (! @rename($partial, $dir.'/'.$name)) {
                throw new RuntimeException('Δεν ολοκληρώθηκε η εγγραφή του αντιγράφου στον φάκελο '.$dir.'.');
            }
            $partial = null;

            $backup->update($stats + [
                'status' => FullBackup::OK, 'name' => $name, 'finished_at' => CarbonImmutable::now(), 'progress' => null,
                'app_commit' => $manifest['app_commit'], 'last_migration' => $manifest['last_migration'],
                'protocols' => $manifest['counts']['protocols'],
                'years' => $protocolYears === [] ? null : (min($protocolYears) === max($protocolYears) ? (string) min($protocolYears) : min($protocolYears).'–'.max($protocolYears)),
                'database_bytes' => $manifest['database']['size'], 'store_bytes' => $store->bytes(),
            ] + (self::keepsManifestHash() ? ['manifest_sha256' => hash('sha256', $json)] : [])   // Z33: compared by manifestOf()
              + ($key === null ? [] : ['key_fingerprint' => $key->fingerprint]));
            // R6t: a cancel that came after the last step (by query: not in this model's memory)
            FullBackup::whereKey($backup->id)->update(['cancel_requested_at' => null, 'cancelled_by' => null]);
            \App\Services\Archive\DetachedLedger::sync();   // AR01c: the ledger in this backups' folder too
            BackupTools::install($root);   // P06: the conversion tools next to the backups (never throws)
        } catch (Cancelled) {
            // R6t: cancelled on the page: nothing half-written stays, no e-mail, no banner
            if ($plainDump !== null) {
                @unlink($plainDump);
            }
            if ($partial !== null && is_dir($partial)) {
                File::deleteDirectory($partial);
            }
            $backup->update(['status' => FullBackup::CANCELLED, 'finished_at' => CarbonImmutable::now(), 'progress' => null]);

            return $backup;
        } catch (\Throwable $e) {
            Log::error('Full backup failed', ['error' => $e->getMessage()]);
            if ($plainDump !== null) {
                @unlink($plainDump);
            }
            if ($partial !== null && is_dir($partial)) {
                File::deleteDirectory($partial);
            }
            $backup->update(['status' => FullBackup::FAILED, 'finished_at' => CarbonImmutable::now(), 'progress' => null,
                'error' => mb_substr($e->getMessage(), 0, 2000)]);
        }
        $this->notifier->sendFull($backup);

        return $backup;
    }

    /** Every file of the backup read again: the database and each stored file against the manifest's hash */
    private function verify(FullBackup $backup): FullBackup
    {
        $backup->update(['verify_status' => FullBackup::RUNNING, 'progress' => 'Έλεγχος…']);
        $problems = [];
        $folder = $backup->folder();
        $manifest = self::manifestOf($backup);
        if ($manifest === null) {
            $problems[] = self::manifestProblemOf($backup);
        } else {
            // AR01c: the files of removed years are not in the store any more: not a problem (the page says so)
            $manifest = \App\Services\Archive\DetachedYears::filterManifest($manifest);
            // R6u: the key of an encrypted backup must be in .env before anything is read
            $store = FileStore::for((string) $backup->directory, $manifest);
            $db = $folder.'/'.$manifest['database']['file'];
            if (Sealed::hashFile($db) !== $manifest['database']['sha256']) {
                $problems[] = 'Η βάση δεδομένων ('.$manifest['database']['file'].') λείπει ή έχει αλλοιωθεί.';
            }
            $this->stopIfCancelled($backup);   // review of R6t: a large database is read before any file
            $bad = 0;
            $tick = microtime(true);
            $checked = [];
            foreach ($manifest['files'] as $i => $f) {
                $ok = $checked[$f['sha256']] ??= $store->intact($f['sha256'], (int) $f['size']);
                if (! $ok) {
                    // review of R6q: a copy that is itself damaged is removed, so no later backup reuses it (the next one
                    // copies the file from the disk again); a manifest wrong about a good copy only fails this check
                    $store->discardIfDamaged($f['sha256']);
                    if (++$bad <= 5) {
                        $problems[] = 'Λείπει ή έχει αλλοιωθεί: '.$f['path'];
                    }
                }
                if (microtime(true) - $tick > 5) {
                    $this->stopIfCancelled($backup);
                    $backup->update(['progress' => 'Έλεγχος: '.($i + 1).' από '.count($manifest['files']).'…']);
                    $tick = microtime(true);
                }
            }
            if ($bad > 5) {
                $problems[] = '… και άλλα '.($bad - 5).' αρχεία.';
            }
        }
        $this->stopIfCancelled($backup);   // review of R6t: a cancel during the last files is not recorded as a result
        $backup->update(['verify_status' => $problems === [] ? FullBackup::OK : FullBackup::FAILED, 'verified_at' => CarbonImmutable::now(),
            'verify_error' => $problems === [] ? null : implode("\n", $problems), 'progress' => null]);
        if ($problems !== []) {
            $this->notifier->sendFull($backup, verified: true);
        }

        return $backup;
    }

    /** Z33: the column is there (a database of an older version, as a test restore's, has none) */
    private static function keepsManifestHash(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('full_backups', 'manifest_sha256');
    }

    /**
     * Z33 (C24, C25, C11): the manifest of a backup that has a row, refused (null) when it is not the one make() wrote:
     * its SHA-256 is kept in the row. Every reader that loads, restores, checks, exports or reuses a backup's content
     * goes through this; readManifest() alone only for a folder with no row (the emergency restore, the clean-up's scan).
     *
     * @return array{format: int, files: list<array{path: string, sha256: string, size: int}>, database: array{file: string, sha256: string, size: int}}|null
     */
    public static function manifestOf(FullBackup $backup): ?array
    {
        $folder = $backup->folder();

        return $folder === null ? null : self::readManifest($folder, $backup->manifest_sha256);
    }

    /** Why manifestOf() found no manifest for $backup (manifestProblem(), or the manifest was changed after it was made) */
    public static function manifestProblemOf(FullBackup $backup): string
    {
        $folder = $backup->folder();
        if ($folder === null) {
            return 'Το manifest.json λείπει.';
        }
        if ($backup->manifest_sha256 !== null && self::readManifest($folder) !== null) {
            return 'Το manifest του αντιγράφου '.basename($folder).' άλλαξε μετά τη δημιουργία του (δεν είναι αυτό που έγραψε '
                .'η εφαρμογή): το αντίγραφο δεν χρησιμοποιείται. Κάποιος έγραψε στον φάκελο των αντιγράφων.';
        }

        return self::manifestProblem($folder);
    }

    /**
     * $sha256 (Z33): the SHA-256 the manifest's JSON must have (the row's manifest_sha256); null: not compared.
     *
     * @return array{format: int, files: list<array{path: string, sha256: string, size: int}>, database: array{file: string, sha256: string, size: int}}|null
     */
    public static function readManifest(string $folder, ?string $sha256 = null): ?array
    {
        $json = @file_get_contents($folder.'/'.self::MANIFEST);
        if ($json === false && is_file($folder.'/'.self::MANIFEST.Sealed::SUFFIX)) {
            // R6u: an encrypted backup's manifest; unreadable without its key (manifestProblem() says why)
            try {
                $json = Sealed::contents($folder.'/'.self::MANIFEST.Sealed::SUFFIX);
            } catch (RuntimeException) {
                return null;
            }
        }
        // Z33: compared before it is parsed (a plain manifest.json put next to an encrypted backup's fails here too)
        if ($json !== false && $sha256 !== null && ! hash_equals($sha256, hash('sha256', $json))) {
            return null;
        }
        $manifest = $json === false ? null : json_decode($json, true);
        if (! is_array($manifest) || ($manifest['format'] ?? null) !== self::FORMAT || ! is_array($manifest['files'] ?? null)
            || ! isset($manifest['database']['file'], $manifest['database']['sha256'])) {
            return null;
        }
        // review of R6q: every entry as the store expects it, or the manifest is damaged
        foreach ($manifest['files'] as $f) {
            if (! is_array($f) || ! is_string($f['path'] ?? null) || ! is_int($f['size'] ?? null)
                || ! is_string($f['sha256'] ?? null) || ! preg_match('/^[0-9a-f]{64}$/', $f['sha256'])) {
                return null;
            }
            // Z33 (C24, C11): a path a backup can hold, as the export checks it: inside storage/app, never «..», «.» or
            // absolute, never in what a backup leaves out (the backups' own folder). A restore writes $base.'/'.path:
            // one planted on the backups' disk would otherwise write outside (a compiled view: code run on the next page)
            if (! FullBackupExport::safePath($f['path'])
                || array_filter(self::EXCLUDED, fn (string $x) => str_starts_with($f['path'], $x)) !== []) {
                return null;
            }
        }
        if (! is_string($manifest['database']['file']) || basename($manifest['database']['file']) !== $manifest['database']['file']) {
            return null;
        }
        if (isset($manifest['encryption']) && ! is_string($manifest['encryption']['key'] ?? null)) {
            return null;
        }

        return $manifest;
    }

    /** Why readManifest() found no manifest in $folder: missing, damaged, or (R6u) encrypted with a key .env lacks */
    public static function manifestProblem(string $folder): string
    {
        $sealed = $folder.'/'.self::MANIFEST.Sealed::SUFFIX;
        if (! is_file($folder.'/'.self::MANIFEST) && is_file($sealed)) {
            $fingerprint = Sealed::fingerprint($sealed);
            if ($fingerprint !== null && BackupKey::find($fingerprint) === null) {
                return 'Το αντίγραφο '.basename($folder).' είναι κρυπτογραφημένο με το κλειδί '.BackupKey::display($fingerprint)
                    .', που δεν υπάρχει στο .env του διακομιστή (BACKUP_KEY ή BACKUP_OLD_KEYS).';
            }

            return 'Το manifest.json.enc του αντιγράφου '.basename($folder).' έχει αλλοιωθεί.';
        }

        return 'Το manifest.json λείπει ή δεν διαβάζεται ('.$folder.').';
    }

    /**
     * Z33 (C26): a folder of the backups' disk removed with everything in it, only when it really is a folder inside
     * $root. File::deleteDirectory() follows a link given to it (only links inside are left alone): a link planted on
     * the backups' disk (a NAS, a USB disk) in place of a backup's folder would have emptied its target, storage/app
     * itself, at the next prune. A link is removed as a link; a path that resolves outside $root is refused (false).
     */
    public static function removeInside(string $path, string $root): bool
    {
        if (is_link($path)) {
            return @unlink($path) || ! is_link($path);
        }
        if (! file_exists($path)) {
            return true;
        }
        $real = realpath($path);
        $base = realpath($root);
        if ($real === false || $base === false || ! str_starts_with($real, rtrim($base, '/').'/')) {
            return false;
        }
        File::deleteDirectory($path);

        return ! file_exists($path);
    }

    /** storage/app, the root of the files the backup holds */
    public static function storageRoot(): string
    {
        return rtrim(Storage::disk('local')->path(''), '/');
    }

    /**
     * Every file under storage/app the backup holds (EXCLUDED left out, links not followed), and the backups' own
     * folder when it is inside storage/app.
     *
     * @return array<string, array{0: int, 1: int}> relative path => [size, mtime]
     */
    public static function listFiles(): array
    {
        $base = self::storageRoot();
        $files = [];
        if (! is_dir($base)) {
            return $files;
        }
        // the backups' own folders, when the chosen one is somewhere under storage/app
        $own = array_map(fn ($d) => rtrim($d, '/').'/', array_unique([BackupDestination::current(), BackupDestination::fullRoot()]));
        $it = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $f) use ($base, $own) {
                    if ($f->isLink()) {
                        return false;
                    }
                    $rel = substr($f->getPathname(), strlen($base) + 1).($f->isDir() ? '/' : '');
                    foreach ([...self::EXCLUDED, ...self::NOT_COPIED] as $prefix) {
                        if (str_starts_with($rel, $prefix)) {
                            return false;
                        }
                    }

                    $path = $f->getPathname().($f->isDir() ? '/' : '');
                    foreach ($own as $dir) {
                        if (str_starts_with($path, $dir)) {
                            return false;
                        }
                    }

                    return true;
                }
            )
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $files[substr($f->getPathname(), strlen($base) + 1)] = [(int) $f->getSize(), (int) $f->getMTime()];
            }
        }

        return $files;
    }

    /**
     * Each listed file into the store; one unchanged since $known (same size and time, still stored) is not read again.
     * A file gone meanwhile is left out (FileVanished); one that cannot be read fails the backup.
     *
     * @param  array<string, array{0: int, 1: int}>  $files
     * @param  array<string, array{sha256: string, size: int, mtime: int}>  $known
     * @return array<string, array{path: string, sha256: string, size: int, mtime: int}>
     */
    private function capture(array $files, FileStore $store, array $known, int $knownListedAt, array &$stats, FullBackup $backup): array
    {
        $base = self::storageRoot();
        $done = [];
        $tick = microtime(true);
        foreach ($files as $rel => [$size, $mtime]) {
            $k = $known[$rel] ?? null;
            // review of R6s: mtimes are whole seconds; a file rewritten (same size) in the second it was listed has the
            // same mtime as then, so only a file older than that listing is trusted without being read again
            if ($k && $k['size'] === $size && $k['mtime'] === $mtime && $mtime < $knownListedAt && $store->has($k['sha256'], $size)) {
                $hash = $k['sha256'];
            } else {
                try {
                    $put = $store->put($base.'/'.$rel);
                } catch (FileVanished) {
                    continue;   // moved or deleted after it was listed
                }
                [$hash, $size] = [$put['sha256'], $put['size']];
                if ($put['new']) {
                    $stats['new_files']++;
                    $stats['new_bytes'] += $size;
                }
            }
            $done[$rel] = ['path' => $rel, 'sha256' => $hash, 'size' => $size, 'mtime' => $mtime];
            if (microtime(true) - $tick > 5) {
                $this->stopIfCancelled($backup);
                $backup->update(['progress' => 'Αρχεία '.count($done).' από '.count($files).'…']);
                $tick = microtime(true);
            }
        }

        return $done;
    }

    /** The files of the last good backup in this store: a file unchanged since (same size and time) is not read again */
    /** @return array{0: array<string, array{sha256: string, size: int, mtime: int}>, 1: int} the files, and when they were listed */
    private function previousFiles(string $root): array
    {
        $last = FullBackup::where('status', FullBackup::OK)->where('directory', $root)->orderByDesc('id')->first();
        $manifest = $last !== null ? self::manifestOf($last) : null;   // Z33: a changed one is not trusted: every file read
        $files = [];
        foreach ($manifest['files'] ?? [] as $f) {
            $files[$f['path']] = ['sha256' => $f['sha256'], 'size' => (int) $f['size'], 'mtime' => (int) ($f['mtime'] ?? -1)];
        }
        // manifests before listed_at: their creation time less an hour (a backup may take that long; at worst read once more)
        $listedAt = (int) ($manifest['listed_at'] ?? (isset($manifest['created_at']) ? strtotime($manifest['created_at']) - 3600 : 0));

        return [$files, $listedAt];
    }

    /**
     * R6v: the rows the test restore compares (protocols, attachments, users, protocols per year) of $db
     *
     * @return array{protocols: int, attachments: int, users: int, protocols_per_year: array<string, int>}
     */
    public static function rowCounts(\Illuminate\Database\ConnectionInterface $db): array
    {
        return ['protocols' => $db->table('protocols')->count(), 'attachments' => $db->table('attachments')->count(),
            'users' => $db->table('users')->count(), 'protocols_per_year' => self::protocolsPerYear($db)];
    }

    /**
     * R6v: protocols per year of $db (the live database for the manifest, the scratch one for the test restore)
     *
     * @return array<string, int> year => protocols (string keys: the same in the manifest's JSON and here)
     */
    public static function protocolsPerYear(\Illuminate\Database\ConnectionInterface $db): array
    {
        $counts = [];
        foreach ($db->table('protocols')->selectRaw('etos, count(*) as n')->groupBy('etos')->orderBy('etos')->get() as $row) {
            $counts[(string) (int) $row->etos] = (int) $row->n;
        }

        return $counts;
    }

    /**
     * AR01c (years_rule 2): every path an attachment row refers to (its file, the trash's place of it, where it came
     * from) => the year of its protocol, live or deleted (trashed_protocols), attachments in the trash too. A path that
     * rows of more than one year refer to, or a row of no known year, gives null: such a file is never let go of.
     *
     * @return array<string, ?int>
     */
    public static function yearsOfFiles(): array
    {
        $trashed = [];
        foreach (DB::table('trashed_protocols')->get(['protocol_id', 'etos']) as $t) {
            $id = (int) $t->protocol_id;
            $trashed[$id] = array_key_exists($id, $trashed) && $trashed[$id] !== (int) $t->etos ? null : (int) $t->etos;
        }
        $years = [];
        $rows = DB::table('attachments')->leftJoin('protocols', 'protocols.id', '=', 'attachments.protocol_id')
            ->select(['attachments.id', 'attachments.protocol_id', 'attachments.savedPath', 'attachments.trashed_from', 'attachments.deleted_at', 'protocols.etos'])
            ->orderBy('attachments.id')->cursor();
        foreach ($rows as $a) {
            $year = $a->etos !== null ? (int) $a->etos : ($trashed[(int) $a->protocol_id] ?? null);
            foreach (\App\Services\Archive\YearRemover::pathsOfRow($a) as $path) {
                $years[$path] = array_key_exists($path, $years) && $years[$path] !== $year ? null : $year;
            }
        }

        return $years;
    }

    /**
     * AR01c: a path's year only when both lists give it the same one
     *
     * @return array<string, ?int>
     */
    private static function agreeing(array $before, array $after): array
    {
        $years = [];
        foreach ($before + $after as $path => $_) {
            $years[$path] = array_key_exists($path, $before) && array_key_exists($path, $after) && $before[$path] === $after[$path] ? $before[$path] : null;
        }

        return $years;
    }

    /** full-<Y-m-d_His>, -2 … when taken */
    private function name(string $dir): string
    {
        $base = 'full-'.CarbonImmutable::now()->format('Y-m-d_His');
        $name = $base;
        for ($i = 2; is_dir($dir.'/'.$name) || FullBackup::where('name', $name)->exists(); $i++) {
            $name = $base.'-'.$i;
        }

        return $name;
    }

    /** R6t: the page asked to cancel this backup or check: stop here (the caller removes what is half-written) */
    private function stopIfCancelled(FullBackup $backup): void
    {
        if (FullBackup::whereKey($backup->id)->whereNotNull('cancel_requested_at')->exists()) {
            throw new Cancelled();
        }
    }

    /**
     * Holding the lock, nothing else runs: a backup or a check still «running» was cut off (the server switched off),
     * or (R6t) was cancelled while nobody worked on it.
     */
    private function closeStale(): void
    {
        $now = CarbonImmutable::now();
        foreach (FullBackup::where('status', FullBackup::RUNNING)->get() as $b) {
            if ($b->directory) {
                foreach (glob(rtrim($b->directory, '/').'/'.self::DIR.'/.*.partial', GLOB_ONLYDIR) ?: [] as $partial) {
                    self::removeInside($partial, $b->directory);   // Z33 (C26): GLOB_ONLYDIR matches a link to a folder too
                }
            }
            $b->update($b->cancel_requested_at !== null
                ? ['status' => FullBackup::CANCELLED, 'finished_at' => $now, 'progress' => null]
                : ['status' => FullBackup::FAILED, 'finished_at' => $now, 'progress' => null,
                    'error' => 'Διακόπηκε πριν ολοκληρωθεί (π.χ. κλείσιμο του διακομιστή).']);
        }
        // a check cut off runs again; one cancelled goes back to «not checked»
        FullBackup::where('verify_status', FullBackup::RUNNING)->whereNotNull('cancel_requested_at')
            ->update(['verify_status' => null, 'progress' => null, 'cancel_requested_at' => null, 'cancelled_by' => null]);
        FullBackup::where('verify_status', FullBackup::RUNNING)->update(['verify_status' => FullBackup::QUEUED, 'progress' => null]);
    }

    /**
     * The banner for administrators (null: none): the last full backup failed, or a check found damage, and nobody
     * clicked «Το είδα».
     *
     * @return array{type: string, message: string, id: int, kind: string}|null
     */
    public static function alert(): ?array
    {
        $last = FullBackup::whereIn('status', [FullBackup::OK, FullBackup::FAILED])->orderByDesc('id')->first();
        if ($last && $last->status === FullBackup::FAILED && $last->alert_seen_at === null) {
            return ['type' => 'danger', 'id' => $last->id, 'kind' => 'full',
                'message' => 'Το πλήρες αντίγραφο ασφαλείας της '.$last->requested_at->format('d/m/Y H:i').' απέτυχε: '.strtok((string) $last->error, "\n")
                    // Z47: the scheduled ones cut off twice in a row: the server is switched off before they finish?
                    .(in_array($last->kind, ScheduledFullBackups::SCHEDULED, true) ? \App\Support\ScheduledJobs::cutOffAdvice(
                        FullBackup::whereIn('kind', ScheduledFullBackups::SCHEDULED)->whereIn('status', [FullBackup::OK, FullBackup::FAILED])) : '')];
        }
        $damaged = FullBackup::where('verify_status', FullBackup::FAILED)->whereNull('alert_seen_at')->orderByDesc('id')->first();
        if ($damaged) {
            return ['type' => 'danger', 'id' => $damaged->id, 'kind' => 'full',
                'message' => 'Ο έλεγχος του πλήρους αντιγράφου της '.$damaged->requested_at->format('d/m/Y H:i').' βρήκε προβλήματα: '.strtok((string) $damaged->verify_error, "\n")];
        }

        return null;
    }
}
