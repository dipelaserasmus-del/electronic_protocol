<?php

namespace App\Services\Archive;

use App\Models\Attachment;
use App\Models\Config;
use App\Models\DetachedYear;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Models\TrashedProtocol;
use App\Services\Audit\AuditLog;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\BackupNotifier;
use App\Services\Backups\FullBackups;
use App\Support\Ariadne;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * AR01c (owner, 2026-12-07): ΘΗΣΕΑΣ knows the years detached to the archive ΑΡΙΑΔΝΗ (docs/ARCHIVE.md).
 *
 * - frozen(): years whose protocols are not registered, moved or changed (from the lock request on; AR01b);
 * - hidden(): years gone from every list, search and page (locked, and on to removed): App\Models\Scopes\HideDetachedYears
 *   on Protocol, explicit filters elsewhere (excludeAttachments(), excludeAudit());
 * - removed(): years whose rows and files left ΘΗΣΕΑΣ for good; the backups let go of their files (released()).
 *
 * The record is the table detached_years (kept across restores) and three copies of a signed ledger
 * (DetachedLedger), so a raw load, a restore by the system operator or a new server never brings a removed year back
 * (reapply(), guard()). Read raw (never through the model), memoised per process: forget() after every change.
 */
final class DetachedYears
{
    /** @var array<int, string>|null year => state, from the table */
    private static ?array $states = null;

    /** @var array<int, string>|null year => state, from the local ledger (any trust) */
    private static ?array $ledgerStates = null;

    public const MESSAGE = 'Το έτος %d είναι κλειδωμένο ή έχει αποσπαστεί στο αρχείο ΑΡΙΑΔΝΗ: δεν καταχωρίζονται, δεν μετακινούνται και δεν αλλάζουν πρωτόκολλα σε αυτό.';

    public const UNTRUSTED = 'Το έτος %d είναι αποσπασμένο σύμφωνα με το αρχείο των αποσπασμένων ετών, που όμως δεν επαληθεύεται (υπογραφή, πακέτο ή ηλικία του έτους): '
        .'κρύβεται και δεν αλλάζει, τίποτα δεν διαγράφεται. Ελέγξτε το και κάντε «Επαναφορά» αν δεν ισχύει.';

    public const DIGEST_DIFFERS = 'Τα δεδομένα του έτους διαφέρουν από το πακέτο (επαναφορά παλαιότερου αντιγράφου): Επαναφορά, νέο πακέτο, νέο κλείδωμα.';

    /** Clears the memo: after every change of a year's state, after a database load, between a long job's steps */
    public static function forget(): void
    {
        self::$states = null;
        self::$ledgerStates = null;
    }

    /** @return array<int, string> year => state, from the table (none when it does not exist yet: R6s, artisan boots without tables) */
    public static function states(): array
    {
        if (self::$states === null) {
            try {
                $rows = DB::table('detached_years')->pluck('state', 'year')->all();
            } catch (QueryException) {
                return [];
            }
            self::$states = [];
            foreach ($rows as $year => $state) {
                self::$states[(int) $year] = (string) $state;
            }
        }

        return self::$states;
    }

    /** @return array<int, string> year => state of the ledger on this server's disk, whether or not its signature holds */
    private static function ledgerStates(): array
    {
        if (self::$ledgerStates === null) {
            self::$ledgerStates = [];
            foreach ((DetachedLedger::read(DetachedLedger::localPath())['years'] ?? []) as $year => $entry) {
                self::$ledgerStates[(int) $year] = (string) ($entry['state'] ?? '');
            }
        }

        return self::$ledgerStates;
    }

    /** @param  list<string>  $states */
    private static function yearsIn(array $states, bool $withLedger): array
    {
        $years = array_keys(array_filter(self::states(), fn ($s) => in_array($s, $states, true)));
        if ($withLedger) {
            $years = array_merge($years, array_keys(array_filter(self::ledgerStates(), fn ($s) => in_array($s, $states, true))));
        }
        $years = array_values(array_unique(array_map('intval', $years)));
        sort($years);

        return $years;
    }

    /** @return list<int> years nothing of which may change (every state but open; the ledger's too) */
    public static function frozen(): array
    {
        return self::yearsIn(array_values(array_diff(DetachedYear::STATES, [DetachedYear::OPEN])), true);
    }

    /** @return list<int> years hidden from the application (locked and on; the ledger's too, so a raw load hides at once) */
    public static function hidden(): array
    {
        return self::yearsIn(DetachedYear::HIDDEN, true);
    }

    /** @return list<int> years removed for good: the table only (it alone decides what the backups let go of) */
    public static function removed(): array
    {
        return self::yearsIn([DetachedYear::REMOVED], false);
    }

    /** @return list<int> years whose rows may be deleted (the removal started or is done): the table only */
    public static function purgeable(): array
    {
        return self::yearsIn(DetachedYear::PURGEABLE, false);
    }

    public static function isFrozen(int $year): bool
    {
        return in_array($year, self::frozen(), true);
    }

    public static function isHidden(int $year): bool
    {
        return in_array($year, self::hidden(), true);
    }

    public static function state(int $year): string
    {
        return self::states()[$year] ?? self::ledgerStates()[$year] ?? DetachedYear::OPEN;
    }

    /** A detach step is under way (a restore waits for it): the first such year, or null */
    public static function activeYear(): ?int
    {
        return self::yearsIn(DetachedYear::ACTIVE, false)[0] ?? null;
    }

    /** The removal of a year has passed its point of no return and is not done: no backup or package meanwhile */
    public static function removalUnderway(): bool
    {
        try {
            return DB::table('detached_years')->where('state', DetachedYear::REMOVING)->whereNotNull('removal_started_at')->exists();
        } catch (QueryException) {
            return false;
        }
    }

    public static function message(int $year): string
    {
        return sprintf(self::MESSAGE, $year);
    }

    /** @throws ValidationException when the year is frozen */
    public static function assertWritable(int $etos, string $field = 'etos'): void
    {
        if (self::isFrozen($etos)) {
            throw ValidationException::withMessages([$field => self::message($etos)]);
        }
    }

    /** @throws YearDetached when the protocol's year (or the year it is being moved from) is frozen */
    public static function assertProtocolWritable(Protocol $protocol): void
    {
        foreach ([$protocol->getAttribute('etos'), $protocol->getOriginal('etos')] as $year) {
            if ($year !== null && $year !== '' && self::isFrozen((int) $year)) {
                throw new YearDetached((int) $year);
            }
        }
    }

    /** @throws YearDetached when the attachment's protocol is of a frozen year (looked up raw: live or in the trash) */
    public static function assertAttachmentWritable(Attachment $attachment): void
    {
        if (self::frozen() === []) {
            return;
        }
        foreach (array_unique([$attachment->getAttribute('protocol_id'), $attachment->getOriginal('protocol_id')]) as $id) {
            $year = self::yearOfProtocol($id === null ? null : (int) $id);
            if ($year !== null && self::isFrozen($year)) {
                throw new YearDetached($year);
            }
        }
    }

    /** A protocol id (live or in the trash) of a frozen year; no query when nothing is frozen */
    public static function protocolFrozen(?int $protocolId): bool
    {
        if (self::frozen() === []) {
            return false;
        }
        $year = self::yearOfProtocol($protocolId);

        return $year !== null && self::isFrozen($year);
    }

    public static function attachmentHidden(Attachment $attachment): bool
    {
        if (self::hidden() === []) {
            return false;
        }
        $year = self::yearOfProtocol($attachment->protocol_id === null ? null : (int) $attachment->protocol_id);

        return $year !== null && self::isHidden($year);
    }

    /** The year of a protocol id, read raw: the live protocol's, or else its trashed record's */
    public static function yearOfProtocol(?int $id, ?ConnectionInterface $db = null): ?int
    {
        if (! $id) {
            return null;
        }
        $db ??= DB::connection();
        $year = $db->table('protocols')->where('id', $id)->value('etos')
            ?? $db->table('trashed_protocols')->where('protocol_id', $id)->orderByDesc('id')->value('etos');

        return $year === null ? null : (int) $year;
    }

    /**
     * Leaves out the rows whose protocol is of a hidden (or, with $frozen, frozen) year, live or in the trash. A row with
     * no protocol stays: NOT EXISTS with an IS NULL branch (never «protocol_id NOT IN (subquery)», which drops every row
     * whose protocol_id is null). Nothing is added when there is no such year.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     * @param  T  $query
     * @return T
     */
    public static function excludeAttachments($query, string $column = 'attachments.protocol_id', bool $frozen = false)
    {
        $years = $frozen ? self::frozen() : self::hidden();
        if ($years === []) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereNull($column)->orWhere(fn ($q) => $q
            ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('protocols as dy_p')->whereColumn('dy_p.id', $column)->whereIn('dy_p.etos', $years))
            ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('trashed_protocols as dy_t')->whereColumn('dy_t.protocol_id', $column)->whereIn('dy_t.etos', $years))));
    }

    /** The same on the audit log: sign-ins and other entries without a protocol (the detach entries too) stay */
    public static function excludeAudit($query, bool $frozen = false)
    {
        return self::excludeAttachments($query, 'audit_log.protocol_id', $frozen);
    }

    /** The newest year that may be detached: the year in use and the three before it never are */
    public static function newestDetachable(): int
    {
        $newest = (int) DB::table('protocols')->max('etos');

        return max(CarbonImmutable::now()->year, (int) Config::getConfigValueOf('yearInUse'), $newest) - 4;
    }

    /**
     * Everything of a year the package holds, as one SHA-256: every column of its protocols, their assignments, every
     * attachment row (also in the trash) of those protocols and of the year's deleted protocols, the year's deleted
     * protocols, the dates the migration set aside (legacy_invalid_dates), and the history of all those protocol ids.
     * Read raw, in id order, streamed. Equal digests: nothing of the year changed.
     */
    public static function digest(int $year, ?ConnectionInterface $db = null): string
    {
        $db ??= DB::connection();
        $hash = hash_init('sha256');
        $feed = function (string $label, $query) use ($hash) {
            hash_update($hash, "\n#".$label."\n");
            foreach ($query->cursor() as $row) {
                hash_update($hash, json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            }
        };
        $p = fn () => $db->table('protocols')->select('id')->where('etos', $year);
        $t = fn () => $db->table('trashed_protocols')->select('protocol_id')->where('etos', $year);
        $feed('protocols', $db->table('protocols')->where('etos', $year)->orderBy('id'));
        $feed('assignments', $db->table('protocol_assignments')->whereIn('protocol_id', $p())->orderBy('id'));
        $feed('attachments', $db->table('attachments')->where(fn ($q) => $q->whereIn('protocol_id', $p())->orWhereIn('protocol_id', $t()))->orderBy('id'));
        $feed('trashed', $db->table('trashed_protocols')->where('etos', $year)->orderBy('id'));
        if ($db->getSchemaBuilder()->hasTable('legacy_invalid_dates')) {
            $feed('invalid_dates', $db->table('legacy_invalid_dates')->where('table_name', 'protocols')->whereIn('row_id', $p())->orderBy('id'));
        }
        $feed('history', $db->table('audit_log')->select(['id', 'action', 'created_at'])
            ->where(fn ($q) => $q->whereIn('protocol_id', $p())->orWhereIn('protocol_id', $t()))->orderBy('id'));

        return hash_final($hash);
    }

    /**
     * Whether a backup no longer holds this file: its manifest says which year the file belonged to (years_rule 2,
     * from AR01c on), and that year is removed. Older manifests release nothing (their files stay: safe, costs space).
     *
     * @param  list<int>  $removed  the table's removed years (never a ledger's)
     */
    public static function released(array $entry, array $manifest, array $removed): bool
    {
        return (int) ($manifest['years_rule'] ?? 1) >= 2 && is_int($entry['year'] ?? null) && in_array($entry['year'], $removed, true);
    }

    /**
     * A backup's manifest as it stands now: the files of removed years left out ($extraSkip too), never a path in
     * $keepPaths, and «released» => [year => files left out]. Every reader of a manifest's files uses it.
     *
     * @param  list<int>|null  $removed  null: the table's removed years
     * @param  list<string>  $keepPaths  paths still needed (a restore: the rows of the restored database refer to them)
     * @param  list<string>  $extraSkip  paths not to restore (the files of the rows a restore re-removed)
     */
    public static function filterManifest(array $manifest, ?array $removed = null, array $keepPaths = [], array $extraSkip = []): array
    {
        $removed ??= self::removed();
        $keep = array_flip($keepPaths);
        $skip = array_flip($extraSkip);
        $files = [];
        $released = [];
        foreach ($manifest['files'] ?? [] as $f) {
            if (! isset($keep[$f['path']])) {
                if (self::released($f, $manifest, $removed)) {
                    $released[$f['year']] = ($released[$f['year']] ?? 0) + 1;

                    continue;
                }
                if (isset($skip[$f['path']])) {
                    continue;
                }
            }
            $files[] = $f;
        }
        $manifest['files'] = $files;
        if ($released !== []) {
            ksort($released);
            $manifest['released'] = $released;
        }

        return $manifest;
    }

    /** «Χωρίς τα N αρχεία του αποσπασμένου έτους 2019 (στο αρχείο ΑΡΙΑΔΝΗ)», or null */
    public static function releasedNote(array $filtered): ?string
    {
        $released = $filtered['released'] ?? [];
        if ($released === []) {
            return null;
        }
        $parts = array_map(fn ($y, $n) => $n.' '.($n === 1 ? 'αρχείο' : 'αρχεία').' του '.$y, array_keys($released), $released);

        return 'Χωρίς '.implode(', ', $parts).' (αποσπασμένα έτη, στο αρχείο ΑΡΙΑΔΝΗ).';
    }

    /**
     * After a database was loaded (a restore, a recovery, the system operator's load): the record merged from the
     * ledgers, the rows of every removed year deleted again (their files are in the package), and what the restore of
     * the files must leave out.
     *
     * @return array{skip: list<string>, keep: list<string>, years: list<int>}
     */
    public static function reapply(?ConnectionInterface $db = null, ?string $backupRoot = null, ?string $backupName = null): array
    {
        $db ??= DB::connection();
        self::mergeLedgers($backupRoot);
        self::forget();
        $remover = new YearRemover;
        $skip = [];
        $years = [];
        $counts = [];
        $newest = self::newestDetachable();
        foreach (self::purgeable() as $year) {
            if ($year > $newest) {
                continue;   // the age rule, now: never a recent year, whatever a record says
            }
            $plan = $remover->plan($year, $db);
            if ($plan['protocols'] === [] && $plan['trashed'] === []) {
                continue;
            }
            $counts[$year] = $remover->purgeRows($year, $db);
            $skip = array_merge($skip, $plan['files']);
            $years[] = $year;
        }
        // a locked year whose rows are not the package's any more (a backup older than the package): never removed
        foreach (self::states() as $year => $state) {
            if (in_array($state, [DetachedYear::LOCKED, DetachedYear::REMOVE_REQUESTED], true)) {
                $digest = DB::table('detached_years')->where('year', $year)->value('digest');
                if ($digest !== null && self::digest($year, $db) !== $digest) {
                    DB::table('detached_years')->where('year', $year)->update(['error' => self::DIGEST_DIFFERS, 'updated_at' => CarbonImmutable::now()]);
                }
            }
        }
        $keep = self::referencedPaths($db);
        $skip = array_values(array_diff(array_unique($skip), $keep));
        DetachedLedger::sync();
        if ($years !== []) {
            AuditLog::asSystem(fn () => AuditLog::record('year_reapplied', 'year', null, null, null,
                array_filter(['years' => $years, 'backup' => $backupName, 'counts' => $counts, 'files_skipped' => count($skip)])));
            foreach ($years as $year) {
                self::notify($year, 'reapplied', ['Αντίγραφο: '.($backupName ?? '—'), 'Πρωτόκολλα που αφαιρέθηκαν ξανά: '.($counts[$year]['protocols'] ?? 0)]);
            }
        }

        return ['skip' => $skip, 'keep' => $keep, 'years' => $years];
    }

    /** @return list<string> every path a row of $db still points to (savedPath, trashed_from, the trash's own) */
    public static function referencedPaths(ConnectionInterface $db): array
    {
        $paths = [];
        foreach ($db->table('attachments')->select(['savedPath', 'trashed_from', 'deleted_at'])->cursor() as $a) {
            foreach (YearRemover::pathsOfRow($a) as $p) {
                $paths[$p] = true;
            }
        }

        return array_keys($paths);
    }

    /**
     * The ledgers (this server's disk, the backups' folders, the archive, and $extraRoot) merged into the table:
     * «removed» always wins, else the newest change. A year the table does not know is added; a removed year only
     * when its entry is signed with this installation's key, its package is in the archive with the same manifest and
     * it is old enough (else it is only hidden and frozen, with an alert).
     */
    public static function mergeLedgers(?string $extraRoot = null): void
    {
        try {
            $rows = DB::table('detached_years')->get()->keyBy(fn ($r) => (int) $r->year);
        } catch (QueryException) {
            return;
        }
        $now = CarbonImmutable::now();
        foreach (DetachedLedger::merged($extraRoot) as $year => $entry) {
            $row = $rows->get($year);
            $state = (string) ($entry['state'] ?? '');
            $signed = (bool) ($entry['trusted'] ?? false);
            // review of AR01c: nothing moves a year out of a removal that started or is done (one way)
            if (! in_array($state, DetachedYear::STATES, true) || ($row === null && $state === DetachedYear::OPEN)
                || ($row !== null && (in_array($row->state, DetachedYear::PURGEABLE, true) || $row->removal_started_at !== null))) {
                continue;
            }
            $values = ['package_manifest_sha256' => $entry['package_manifest_sha256'] ?? $row?->package_manifest_sha256,
                'digest' => $entry['digest'] ?? $row?->digest, 'updated_at' => $now];
            $untrusted = false;
            if (! $signed) {
                // review of AR01c: a copy that does not verify may only make a year more restricted (open → hidden
                // and frozen), never open one, whatever date it carries
                if ($state === DetachedYear::OPEN || ($row !== null && $row->state !== DetachedYear::OPEN)) {
                    continue;
                }
                $values = ['state' => DetachedYear::LOCKED, 'error' => sprintf(self::UNTRUSTED, $year), 'updated_at' => $now];
                $untrusted = true;
            } else {
                $changed = self::when($entry['changed_at'] ?? null);
                // a removal the copy proves (removed, or removing with its start) always merges: one way, whatever the
                // row's date (review of AR01b: once refused for a missing package, it must merge when the archive is back)
                $newer = $row === null || self::provesRemoval($entry) || $changed->greaterThan(self::when($row->updated_at ?? null));
                if (! $newer || ($row !== null && $row->state === $state)) {
                    continue;
                }
                $trusted = self::packageMatches($year, $entry['package_manifest_sha256'] ?? null) && $year <= self::newestDetachable();
                if (in_array($state, [DetachedYear::LOCK_REQUESTED, DetachedYear::LOCKING], true)) {
                    // a lock cut off by the load: asked for again, never resumed from a copy of the record
                    $values += ['state' => DetachedYear::OPEN, 'error' => 'Το κλείδωμα διακόπηκε από επαναφορά ή μεταφορά: ζητήστε το ξανά.'];
                } elseif ($state === DetachedYear::REMOVE_CHECKING
                    || ($state === DetachedYear::REMOVING && ! is_string($entry['removal_started_at'] ?? null))) {
                    // AR01b review: a removal whose check was cut off by the load, or one whose start the copy does not
                    // prove: kept locked and hidden, never past the point of no return, nothing deleted
                    if ($row !== null && $row->state === DetachedYear::LOCKED) {
                        continue;
                    }
                    $values += ['state' => DetachedYear::LOCKED, 'removal_started_at' => null,
                        'error' => 'Η αφαίρεση διακόπηκε από επαναφορά ή μεταφορά πριν ξεκινήσει η διαγραφή (τίποτα δεν διαγράφηκε): «Επαναφορά» και νέο κλείδωμα.'];
                } elseif (in_array($state, DetachedYear::PURGEABLE, true) && $trusted) {
                    $values += ['state' => $state, 'error' => null, 'removal_started_at' => $row?->removal_started_at
                        ?? (is_string($entry['removal_started_at'] ?? null) ? self::when($entry['removal_started_at']) : $changed)]
                        + ($state === DetachedYear::REMOVED ? ['removed_at' => $row?->removed_at ?? $changed] : []);
                } elseif (in_array($state, DetachedYear::PURGEABLE, true)) {
                    if ($row !== null && $row->state !== DetachedYear::OPEN) {
                        continue;   // already hidden and frozen: kept as it is
                    }
                    $values += ['state' => DetachedYear::LOCKED, 'error' => sprintf(self::UNTRUSTED, $year)];
                    $untrusted = true;
                } else {
                    $values += ['state' => $state];
                }
            }
            if ($row === null) {
                DB::table('detached_years')->insert($values + ['year' => $year, 'created_at' => $now]);
            } else {
                DB::table('detached_years')->where('id', $row->id)->update($values);
            }
            if ($untrusted && $row?->error !== sprintf(self::UNTRUSTED, $year)) {
                Log::warning('Detached years: a ledger entry is not trusted', ['year' => $year]);
                self::notify($year, 'untrusted', [sprintf(self::UNTRUSTED, $year)]);
            }
        }
        self::forget();
    }

    /**
     * The removed years for a recovery, before its load (the database may be half-replaced): the table's, if it can be
     * read, and every removed year of a signed ledger whose package matches and which is old enough.
     *
     * @return list<int>
     */
    public static function removedForRecovery(?string $backupRoot): array
    {
        self::forget();
        // review of AR01b: a removal past its point of no return counts too (its rows and files are being deleted)
        $years = self::purgeable();
        try {
            $newest = self::newestDetachable();
        } catch (QueryException) {
            $newest = CarbonImmutable::now()->year - 4;
        }
        foreach (DetachedLedger::merged($backupRoot) as $year => $entry) {
            // review of AR01b: a signed proof of a removal counts whether or not its package is there now: without the
            // package recoveryProblem() refuses the recovery (before, it was left out and the recovery went on half-way)
            if (self::provesRemoval($entry) && ($entry['trusted'] ?? false) && $year <= $newest) {
                $years[] = $year;
            }
        }
        $years = array_values(array_unique($years));
        sort($years);

        return $years;
    }

    /**
     * Review of AR01c: before a recovery loads anything, the package of every removed year must be in the archive as
     * recorded: after the load only that proves the year removed (a signed ledger plus its package), and without it the
     * year would only be hidden while the store no longer has its files: the restore of the files would fail with the
     * database already replaced. Null when all are there, else why (nothing has changed yet).
     *
     * @param  list<int>  $years
     */
    public static function recoveryProblem(array $years, ?string $backupRoot): ?string
    {
        $ledger = DetachedLedger::merged($backupRoot);
        $missing = [];
        foreach ($years as $year) {
            try {
                $sha = DB::table('detached_years')->where('year', $year)->value('package_manifest_sha256');
            } catch (QueryException) {
                $sha = null;
            }
            $sha ??= $ledger[$year]['package_manifest_sha256'] ?? null;
            if (! self::packageMatches($year, $sha)) {
                $missing[] = $year;
            }
        }

        return $missing === [] ? null : 'Ο φάκελος του αρχείου ('.YearPackages::root().') δεν έχει το πακέτο του αποσπασμένου έτους '
            .implode(', ', $missing).' όπως καταγράφηκε: συνδέστε πρώτα τον φάκελο του αρχείου (ARCHIVE_DIR) και ξαναδοκιμάστε. Τίποτα δεν άλλαξε.';
    }

    /** A ledger entry that proves a removal: removed, or removing with its removal_started_at (AR01b) */
    public static function provesRemoval(array $entry): bool
    {
        return ($entry['state'] ?? null) === DetachedYear::REMOVED
            || (($entry['state'] ?? null) === DetachedYear::REMOVING && is_string($entry['removal_started_at'] ?? null));
    }

    /** A ledger's or a row's time; anything unreadable is the oldest possible (never wins) */
    private static function when(mixed $value): CarbonImmutable
    {
        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : CarbonImmutable::createFromTimestamp(0);
        } catch (\Throwable) {
            return CarbonImmutable::createFromTimestamp(0);
        }
    }

    /** The year's package is in the archive with the manifest the record names */
    public static function packageMatches(int $year, ?string $manifestSha): bool
    {
        if (! is_string($manifestSha) || ! preg_match('/^[0-9a-f]{64}$/', $manifestSha)) {
            return false;
        }
        $file = YearPackages::root().'/'.$year.'/manifest.json';

        return is_file($file) && hash_file('sha256', $file) === $manifestSha;
    }

    /**
     * Every minute (`archive:detach`) and after a load by the system operator (`archive:detach --heal`): the ledgers
     * merged and rewritten; the rows of a removed year that came back (a raw load) deleted again, its files only when
     * they are the package's; the backups let go of removed years' files (at most hourly while it fails).
     *
     * @return array{purged: list<int>, released: list<int>}
     */
    public static function guard(): array
    {
        $done = ['purged' => [], 'released' => []];
        self::mergeLedgers();
        DetachedLedger::sync();
        $removed = self::removed();
        if ($removed === []) {
            return $done;
        }
        $back = array_values(array_filter($removed, fn (int $y) => DB::table('protocols')->where('etos', $y)->exists()
            || DB::table('trashed_protocols')->where('etos', $y)->exists()));
        $pending = DB::table('detached_years')->where('state', DetachedYear::REMOVED)->whereNull('released_at')->pluck('year')->map(fn ($y) => (int) $y)->all();
        if ($back === [] && ($pending === [] || ! Cache::add('detached-years-release', 1, 3600))) {
            return $done;
        }
        app(FullBackups::class)->exclusively(function () use ($back, $pending, &$done) {
            $remover = new YearRemover;
            foreach ($back as $year) {
                if ($year > self::newestDetachable()) {
                    continue;
                }
                $plan = $remover->plan($year);
                $files = $remover->deleteMatchingPackage($year, $plan['files']);
                $counts = $remover->purgeRows($year);
                $done['purged'][] = $year;
                AuditLog::asSystem(fn () => AuditLog::record('year_reapplied', 'year', $year, null, null,
                    ['years' => [$year], 'counts' => [$year => $counts], 'files_deleted' => $files['deleted'], 'files_kept' => $files['kept']]));
                self::notify($year, 'reapplied', ['Πρωτόκολλα που αφαιρέθηκαν ξανά: '.$counts['protocols'],
                    'Αρχεία που διαγράφηκαν: '.$files['deleted'].($files['kept'] > 0 ? '; αρχεία που έμειναν (διαφέρουν από το πακέτο): '.$files['kept'] : '')]);
            }
            if ($pending !== []) {
                $done['released'] = self::release($pending);
            }
        });

        return $done;
    }

    /**
     * The full backups let go of the removed years' files: every store cleaned (FullBackups::collect(), which keeps
     * every file of a backup it cannot read). Recorded on the years' rows.
     *
     * @param  list<int>  $years
     * @return list<int> the years recorded as released
     */
    public static function release(array $years): array
    {
        $roots = DB::table('full_backups')->where('status', 'ok')->whereNotNull('directory')->distinct()->pluck('directory')
            ->push(BackupDestination::fullRoot())->map(fn ($d) => rtrim((string) $d, '/'))->unique()->filter(fn ($d) => is_dir($d.'/'.FullBackups::DIR))->values();
        $bytes = 0;
        $error = null;
        foreach ($roots as $root) {
            $result = app(FullBackups::class)->collect($root);
            if ($result === null) {
                $error = 'Ο φάκελος '.$root.' δεν καθαρίστηκε (ένα αντίγραφο δεν διαβάζεται ή λείπει το κλειδί του)· ξαναδοκιμάζεται κάθε ώρα.';

                continue;
            }
            $bytes += (int) $result['bytes'];
        }
        $now = CarbonImmutable::now();
        DB::table('detached_years')->whereIn('year', $years)->update($error === null
            ? ['released_at' => $now, 'released_bytes' => $bytes, 'release_error' => null, 'updated_at' => $now]
            : ['release_error' => $error, 'updated_at' => $now]);

        return $error === null ? $years : [];
    }

    /**
     * For the backups page and its e-mails.
     *
     * @return array{removed: list<int>, locked: list<int>, archive: string, ariadne: ?string, release_errors: array<int, string>, removed_at: array<int, CarbonImmutable>}
     */
    public static function summary(): array
    {
        $removed = self::removed();
        try {
            $rows = DB::table('detached_years')->where('state', DetachedYear::REMOVED)->get(['year', 'removed_at', 'release_error']);
        } catch (QueryException) {
            $rows = collect();
        }

        return [
            'removed' => $removed,
            'locked' => array_values(array_diff(self::frozen(), $removed)),
            'archive' => YearPackages::root(),
            'ariadne' => Ariadne::url(),
            'release_errors' => $rows->filter(fn ($r) => $r->release_error)->mapWithKeys(fn ($r) => [(int) $r->year => (string) $r->release_error])->all(),
            'removed_at' => $rows->filter(fn ($r) => $r->removed_at)->mapWithKeys(fn ($r) => [(int) $r->year => CarbonImmutable::parse($r->removed_at)])->all(),
        ];
    }

    /** The lines the backups page and the full backup's e-mail say about detached years ([] when there are none) */
    public static function backupLines(): array
    {
        $s = self::summary();
        if ($s['removed'] === [] && $s['locked'] === []) {
            return [];
        }
        $lines = [];
        if ($s['removed'] !== []) {
            $lines[] = 'Αποσπασμένα έτη: '.implode(', ', $s['removed']).'. Δεν βρίσκονται πια στην εφαρμογή ούτε στα πλήρη αντίγραφα '
                .'(ούτε στα παλαιότερα)· βρίσκονται στο αρχείο ΑΡΙΑΔΝΗ (φάκελος: '.$s['archive'].($s['ariadne'] ? ' · '.$s['ariadne'] : '').'). '
                .'Το δεύτερο αντίγραφο του αρχείου είναι ευθύνη των διαχειριστών — η ΑΡΙΑΔΝΗ το ελέγχει (Κατάσταση'
                .($s['ariadne'] ? ': '.$s['ariadne'].'/status' : '').'). Τα ετήσια αρχεία (year-…zip) μένουν όπως είναι.';
        }
        if ($s['locked'] !== []) {
            $lines[] = 'Κλειδωμένα, ακόμη μέσα στα αντίγραφα: '.implode(', ', $s['locked']).'.';
        }
        foreach ($s['release_errors'] as $year => $error) {
            $lines[] = 'Η αποδέσμευση χώρου εκκρεμεί ('.$year.'): '.$error;
        }

        return $lines;
    }

    /** E-mail to every active administrator (and BACKUP_NOTIFY_EMAILS) about a detached year; never throws */
    public static function notify(int $year, string $event, array $lines = []): void
    {
        try {
            app(BackupNotifier::class)->sendDetached($year, $event, $lines);
        } catch (\Throwable $e) {
            Log::warning('Detached years: the e-mail could not be sent', ['year' => $year, 'event' => $event, 'error' => $e->getMessage()]);
        }
    }

    /** After a change of a year's state: the memo cleared and the ledgers written again */
    public static function changed(): void
    {
        self::forget();
        DetachedLedger::sync();
    }

    /** Tests only: a year put in a state directly (the application moves it with AR01b's steps, YearDetach) */
    public static function forceState(int $year, string $state, array $values = []): void
    {
        abort_unless(app()->runningUnitTests(), 500, 'forceState() is for tests only.');
        $now = CarbonImmutable::now();
        DB::table('detached_years')->updateOrInsert(['year' => $year], $values + ['state' => $state, 'updated_at' => $now, 'created_at' => $now]);
        self::changed();
    }

    /**
     * The model safety net (AppServiceProvider): no protocol, attachment, assignment or trashed protocol of a frozen
     * year is saved or deleted through its model, whoever asks. Checked against the table at that moment, only when
     * some year is frozen. YearRemover deletes with queries, which no model event sees.
     */
    public static function boot(): void
    {
        $protocol = fn (Protocol $p) => self::refuse([$p->getAttribute('etos'), $p->getOriginal('etos')]);
        Protocol::saving($protocol);
        Protocol::deleting($protocol);
        // review of AR01c: a true no-op (no lookup of the protocol's year) while no year is frozen
        $byProtocolId = fn ($m) => self::frozen() === [] ? null : self::refuse(array_map(fn ($id) => self::yearOfProtocol($id === null ? null : (int) $id),
            array_unique([$m->getAttribute('protocol_id'), $m->getOriginal('protocol_id')])));
        foreach ([Attachment::class, ProtocolAssignment::class] as $model) {
            $model::saving($byProtocolId);
            $model::deleting($byProtocolId);
        }
        $trashed = fn (TrashedProtocol $t) => self::refuse([$t->getAttribute('etos'), $t->getOriginal('etos')]);
        TrashedProtocol::saving($trashed);
        TrashedProtocol::deleting($trashed);
    }

    /** @param  list<mixed>  $years */
    private static function refuse(array $years): void
    {
        if (self::frozen() === []) {
            return;
        }
        $now = self::freshFrozen();
        foreach ($years as $year) {
            if ($year !== null && $year !== '' && in_array((int) $year, $now, true)) {
                throw new YearDetached((int) $year);
            }
        }
    }

    /** @return list<int> the frozen years as the table says now (and the ledger) */
    private static function freshFrozen(): array
    {
        self::$states = null;

        return self::frozen();
    }
}
