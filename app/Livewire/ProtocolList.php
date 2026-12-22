<?php

namespace App\Livewire;

use App\Models\Config;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\NumberGaps;
use App\Services\ProtocolNumbering;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * R2: the protocol list on the rebuilt layout. Filters (all / mine / to handle / to inform / done, for oneself or —
 * administrators and assigners — another user or everybody), sorting by column, sticky header, pills per row, the
 * missing-number banner (A02). The same addresses as before: /home/list, /home/list/{d|e|f|m}/{userId|a}.
 */
class ProtocolList extends Component
{
    use WithPagination;
    use \App\Livewire\Concerns\PagesWithinRange;

    protected string $paginationTheme = 'bootstrap';

    /**
     * '' all, 'm' mine (registered by me or assigned to me), 'a' registered by (the menu's per-user link
     * /home/list/a/{id}), 'd' to handle, 'e' to inform, 'f' handled
     */
    public const FILTERS = ['' => 'Όλα', 'm' => 'Δικά μου', 'a' => 'Καταχωρίσεις', 'd' => 'προς Διεκπεραίωση', 'o' => 'Εκπρόθεσμα', 'w' => 'Λήγουν',
        'e' => 'προς Ενημέρωση', 'f' => 'Διεκπεραιώθηκε'];

    /** R2zb: «Λήγουν»: the deadline is today or in the next so many days */
    public const DUE_DAYS = 7;

    /** R2u (owner, 2026-11-27): what each filter shows, as its tooltip («the user» = you, or the one chosen next to them) */
    public const FILTER_HELP = [
        '' => 'Όλα τα πρωτόκολλα (με επιλεγμένο χρήστη: όσα καταχώρισε ή του έχουν ανατεθεί).',
        'm' => 'Όσα καταχωρίσατε εσείς ή σας έχουν ανατεθεί (για διεκπεραίωση ή για ενημέρωση). Με επιλεγμένο χρήστη: τα δικά του.',
        'a' => 'Μόνο όσα καταχωρίσατε εσείς (όχι όσα σας έχουν απλώς ανατεθεί). Με επιλεγμένο χρήστη: όσα καταχώρισε εκείνος.',
        'd' => 'Όσα έχουν ανατεθεί για διεκπεραίωση και δεν έχουν διεκπεραιωθεί ακόμη.',
        'o' => 'Όσα έχουν ανατεθεί για διεκπεραίωση, δεν έχουν διεκπεραιωθεί και η προθεσμία τους («Έως») πέρασε.',
        'w' => 'Όσα έχουν ανατεθεί για διεκπεραίωση, δεν έχουν διεκπεραιωθεί και η προθεσμία τους («Έως») είναι σήμερα ή στις επόμενες 7 ημέρες.',
        'e' => 'Όσα έχουν ανατεθεί για ενημέρωση.',
        'f' => 'Όσα έχουν ανατεθεί για διεκπεραίωση και έχουν διεκπεραιωθεί.',
    ];

    /** Columns that can be sorted (all are columns of protocols, except the assignee) */
    public const SORTS = [
        'protocolnum' => 'Αριθμός', 'protocoldate' => 'Ημ/νία', 'fakelos' => 'Φάκελος', 'thema' => 'Θέμα',
        'in_num' => 'Αρ. εισερχ.', 'in_date' => 'Ημ/νία εισερχ.', 'in_arxi_ekdosis' => 'Αρχή έκδοσης', 'in_topos_ekdosis' => 'Τόπος',
        'in_paraliptis' => 'Παραλήπτης', 'out_to' => 'Απευθύνεται', 'out_date' => 'Ημ/νία εξερχ.', 'diekperaiosi' => 'Ανάθεση',
        'diekp_eos' => 'Έως', 'diekp_date' => 'Διεκπεραιώθηκε', 'sxetiko' => 'Σχετικοί', 'keywords' => 'Λέξεις κλειδιά',
        'in_perilipsi' => 'Περίληψη εισερχ.', 'out_perilipsi' => 'Περίληψη εξερχ.', 'paratiriseis' => 'Παρατηρήσεις',
    ];

    #[Url(as: 'filter', except: '')]
    public string $filter = '';

    /** 'me', 'all' or a user id (administrators and assigners only) */
    #[Url(as: 'user', except: 'me')]
    public string $who = 'me';

    #[Url(as: 'field', except: 'protocolnum')]
    public string $field = 'protocolnum';

    #[Url(except: 'desc')]
    public string $sort = 'desc';

    /** $routeFilter / $routeUser: from the old addresses /home/list/{filter}/{userId} ('a' = all users) */
    public function mount(?string $routeFilter = null, ?string $routeUser = null): void
    {
        // the address's path gives the defaults; a query string (changed on the page, then reloaded or bookmarked) wins
        if ($routeFilter !== null && ! request()->query->has('filter')) {
            $this->filter = $routeFilter;
        }
        if ($routeFilter !== null && ! request()->query->has('user')) {
            $this->who = $routeUser === null ? 'me' : ($routeUser === 'a' ? 'all' : $routeUser);
        }
        $this->normalise();

        // R2x: ?goto=10600/2026 or ?goto=2026-11-10 (the link «Εμφάνιση στα «Όλα»» of a jump the filter hid)
        $goto = request()->query('goto');
        if (is_string($goto) && trim($goto) !== '') {
            $iso = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($goto));
            $iso && $iso->format('Y-m-d') === trim($goto)
                ? $this->goTo('date', $iso->format('d/m/Y'))
                : $this->goTo('number', $goto);
        }
    }

    /**
     * R2x (owner, 2026-12-08): «Μετάβαση σε» in the upper pager. $mode 'number' («10600», «10600/2025»; without a year
     * the year in use) or 'date' (as the date field takes it: «9», «9/4», «09/04/2026»). Finds the row in the list as it
     * is now (filter, user, sort), goes to its page and tells the browser which row to scroll to and light
     * ('list-goto'). Not found exactly: the nearest one (number: the closest of that year, the lower on a tie; date: the
     * nearest earlier day, else the nearest later one; of that day the most recent protocol), said in a toast. A date
     * needs the list in date order: sorted by anything but number or date, it is sorted by number (descending) first.
     */
    public function goTo(string $mode, string $value): void
    {
        $notes = [];
        $link = null;
        $gap = null;
        if ($mode === 'date') {
            $text = \App\Support\DateInput::expand($value);
            if (! $text) {
                $this->dispatch('toast', message: 'Μη έγκυρη ημερομηνία (π.χ. 9, 9/4 ή 09/04/2026).', type: 'error');
                return;
            }
            if (! in_array($this->field, ['protocolnum', 'protocoldate'], true)) {
                $this->field = 'protocolnum';
                $this->sort = 'desc';
                $notes[] = 'Η λίστα ταξινομήθηκε ξανά κατά «Αριθμός», για να βρεθεί η ημερομηνία.';
            }
            [$id, $note] = $this->dateTarget(Carbon::createFromFormat('!d/m/Y', $text));
        } elseif ($mode === 'number') {
            $number = \App\Support\ProtocolNumber::parse($value);
            if (! $number) {
                $this->dispatch('toast', message: 'Γράψτε αριθμό πρωτοκόλλου, π.χ. 10600 ή 10600/2025.', type: 'error');
                return;
            }
            // R2za (owner, 2026-12-18): a missing number goes to its «ΚΕΝΟ» row, not to the nearest protocol
            $gapTarget = $this->gapTarget(...$number);
            if ($gapTarget !== null) {
                [$id, $listNote, $gap] = $gapTarget;
                $note = null;
                if ($listNote !== null) {
                    $notes[] = $listNote;
                }
            } else {
                [$id, $note, $link] = $this->numberTarget(...$number);
            }
        } else {
            return;
        }
        if ($note !== null) {
            $notes[] = $note;
        }

        if ($id !== null) {
            // its place in the list as the page shows it: the same query, the same order, ids only
            $position = array_search($id, $this->query()->toBase()->pluck('protocols.id')->map(fn ($v) => (int) $v)->all(), true);
            $this->setPage(intdiv((int) $position, $this->perPage()) + 1);
            $gap !== null ? $this->dispatch('list-goto', id: $id, gap: $gap) : $this->dispatch('list-goto', id: $id);
        }
        if ($notes) {
            $type = $id === null || $note !== null ? 'warning' : 'info';
            $link
                ? $this->dispatch('toast', message: implode(' ', $notes), type: $type, url: $link, label: 'Εμφάνιση στα «Όλα»')
                : $this->dispatch('toast', message: implode(' ', $notes), type: $type);
        }
    }

    /**
     * R2za (owner, 2026-12-18): a number missing from the numbering (one of the gaps the list shows, for users who see
     * them): [id of the protocol its «ΚΕΝΟ» row is drawn under, a note if the list had to change, "year-from" of the
     * row], or null when the number is not a gap. The rows are only in the whole list sorted by number (R2c): another
     * filter, user or sort is changed to that first, and said.
     */
    private function gapTarget(int $num, int $year): ?array
    {
        if (! \App\Services\Integrity\Checks::seesGaps(Auth::user())) {
            return null;
        }
        $gaps = app(NumberGaps::class)->find();
        if (! in_array($num, array_map('intval', $gaps[$year] ?? []), true)) {
            return null;
        }
        $note = null;
        if ($this->filter !== '' || $this->who !== 'me' || $this->field !== 'protocolnum') {
            $this->filter = '';
            $this->who = 'me';
            if ($this->field !== 'protocolnum') {
                $this->field = 'protocolnum';
                $this->sort = 'desc';
            }
            $note = 'Η λίστα άλλαξε σε «Όλα», ταξινομημένη κατά αριθμό, για να φανεί το κενό.';
        }
        foreach ($this->gapRows($gaps) as $key => $run) {
            if ($run['year'] === $year && $run['from'] <= $num && $num <= $run['to']) {
                $after = (int) explode(':', (string) $key)[1];
                $id = $this->query()->toBase()->reorder()->where('protocols.etos', $year)->where('protocols.protocolnum', $after)->value('protocols.id');

                return $id === null ? null : [(int) $id, $note, $year.'-'.$run['from']];
            }
        }

        return null;
    }

    /** R2x: [id or null, note or null, «Όλα» link or null] for number/year in the list as it is */
    private function numberTarget(int $num, int $year): array
    {
        $inYear = fn () => $this->query()->toBase()->reorder()->where('protocols.etos', $year);
        $id = $inYear()->where('protocols.protocolnum', $num)->value('protocols.id');
        if ($id !== null) {
            return [(int) $id, null, null];
        }
        // hidden by the filter or the user chosen? Then the whole list («Όλα») has it (within what this user may see)
        $all = Protocol::query()->where('etos', $year)->where('protocolnum', $num);
        if (ProtocolPolicy::isLimited(Auth::user())) {
            $all->ownOrAssigned((int) Auth::id());
        }
        $hidden = ($this->filter !== '' || $this->who !== 'me') && $all->exists();
        $link = $hidden ? url('/home/list').'?goto='.rawurlencode("$num/$year") : null;

        $near = $inYear()->orderByRaw('ABS(CAST(protocols.protocolnum AS SIGNED) - ?)', [$num])->orderBy('protocols.protocolnum')
            ->first(['protocols.id', 'protocols.protocolnum']);
        if ($near === null) {
            return [null, "Δεν υπάρχει πρωτόκολλο του $year σε αυτή τη λίστα.", $link];
        }
        $where = $hidden ? 'δεν είναι σε αυτή τη λίστα' : 'δεν υπάρχει';

        return [(int) $near->id, "Ο αριθμός $num/$year {$where}· εμφανίζεται ο πλησιέστερος, {$near->protocolnum}/$year.", $link];
    }

    /** R2x: [id or null, note or null] for the most recent protocol of $day (or of the nearest day) in the list as it is */
    private function dateTarget(Carbon $day): array
    {
        $base = fn () => $this->query()->toBase()->reorder();
        $newest = fn ($q) => $q->orderByDesc('protocols.etos')->orderByDesc('protocols.protocolnum');
        $iso = $day->format('Y-m-d');
        $id = $newest($base()->where('protocols.protocoldate', $iso))->value('protocols.id');
        if ($id !== null) {
            return [(int) $id, null];
        }
        $found = $newest($base()->where('protocols.protocoldate', '<', $iso)->orderByDesc('protocols.protocoldate'))
            ->first(['protocols.id', 'protocols.protocoldate']);
        $which = 'προηγούμενη';
        if ($found === null) {
            $found = $newest($base()->where('protocols.protocoldate', '>', $iso)->orderBy('protocols.protocoldate'))
                ->first(['protocols.id', 'protocols.protocoldate']);
            $which = 'επόμενη';
        }
        if ($found === null) {
            return [null, 'Η λίστα δεν έχει πρωτόκολλα.'];
        }
        $shown = Carbon::parse(substr((string) $found->protocoldate, 0, 10))->format('d/m/Y');

        return [(int) $found->id, "Κανένα πρωτόκολλο στις {$day->format('d/m/Y')} σε αυτή τη λίστα· εμφανίζεται η πλησιέστερη $which ημερομηνία, $shown."];
    }

    private function perPage(): int
    {
        return (int) (Config::getConfigValueOf('showRowsInPage') ?: 25);
    }

    private function canSeeOthers(): bool
    {
        return \App\Support\Roles::assigns(Auth::user());   // S08: and the Υπεύθυνος Πρωτοκόλλου
    }

    /** Anything the address or the browser sent that isn't allowed falls back to the default. */
    private function normalise(): void
    {
        if (! array_key_exists($this->filter, self::FILTERS)) {
            $this->filter = '';
        }
        if (! $this->canSeeOthers() || ! ($this->who === 'all' || $this->who === 'me' || (ctype_digit($this->who) && User::whereKey($this->who)->exists()))) {
            $this->who = 'me';
        }
        // R2b: under "Όλα", "me" already means everybody's protocols (as for every user); "all" is the same list
        if ($this->filter === '' && $this->who === 'all') {
            $this->who = 'me';
        }
        if (! array_key_exists($this->field, self::SORTS)) {
            $this->field = 'protocolnum';
        }
        if (! in_array($this->sort, ['asc', 'desc'], true)) {
            $this->sort = 'asc';
        }
    }

    public function updated(): void
    {
        $this->normalise();
        $this->resetPage();
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
        $this->updated();
    }

    public function sortBy(string $field): void
    {
        $this->sort = $this->field === $field && $this->sort === 'asc' ? 'desc' : 'asc';
        $this->field = $field;
        $this->updated();
    }

    /** The protocols of the current filter, sorted (newest year first, as before). */
    private function query()
    {
        $user = Auth::user();
        $q = Protocol::query()->with('attachments', 'assignments')->orderByDesc('etos');
        if ($this->field === 'diekperaiosi') {
            $q->orderBy(ProtocolAssignment::selectRaw('MIN(user_id)')->whereColumn('protocol_assignments.protocol_id', 'protocols.id')->where('type', 'd'), $this->sort);
        } else {
            $q->orderBy($this->field, $this->sort);
        }
        $q->orderByDesc('protocolnum');

        // whose list: one's own, another user's or everybody's (administrators and assigners)
        $for = $this->who === 'all' ? null : ($this->who === 'me' ? (int) $user->id : (int) $this->who);
        if (ProtocolPolicy::isLimited($user)) {
            $q->ownOrAssigned((int) $user->id);
        }
        match ($this->filter) {
            // R2b: "Όλα" with a chosen user = what that user registered or is assigned to ("me" = everything)
            '' => $this->who === 'me' ? null : $q->ownOrAssigned((int) $for),
            'm' => $for === null ? null : $q->ownOrAssigned($for),
            'a' => $for === null ? null : $q->where('user_id', $for),
            'd', 'o', 'w' => ($for === null ? $q->assignedFor('d') : $q->assignedTo($for, 'd'))->whereNull('diekp_date'),
            'e' => $for === null ? $q->assignedFor('e') : $q->assignedTo($for, 'e'),
            'f' => ($for === null ? $q->assignedFor('d') : $q->assignedTo($for, 'd'))->whereNotNull('diekp_date'),
        };
        // R2zb (owner, 2026-12-22): late, or due soon
        match ($this->filter) {
            'o' => $q->where('diekp_eos', '<', Carbon::today()->toDateString()),
            'w' => $q->whereBetween('diekp_eos', [Carbon::today()->toDateString(), Carbon::today()->addDays(self::DUE_DAYS)->toDateString()]),
            default => null,
        };
        return $q;
    }

    /**
     * R2zb: how many «Εκπρόθεσμα» and «Λήγουν» would show, for the user the list is about (the one signed in, unless
     * another is chosen), so the number is always what the filter opens. One query.
     *
     * @return array{o: int, w: int}
     */
    private function dueCounts(): array
    {
        $user = Auth::user();
        $for = $this->who === 'all' ? null : ($this->who === 'me' ? (int) $user->id : (int) $this->who);
        $q = Protocol::query()->whereNull('diekp_date')->where('diekp_eos', '<=', Carbon::today()->addDays(self::DUE_DAYS)->toDateString());
        $for === null ? $q->assignedFor('d') : $q->assignedTo($for, 'd');
        if (ProtocolPolicy::isLimited($user)) {
            $q->ownOrAssigned((int) $user->id);
        }
        $row = $q->toBase()->selectRaw('COUNT(*) AS n, SUM(diekp_eos < ?) AS late', [Carbon::today()->toDateString()])->first();

        return ['o' => (int) $row->late, 'w' => (int) $row->n - (int) $row->late];
    }

    /** Bootstrap colour of the deadline (legacy rule: < 1 day danger, < 3 warning, < 6 info), none once handled. */
    public static function deadlineTone(Protocol $p): ?string
    {
        $eos = $p->dateOf('diekp_eos');
        if (! $eos || $p->diekp_date) {
            return null;
        }
        $days = Carbon::today()->diffInDays($eos, false);
        return match (true) {
            $days < 1 => 'danger',
            $days < 3 => 'warning',
            $days < 6 => 'info',
            default => null,
        };
    }

    /** R2m (owner, 2026-11-25): «Λίστα Πρωτοκόλλων» (was «Πρωτόκολλο»), then whose and which, so the screen is named */
    private function title(): string
    {
        $parts = ['Λίστα Πρωτοκόλλων'];
        if ($this->who === 'all') {
            $parts[] = 'Όλοι οι χρήστες';
        } elseif ($this->who !== 'me') {
            $parts[] = User::find($this->who)?->name ?? '';
        }
        if ($this->filter !== '') {
            $parts[] = self::FILTERS[$this->filter];
        }
        return implode(' · ', array_filter($parts, fn ($p) => $p !== ''));
    }

    /** R2m: ↻ next to «Λίστα» in the top bar ; R2z: and the list's own «Ανανέωση» */
    #[On('list-refresh')]
    public function refreshList(): void
    {
    }

    /**
     * R2b: the user menu in two groups: users with open handling assignments (not yet marked "Διεκπεραιώθηκε"), with
     * their number, then everyone else.
     *
     * @return array{open: list<array{id: int, name: string, open: int}>, rest: list<array{id: int, name: string}>}
     */
    private function userGroups(): array
    {
        $open = ProtocolAssignment::query()
            ->join('protocols', 'protocols.id', '=', 'protocol_assignments.protocol_id')
            ->where('protocol_assignments.type', 'd')->whereNull('protocols.diekp_date')
            ->when(($hidden = \App\Services\Archive\DetachedYears::hidden()) !== [], fn ($q) => $q->whereNotIn('protocols.etos', $hidden))   // AR01c
            ->groupBy('protocol_assignments.user_id')
            ->selectRaw('protocol_assignments.user_id, COUNT(DISTINCT protocols.id) AS n')
            ->pluck('n', 'user_id');
        $groups = ['open' => [], 'rest' => []];
        foreach (User::orderBy('name')->get(['id', 'name']) as $u) {
            $n = (int) ($open[$u->id] ?? 0);
            $groups[$n > 0 ? 'open' : 'rest'][] = ['id' => $u->id, 'name' => $u->name, 'open' => $n];
        }
        return $groups;
    }

    /**
     * R2c: missing numbers shown as rows in the list, right after the protocol they follow ("year:number" of that
     * protocol => run). Only in the whole list (everybody's, "Όλα") sorted by number, where the rows are in order.
     *
     * @param  array<int, int[]>  $gaps
     * @return array<string, array{year: int, from: int, to: int}>
     */
    private function gapRows(array $gaps): array
    {
        if (! $gaps || $this->filter !== '' || $this->who !== 'me' || $this->field !== 'protocolnum') {
            return [];
        }
        $rows = [];
        $firstOfYear = [];
        foreach (NumberGaps::runs($gaps) as $run) {
            // descending: under the protocol just above the run (always exists: runs end below the last number);
            // ascending: under the one just below it. The first run of a year may start at the start number with no
            // protocol right before it (review of R2c): then the closest existing number below it.
            if ($this->sort === 'desc') {
                $after = $run['to'] + 1;
            } elseif (! isset($firstOfYear[$run['year']])) {
                $after = (int) Protocol::whereEtos($run['year'])->where('protocolnum', '<', $run['from'])->max('protocolnum');
            } else {
                $after = $run['from'] - 1;
            }
            $firstOfYear[$run['year']] = true;
            $rows[$run['year'] . ':' . $after] = $run;
        }
        return $rows;
    }

    /** HD02: the holiday touch turned on or off under ⚙ (preferences.js): the list is drawn again */
    #[On('envelope-changed')]
    public function seasonChanged(): void
    {
    }

    public function render()
    {
        $user = Auth::user();
        // A11 (owner, 2026-12-03): writers no longer see the gaps (they cannot register a past number)
        $seesGaps = \App\Services\Integrity\Checks::seesGaps($user);

        $gaps = $seesGaps ? app(NumberGaps::class)->find() : [];

        $protocols = $this->pageOf($this->query(), $this->perPage());   // review of R2e: past the end → the last page
        // A14: the date of the «ΚΕΝΟ» rows of this page, when certain (two queries a row, only the rows drawn)
        $gapRows = $this->gapRows($gaps);
        foreach ($protocols->getCollection() as $p) {
            $key = $p->etos.':'.$p->protocolnum;
            if (isset($gapRows[$key])) {
                $gapRows[$key]['date'] = NumberGaps::sureDate($gapRows[$key]['year'], $gapRows[$key]['from'], $gapRows[$key]['to']);
            }
        }

        return view('livewire.protocol-list', [
            'protocols' => $protocols,
            // R2f: dates out of order with the numbers, or after today (a warning beside the date)
            'emailFileFirst' => \App\Support\EmailFile::firstSetting(),   // R2r: read once for the page
            'dateFlags' => app(\App\Services\DateOrder::class)->flags($protocols->getCollection()->pluck('etos')),
            'gapRows' => $gapRows,
            'gapCount' => array_sum(array_map('count', $gaps)),
            'gapFrom' => (int) Config::getConfigValueOf('firstProtocolNum'),
            'folders' => Keepvalue::pluck('describe', 'fakelos'),
            'userGroups' => $this->canSeeOthers() ? $this->userGroups() : [],
            'names' => User::pluck('name', 'id'),
            'numberGaps' => $gaps,
            // A01: findings of the checks' period (rules shown in the list; the gaps have their notice above); A13: the setting
            'checksCount' => \App\Services\Integrity\Checks::allowed($user) ? app(\App\Services\Integrity\Checks::class)->listCount($user) : 0,
            'checkPeriod' => \App\Services\Integrity\CheckPeriod::current(),   // A13: «τους τελευταίους 6 μήνες»
            'canCreate' => app(ProtocolNumbering::class)->userMayChooseNumber($user),
            'formYear' => (int) (Config::getConfigValueOf('yearInUse') ?: Carbon::now()->year),
            'refreshSeconds' => (int) round(60 * (float) Config::getConfigValueOf('minutesRefreshInterval')),
            'diavgeiaUrl' => Config::getConfigValueOf('diavgeiaUrl'),
            'canSeeOthers' => $this->canSeeOthers(),
            'dueCounts' => $this->dueCounts(),   // R2zb
            'title' => $this->title(),
            // R2z (owner, 2026-12-12): every render reads the list again (also the one every minutesRefreshInterval)
            'refreshedAt' => now()->format('H:i'),
            'season' => \App\Support\UserPreferences::season($user),   // HD02
        ]);
    }
}
