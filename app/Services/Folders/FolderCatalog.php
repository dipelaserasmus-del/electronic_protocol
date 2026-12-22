<?php

namespace App\Services\Folders;

use App\Models\FolderAssignment;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Models\User;
use App\Support\Assignments;
use App\Support\FolderCode;
use App\Support\FolderRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * R6b: the folders (Φ., table `keepvalues`): add, change, delete, import a list, and their automatic assignments
 * (App\Models\FolderAssignment, applied on save by R1d). Page: App\Livewire\FolderAdmin.
 *
 * - A folder's code is written in protocols as text, so a code **in use** is not renamed or deleted (protocols would
 *   keep a code that is in no list); add a new folder instead.
 * - "Διατήρηση" is years (`keep`) or a text such as "Μόνιμα" (`keep_alt`), as before.
 */
final class FolderCatalog
{
    /** The old page's rule: "Φ." then a letter or digit; letters, digits, space, dot, dash, underscore */
    /** Z41: not ending in a dot or a space: the code is its files' folder on the disk, and Windows drops them */
    public const CODE_PATTERN = '/^Φ\.\w(?:[\w ._-]*[\w-])?$/u';

    /** Codex review on #353: a new code leaves room for its files' names in FileNames::PORTABLE_PATH_CHARS */
    public const CODE_MAX_CHARS = 40;

    /** P19: the same rule for the terminal (folders:glossary) */
    public const CODE_MESSAGE_EN = 'A code starts with «Φ.» and a number or letter (e.g. Φ.1, Φ.11.2). Letters, numbers, space, dot, dash and underscore are allowed, but no dot or space at the end.';

    public const CODE_MESSAGE = 'Ο κωδικός ξεκινά με «Φ.» και έναν αριθμό ή γράμμα (π.χ. Φ.1, Φ.11.2). Επιτρέπονται γράμματα, αριθμοί, κενό, τελεία, παύλα και κάτω παύλα, όχι όμως τελεία ή κενό στο τέλος.';

    /**
     * @param  array{fakelos?: string, keep?: string|int|null, describe?: string|null, remarks?: string|null, d?: array, e?: array}  $data
     *         keep: a whole number of years, or a text (stored in keep_alt)
     * @throws ValidationException (keys: fakelos, keep, describe, remarks, d, e)
     */
    public function save(?Keepvalue $folder, array $data): Keepvalue
    {
        $creating = $folder === null || ! $folder->exists;
        $clean = $this->clean($data);
        // R6h (owner, 2026-11-25): the stored code in another spelling (Φ12 stored, the form tidies it to Φ.12; D08: the
        // same folder) is no new code: it stays as stored and is not checked as one (the old application's codes need
        // not match today's pattern, and another folder may be spelled the other way), so a folder in use can be edited
        $sameCode = ! $creating && FolderCode::key($clean['fakelos']) === FolderCode::key((string) $folder->fakelos);
        if ($sameCode) {
            $clean['fakelos'] = $folder->fakelos;
        }
        Validator::make($clean, [
            'fakelos' => $sameCode ? ['required'] : ['required', 'string', 'max:'.self::CODE_MAX_CHARS, 'regex:'.self::CODE_PATTERN,
                Rule::unique('keepvalues', 'fakelos')->ignore($creating ? null : $folder->id)],
            'keep' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'keep_alt' => ['nullable', 'string', 'max:255'],
            'describe' => ['nullable', 'string', 'max:'.Keepvalue::TEXT_MAX],
            'remarks' => ['nullable', 'string', 'max:'.Keepvalue::TEXT_MAX],
        ], [
            'fakelos.regex' => self::CODE_MESSAGE,
            'fakelos.unique' => 'Υπάρχει ήδη φάκελος με αυτόν τον κωδικό.',
        ], [
            'fakelos' => 'Κωδικός', 'keep' => 'Διατήρηση', 'keep_alt' => 'Διατήρηση', 'describe' => 'Περιγραφή', 'remarks' => 'Παρατηρήσεις',
        ])->validate();

        if (! $creating && $clean['fakelos'] !== $folder->fakelos && ($n = $this->protocolCount($folder->fakelos)) > 0) {
            throw ValidationException::withMessages(['fakelos' => "Ο κωδικός χρησιμοποιείται σε $n ".($n === 1 ? 'πρωτόκολλο' : 'πρωτόκολλα')
                .' και δεν αλλάζει. Για άλλον κωδικό προσθέστε νέο φάκελο.']);
        }

        $kept = $creating ? [] : FolderAssignment::where('keepvalue_id', $folder->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $d = $this->userIds($data['d'] ?? [], 'd', $kept);
        $e = $this->userIds($data['e'] ?? [], 'e', $kept);

        return DB::transaction(function () use ($folder, $creating, $clean, $d, $e) {
            $folder = $creating ? new Keepvalue() : $folder;
            $folder->fill($clean)->save();
            $this->setAssignments($folder, $d, $e);

            return $folder;
        });
    }

    /**
     * R6i (owner, 2026-11-25): the folder's automatic assignments applied to the protocols already in it, which the
     * administrator chooses each time: 'open' (not completed: no «Διεκπεραιώθηκε» date), 'all', 'year' (the year in
     * use). Merged as on save (FolderRules::merge: assignments already there stay; διεκπεραίωση takes the place of
     * ενημέρωση for the same user); inactive users are skipped. No e-mails (owner: «No e-mail»).
     */
    public const EXISTING_SCOPES = ['open' => 'Όσα δεν έχουν διεκπεραιωθεί', 'all' => 'Όλα', 'year' => 'Του ενεργού έτους'];

    /** @return array<string, int> per scope: how many of the folder's protocols would gain an assignment */
    public function existingCounts(Keepvalue $folder): array
    {
        $rules = FolderRules::for($folder->fakelos);
        $counts = array_fill_keys(array_keys(self::EXISTING_SCOPES), 0);
        if ($rules === []) {
            return $counts;
        }
        $year = $this->yearInUse();
        $this->folderProtocols($folder)->chunkById(500, function ($protocols) use ($rules, $year, &$counts) {
            foreach ($protocols as $p) {
                [, $added] = FolderRules::merge($this->assignmentsOf($p), $rules);
                if ($added === []) {
                    continue;
                }
                $counts['all']++;
                $counts['open'] += $p->getRawOriginal('diekp_date') === null ? 1 : 0;
                $counts['year'] += (int) $p->etos === $year ? 1 : 0;
            }
        });
        return $counts;
    }

    /** @return int the protocols that gained an assignment */
    public function applyRulesToExisting(Keepvalue $folder, string $scope): int
    {
        if (! isset(self::EXISTING_SCOPES[$scope]) || ($rules = FolderRules::for($folder->fakelos)) === []) {
            return 0;
        }
        $query = $this->folderProtocols($folder);
        if (($frozen = \App\Services\Archive\DetachedYears::frozen()) !== []) {
            $query->whereNotIn('etos', $frozen);   // AR01c: a year being locked keeps its assignments as its package has them
        }
        if ($scope === 'open') {
            $query->whereNull('diekp_date');   // as the list's «προς Διεκπεραίωση»
        } elseif ($scope === 'year') {
            $query->where('etos', $this->yearInUse());
        }
        $changed = 0;
        $query->chunkById(200, function ($protocols) use ($rules, &$changed) {
            foreach ($protocols as $p) {
                // review of R6i: the protocol locked and its assignments read again just before merging, so a change
                // made meanwhile by someone else (ProtocolWriter::assign locks the same row) is kept, never undone
                $added = DB::transaction(function () use ($p, $rules) {
                    DB::table('protocols')->where('id', $p->id)->lockForUpdate()->value('id');
                    $now = \App\Models\ProtocolAssignment::where('protocol_id', $p->id)->get()
                        ->map(fn ($a) => ['user_id' => (int) $a->user_id, 'type' => $a->type])->values()->all();
                    [$merged, $added] = FolderRules::merge($now, $rules);
                    if ($added !== []) {
                        \App\Support\Assignments::replace($p, $merged);   // the table only: no e-mail
                    }
                    return $added;
                });
                $changed += $added !== [] ? 1 : 0;
            }
        });
        return $changed;
    }

    /**
     * R6zb (owner, 2026-12-22): the way back of the above. The users assigned in the folder's protocols but not in its
     * saved settings (just taken out of them, or earlier, or assigned by hand: the assignment does not say which), and what
     * taking the chosen ones ($keys, "d14") out would do. Completed protocols («Διεκπεραιώθηκε») count only with $completed.
     * A user moved from διεκπεραίωση to ενημέρωση keeps the ενημέρωση; one moved the other way is not listed, because
     * applyRulesToExisting turns their ενημέρωση into διεκπεραίωση.
     *
     * @param  list<string>  $keys
     * @return array{year: int, users: list<array{key: string, user_id: int, type: string, count: int, moves: bool}>,
     *               protocols: int, completed: int, nobody: int}  protocols that change; the completed ones among the
     *               chosen years, counted whether they are included or not; protocols left with nobody
     */
    public function removalPlan(Keepvalue $folder, array $keys, bool $yearOnly, bool $completed): array
    {
        [$listed, $informed] = $this->savedKeys($folder);
        $year = $this->yearInUse();
        $rows = $this->removableProtocols($folder)->reorder()->toBase()
            ->join('protocol_assignments as pa', 'pa.protocol_id', '=', 'protocols.id')
            ->get(['protocols.id', 'protocols.etos', 'protocols.diekp_date', 'pa.user_id', 'pa.type']);
        $users = $protocols = [];
        foreach ($rows as $r) {
            $key = $r->type.(int) $r->user_id;
            $done = $r->diekp_date !== null;
            $inYears = ! $yearOnly || (int) $r->etos === $year;
            if (! isset($listed[$key])) {
                $users[$key] ??= ['key' => $key, 'user_id' => (int) $r->user_id, 'type' => $r->type, 'count' => 0,
                    'moves' => $r->type === Assignments::HANDLE && isset($informed[(int) $r->user_id])];
                $users[$key]['count'] += $inYears && ($completed || ! $done) ? 1 : 0;
            }
            if ($inYears) {
                $protocols[$r->id]['done'] = $done;
                $protocols[$r->id]['now'][] = ['user_id' => (int) $r->user_id, 'type' => $r->type];
            }
        }
        $keys = array_values(array_intersect($keys, array_keys($users)));
        $plan = ['year' => $year, 'users' => array_values($users), 'protocols' => 0, 'completed' => 0, 'nobody' => 0];
        foreach ($protocols as $p) {
            $left = self::without($p['now'], $keys, $informed);
            if ($left === $p['now']) {
                continue;
            }
            $plan['completed'] += $p['done'] ? 1 : 0;
            if ($completed || ! $p['done']) {
                $plan['protocols']++;
                $plan['nobody'] += $left === [] ? 1 : 0;
            }
        }

        return $plan;
    }

    /** R6zb: whether some user is assigned in the folder's protocols without being in its settings */
    public function hasRemovable(Keepvalue $folder): bool
    {
        return $this->removalPlan($folder, [], false, true)['users'] !== [];
    }

    /**
     * R6zb: takes the chosen users out of the folder's existing protocols; no e-mails, each change in the audit log.
     *
     * @param  list<string>  $keys  "d14" / "e10"; one that is in the folder's saved settings is ignored
     * @return int the protocols that changed
     */
    public function removeFromExisting(Keepvalue $folder, array $keys, bool $yearOnly, bool $completed): int
    {
        [$listed, $informed] = $this->savedKeys($folder);
        $keys = array_values(array_filter($keys, fn ($k) => is_string($k) && preg_match('/^[de]\d+$/', $k) && ! isset($listed[$k])));
        if ($keys === []) {
            return 0;
        }
        $codes = array_map('mb_strtolower', $this->spellings($folder->fakelos));
        $year = $yearOnly ? $this->yearInUse() : null;
        $frozen = \App\Services\Archive\DetachedYears::frozen();
        $query = $this->removableProtocols($folder)
            ->when($year !== null, fn ($q) => $q->where('etos', $year))
            ->when(! $completed, fn ($q) => $q->whereNull('diekp_date'))
            ->whereHas('assignments', fn ($q) => $q->whereIn(DB::raw('CONCAT(type, user_id)'), $keys));
        $changed = 0;
        $query->chunkById(200, function ($protocols) use ($keys, $informed, $completed, $codes, $year, $frozen, &$changed) {
            foreach ($protocols as $p) {
                // the protocol locked and read again, as in applyRulesToExisting: one completed or moved to another folder
                // or year meanwhile is left alone, and an assignment someone else just added stays
                $changed += DB::transaction(function () use ($p, $keys, $informed, $completed, $codes, $year, $frozen) {
                    $row = DB::table('protocols')->where('id', $p->id)->lockForUpdate()->first(['fakelos', 'etos', 'diekp_date']);
                    if (! $row || (! $completed && $row->diekp_date !== null) || ! in_array(mb_strtolower((string) $row->fakelos), $codes, true)
                        || ($year !== null && (int) $row->etos !== $year) || in_array((int) $row->etos, $frozen, true)) {
                        return 0;
                    }
                    $now = \App\Models\ProtocolAssignment::where('protocol_id', $p->id)->get()
                        ->map(fn ($a) => ['user_id' => (int) $a->user_id, 'type' => $a->type])->values()->all();
                    $left = self::without($now, $keys, $informed);
                    if ($left === $now) {
                        return 0;
                    }
                    Assignments::replace($p, $left);   // the table only: no e-mail

                    return 1;
                });
            }
        });

        return $changed;
    }

    /**
     * @param  list<array{user_id: int, type: string}>  $now
     * @param  list<string>  $keys
     * @param  array<int, true>  $informed  users the folder now only informs: διεκπεραίωση becomes ενημέρωση
     * @return list<array{user_id: int, type: string}>
     */
    private static function without(array $now, array $keys, array $informed): array
    {
        $left = [];
        foreach ($now as $a) {
            if (! in_array($a['type'].$a['user_id'], $keys, true)) {
                $left[$a['type'].$a['user_id']] = $a;
            } elseif ($a['type'] === Assignments::HANDLE && isset($informed[$a['user_id']])) {
                $left[Assignments::INFORM.$a['user_id']] = ['user_id' => $a['user_id'], 'type' => Assignments::INFORM];
            }
        }

        return array_values($left);
    }

    /**
     * R6zb: what the folder's saved settings keep in its protocols ("d14" => true; whoever is set for διεκπεραίωση also
     * keeps an ενημέρωση), and the active users it only informs.
     *
     * @return array{0: array<string, true>, 1: array<int, true>}
     */
    private function savedKeys(Keepvalue $folder): array
    {
        $listed = $informed = [];
        foreach ($folder->assignments()->get() as $a) {
            $listed[$a->type.(int) $a->user_id] = true;
            if ($a->type === Assignments::HANDLE) {
                $listed[Assignments::INFORM.(int) $a->user_id] = true;
            }
        }
        foreach (FolderRules::for($folder->fakelos) as $r) {
            if ($r['type'] === Assignments::INFORM) {
                $informed[$r['user_id']] = true;
            }
        }

        return [$listed, $informed];
    }

    private function removableProtocols(Keepvalue $folder): \Illuminate\Database\Eloquent\Builder
    {
        $frozen = \App\Services\Archive\DetachedYears::frozen();   // AR01c, as in applyRulesToExisting

        return Protocol::query()->whereIn('fakelos', $this->spellings($folder->fakelos))
            ->when($frozen !== [], fn ($q) => $q->whereNotIn('etos', $frozen))->orderBy('id');
    }

    private function folderProtocols(Keepvalue $folder): \Illuminate\Database\Eloquent\Builder
    {
        return Protocol::query()->whereIn('fakelos', $this->spellings($folder->fakelos))->with('assignments')->orderBy('id');   // Z31
    }

    /** @return list<array{user_id: int, type: string}> */
    private function assignmentsOf(Protocol $p): array
    {
        return $p->assignments->map(fn ($a) => ['user_id' => (int) $a->user_id, 'type' => $a->type])->values()->all();
    }

    private function yearInUse(): int
    {
        return (int) (\App\Models\Config::getConfigValueOf('yearInUse') ?: now()->year);
    }

    /** @throws ValidationException (key: delete) */
    public function delete(Keepvalue $folder): void
    {
        if ($reason = $this->cannotDelete($folder)) {
            throw ValidationException::withMessages(['delete' => $reason]);
        }
        $folder->delete();   // its automatic assignments go with it (foreign key)
    }

    public function cannotDelete(Keepvalue $folder, ?int $count = null): ?string
    {
        $n = $count ?? $this->protocolCount($folder->fakelos);

        return $n > 0 ? "Χρησιμοποιείται σε $n ".($n === 1 ? 'πρωτόκολλο' : 'πρωτόκολλα').'.' : null;
    }

    public function protocolCount(string $code): int
    {
        // AR01c: a folder used only by a locked year is in use; Z31: also by protocols that write its code without the dot
        return Protocol::allYears()->whereIn('fakelos', $this->spellings($code))->count();
    }

    /**
     * Z31 (D08: «the dot after Φ never counts»): the codes the protocols use for this folder: its own, and those that
     * differ only by the dot or a space («Φ12» for Φ.12), unless the list has that spelling as a folder of its own or
     * two folders that differ so (then each keeps only its exact code).
     *
     * @return list<string>
     */
    public function spellings(string $code): array
    {
        $listed = Keepvalue::pluck('fakelos')->map(fn ($c) => (string) $c);
        $key = FolderCode::key($code);
        $own = mb_strtolower($code);
        $alone = $listed->filter(fn ($c) => FolderCode::key($c) === $key)->count() <= 1;
        $exact = $listed->map(fn ($c) => mb_strtolower($c))->all();

        return Protocol::allYears()->whereNotNull('fakelos')->where('fakelos', '!=', '')->distinct()->pluck('fakelos')
            ->map(fn ($c) => (string) $c)
            ->filter(fn ($c) => mb_strtolower($c) === $own
                || ($alone && FolderCode::key($c) === $key && ! in_array(mb_strtolower($c), $exact, true)))
            ->values()->whenEmpty(fn ($c) => $c->push($code))->all();
    }

    /** @return array<string, int> code => protocols */
    public function protocolCounts(?\App\Models\User $viewer = null): array
    {
        // Z17c: with «Περιορισμός λίστας» a writer or reader counts only the protocols they may see
        $counts = Protocol::allYears()->whereNotNull('fakelos')->where('fakelos', '!=', '')   // AR01c: a locked year's too
            ->when($viewer !== null && \App\Policies\ProtocolPolicy::isLimited($viewer), fn ($q) => $q->ownOrAssigned($viewer->id))
            ->groupBy('fakelos')->selectRaw('fakelos, COUNT(*) AS n')->pluck('n', 'fakelos');
        // Z31: a protocol's «Φ12» counts for the list's Φ.12 (the same folder Keepvalue::forCode finds)
        $listed = Keepvalue::pluck('fakelos')->map(fn ($c) => (string) $c);
        $out = [];
        foreach ($counts as $code => $n) {
            $code = (string) $code;
            $exact = $listed->first(fn ($c) => mb_strtolower($c) === mb_strtolower($code));
            $same = $exact === null ? $listed->filter(fn ($c) => FolderCode::key($c) === FolderCode::key($code)) : collect();
            $to = mb_strtolower($exact ?? ($same->count() === 1 ? $same->first() : $code));
            $out[$to] = ($out[$to] ?? 0) + (int) $n;
        }

        return $out;
    }

    /**
     * Reads a pasted list (from a spreadsheet: one folder per row, cells separated by Tab, or by ";"):
     * code, description, Διατήρηση (years or text), remarks. A first row that is not a folder (a heading) is skipped.
     *
     * @return list<array{line: int, fakelos: string, describe: ?string, keep: ?string, remarks: ?string, status: string, error: ?string}>
     *         status: new, update, same, error
     */
    public function parseImport(string $text): array
    {
        return $this->parseRecords(self::records($text));
    }

    /**
     * parseImport for rows already split into cells (D07: the folder glossary, database/data/folders.json).
     *
     * @param  list<array{0: int, 1: list<string>}>  $records  [line, cells]
     * @param  bool  $english  P19: the rows' errors in English (folders:glossary prints them in the terminal)
     */
    public function parseRecords(array $records, bool $english = false): array
    {
        $locale = app()->getLocale();
        $english && app()->setLocale('en');
        try {
            return $this->parseRecordsIn($records, $english);
        } finally {
            app()->setLocale($locale);
        }
    }

    private function parseRecordsIn(array $records, bool $english): array
    {
        $rows = [];
        $seen = [];
        $existing = Keepvalue::all()->keyBy(fn ($f) => $this->matchKey($f->fakelos));
        foreach ($records as [$line, $cells]) {
            // D07: not trim($c, " \t\u{00A0}"): trim() takes bytes, so it also cut the last byte of "Π" (CE A0) …
            $cells = array_map(fn ($c) => preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $c) ?? trim($c), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            $i = $line - 1;
            $code = $this->normaliseCode($cells[0] ?? '');
            if ($rows === [] && ! preg_match(self::CODE_PATTERN, $code) && ! preg_match('/^Φ/u', $code)) {
                continue;   // a heading such as "Κωδικός;Περιγραφή"
            }
            $row = [
                'line' => $i + 1, 'fakelos' => $code,
                'describe' => ($cells[1] ?? '') !== '' ? $cells[1] : null,
                'keep' => ($cells[2] ?? '') !== '' ? $cells[2] : null,
                'remarks' => ($cells[3] ?? '') !== '' ? $cells[3] : null,
                'status' => 'new', 'error' => null,
            ];
            $key = $this->matchKey($code);
            $old = $existing[$key] ?? null;
            try {
                $clean = $this->clean($row);
                Validator::make($clean, [
                    // Codex review on #353: an existing folder keeps its code as written (as save() does), so a code
                    // accepted before Z41 (ending in a dot) still gets its other cells; a new one follows the rule
                    'fakelos' => $old ? ['required', 'max:255'] : ['required', 'max:'.self::CODE_MAX_CHARS, 'regex:'.self::CODE_PATTERN],
                    'keep' => ['nullable', 'integer', 'min:1', 'max:1000'],
                    'keep_alt' => ['nullable', 'max:255'],
                    'describe' => ['nullable', 'max:'.Keepvalue::TEXT_MAX],
                    'remarks' => ['nullable', 'max:'.Keepvalue::TEXT_MAX],
                ], ['fakelos.regex' => $english ? self::CODE_MESSAGE_EN : self::CODE_MESSAGE],
                    $english ? ['fakelos' => 'code', 'keep_alt' => 'keep'] : ['fakelos' => 'Κωδικός', 'keep_alt' => 'Διατήρηση'])->validate();
                if (isset($seen[$key])) {
                    throw ValidationException::withMessages(['fakelos' => $english ? 'The same code is also on line '.$seen[$key].'.'
                        : 'Ο ίδιος κωδικός υπάρχει και στη γραμμή '.$seen[$key].'.']);
                }
                if ($old) {
                    // the folder keeps its code as written (protocols use it): only the other cells count
                    $changes = array_filter(array_diff_key($this->importValues($clean), ['fakelos' => 0]), fn ($v, $k) => (string) $v !== (string) $old->$k, ARRAY_FILTER_USE_BOTH);
                    $row['status'] = $changes ? 'update' : 'same';
                }
            } catch (ValidationException $e) {
                $row['status'] = 'error';
                $row['error'] = collect($e->errors())->flatten()->first();
            }
            $seen[$key] ??= $i + 1;
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Writes the rows of parseImport (only new and update). An existing folder takes the cells given; an empty cell
     * leaves its value as it was. Automatic assignments are not touched.
     *
     * @return array{created: int, updated: int}
     */
    public function import(string $text): array
    {
        return $this->importRecords(self::records($text));
    }

    /**
     * import for rows already split into cells (see parseRecords).
     *
     * @param  list<array{0: int, 1: list<string>}>  $records
     * @return array{created: int, updated: int}
     */
    public function importRecords(array $records): array
    {
        $created = $updated = 0;
        DB::transaction(function () use ($records, &$created, &$updated) {
            $existing = Keepvalue::all()->keyBy(fn ($f) => $this->matchKey($f->fakelos));
            foreach ($this->parseRecords($records) as $row) {
                if (! in_array($row['status'], ['new', 'update'], true)) {
                    continue;
                }
                $values = $this->importValues($this->clean($row));
                $folder = $existing[$this->matchKey($row['fakelos'])] ?? null;
                if ($folder) {
                    // D07: an existing folder keeps its code as written ("Φ2.1" stays "Φ2.1"): protocols refer to it
                    $folder->fill(array_diff_key($values, ['fakelos' => 0]))->save();
                    $updated++;
                } else {
                    Keepvalue::create($values);
                    $created++;
                }
            }
        });

        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * @param  list<int|string>  $d  users for διεκπεραίωση
     * @param  list<int|string>  $e  users for ενημέρωση
     */
    public function setAssignments(Keepvalue $folder, array $d, array $e): void
    {
        $wanted = [];   // user id => type; διεκπεραίωση includes ενημέρωση
        foreach (['e' => $e, 'd' => $d] as $type => $ids) {
            foreach (array_map('intval', $ids) as $id) {
                $wanted[$id] = $type;
            }
        }
        // review of X01: row by row, so the audit log sees each rule removed, changed or added (and nothing when the
        // rules are saved unchanged), not every rule deleted and made again
        foreach (FolderAssignment::where('keepvalue_id', $folder->id)->get() as $rule) {
            $type = $wanted[$rule->user_id] ?? null;
            unset($wanted[$rule->user_id]);
            if ($type === null) {
                $rule->delete();
            } elseif ($rule->type !== $type) {
                $rule->update(['type' => $type]);
            }
        }
        foreach ($wanted as $id => $type) {
            FolderAssignment::create(['keepvalue_id' => $folder->id, 'user_id' => $id, 'type' => $type]);
        }
    }

    /**
     * The rows of a pasted table, as a spreadsheet copies them: cells separated by Tab (or by ";" in a row without a
     * Tab), a cell in double quotes may hold line breaks, the separator and "" for a quote (review of R6b: a
     * description with a line break became a row of its own).
     *
     * @return list<array{0: int, 1: list<string>}> [first line number, cells]
     */
    public static function records(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // each row's separator: Tab if its first line has one, else ";"
        $sepAt = fn (int $from) => str_contains(substr($text, $from, (($n = strpos($text, "\n", $from)) === false ? strlen($text) : $n) - $from), "\t") ? "\t" : ';';
        $sep = $sepAt(0);
        $records = [];
        $cells = [];
        $cell = '';
        $quoted = false;
        $line = 1;
        $start = 1;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($quoted) {
                if ($ch === '"') {
                    if (($text[$i + 1] ?? '') === '"') {
                        $cell .= '"';
                        $i++;
                    } else {
                        $quoted = false;
                    }
                } else {
                    $cell .= $ch;
                    if ($ch === "\n") {
                        $line++;
                    }
                }
                continue;
            }
            if ($ch === '"' && trim($cell) === '') {
                $quoted = true;
                $cell = '';
            } elseif ($ch === $sep) {
                $cells[] = $cell;
                $cell = '';
            } elseif ($ch === "\n") {
                $cells[] = $cell;
                $records[] = [$start, $cells];
                $cells = [];
                $cell = '';
                $start = ++$line;
                $sep = $sepAt($i + 1);
            } else {
                $cell .= $ch;
            }
        }
        if ($cell !== '' || $cells !== []) {
            $cells[] = $cell;
            $records[] = [$start, $cells];
        }

        return $records;
    }

    /**
     * D07: how an imported code is matched with the folders in the list: both normalised, case does not count
     * ("Φ2.1" in the list = "Φ.2.1" pasted; before, the pasted code was normalised and the list's was not → duplicate).
     */
    public function matchKey(string $code): string
    {
        return mb_strtolower($this->normaliseCode($code));
    }

    /** "φ.1 " → "Φ.1", "Φ 1" → "Φ.1", "Φ1" → "Φ.1", "f.1" → "Φ.1": codes as typed or pasted, as the folders are written */
    public function normaliseCode(string $code): string
    {
        $code = trim(preg_replace('/\s+/u', ' ', $code) ?? '');
        if (preg_match('/^[ΦφFf]\s*\.?\s*(?=[\p{L}\p{N}])/u', $code, $m)) {
            $code = 'Φ.'.mb_substr($code, mb_strlen($m[0]));
        }

        return $code;
    }

    /**
     * @param  list<int>  $kept  users already in this folder's rules: kept even if deactivated since (review of R6b: an
     *         inactive user could not be removed and blocked every save); the save applies rules to active users only
     * @return list<int> the ids, if each is an active user or one of $kept, else a validation error
     */
    private function userIds(array $ids, string $key, array $kept = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $known = User::whereIn('id', $ids)->where(fn ($q) => $q->whereNotNull('active')->orWhereIn('id', $kept ?: [0]))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($known) !== count($ids)) {
            throw ValidationException::withMessages([$key => 'Επιλέξτε μόνο ενεργούς χρήστες.']);
        }

        return $known;
    }

    /** @return array{fakelos: string, keep: ?int, keep_alt: ?string, describe: ?string, remarks: ?string} */
    private function clean(array $data): array
    {
        $text = fn ($v) => ($v = trim(str_replace("\r\n", "\n", (string) $v))) === '' ? null : $v;
        $keep = $text($data['keep'] ?? null);
        $years = $keep !== null && preg_match('/^\d+$/', $keep) ? (int) $keep : null;
        if ($keep !== null && $years === null && preg_match('/^(\d+)\s*(έτη|έτος|χρόνια|χρόνος)$/iu', $keep, $m)) {
            $years = (int) $m[1];   // "10 έτη" → 10
        }

        return [
            'fakelos' => $this->normaliseCode((string) ($data['fakelos'] ?? '')),
            'keep' => $years,
            'keep_alt' => $years === null ? $keep : null,
            'describe' => $text($data['describe'] ?? null),
            'remarks' => $text($data['remarks'] ?? null),
        ];
    }

    /** The values an import writes: only the cells that were given */
    private function importValues(array $clean): array
    {
        $values = ['fakelos' => $clean['fakelos']];
        if ($clean['keep'] !== null || $clean['keep_alt'] !== null) {
            $values['keep'] = $clean['keep'];
            $values['keep_alt'] = $clean['keep_alt'];
        }
        foreach (['describe', 'remarks'] as $k) {
            if ($clean[$k] !== null) {
                $values[$k] = $clean[$k];
            }
        }

        return $values;
    }
}
