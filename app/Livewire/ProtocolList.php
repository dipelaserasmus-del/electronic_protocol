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
    public const FILTERS = ['' => 'Όλα', 'm' => 'Δικά μου', 'a' => 'Καταχωρίσεις', 'd' => 'προς Διεκπεραίωση', 'e' => 'προς Ενημέρωση', 'f' => 'Διεκπεραιώθηκε'];

    /** R2u (owner, 2026-11-27): what each filter shows, as its tooltip («the user» = you, or the one chosen next to them) */
    public const FILTER_HELP = [
        '' => 'Όλα τα πρωτόκολλα (με επιλεγμένο χρήστη: όσα καταχώρισε ή του έχουν ανατεθεί).',
        'm' => 'Όσα καταχωρίσατε εσείς ή σας έχουν ανατεθεί (για διεκπεραίωση ή για ενημέρωση). Με επιλεγμένο χρήστη: τα δικά του.',
        'a' => 'Μόνο όσα καταχωρίσατε εσείς (όχι όσα σας έχουν απλώς ανατεθεί). Με επιλεγμένο χρήστη: όσα καταχώρισε εκείνος.',
        'd' => 'Όσα έχουν ανατεθεί για διεκπεραίωση και δεν έχουν διεκπεραιωθεί ακόμη.',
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
            'd' => ($for === null ? $q->assignedFor('d') : $q->assignedTo($for, 'd'))->whereNull('diekp_date'),
            'e' => $for === null ? $q->assignedFor('e') : $q->assignedTo($for, 'e'),
            'f' => ($for === null ? $q->assignedFor('d') : $q->assignedTo($for, 'd'))->whereNotNull('diekp_date'),
        };
        return $q;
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

    /** R2m: ↻ next to «Λίστα» in the top bar (it replaced the list's own «Ανανέωση») */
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

    public function render()
    {
        $user = Auth::user();
        // A11 (owner, 2026-12-03): writers no longer see the gaps (they cannot register a past number)
        $seesGaps = \App\Services\Integrity\Checks::seesGaps($user);

        $gaps = $seesGaps ? app(NumberGaps::class)->find() : [];

        $perPage = (int) (Config::getConfigValueOf('showRowsInPage') ?: 25);
        $protocols = $this->pageOf($this->query(), $perPage);   // review of R2e: past the end → the last page

        return view('livewire.protocol-list', [
            'protocols' => $protocols,
            // R2f: dates out of order with the numbers, or after today (a warning beside the date)
            'emailFileFirst' => \App\Support\EmailFile::firstSetting(),   // R2r: read once for the page
            'dateFlags' => app(\App\Services\DateOrder::class)->flags($protocols->getCollection()->pluck('etos')),
            'gapRows' => $this->gapRows($gaps),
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
            'title' => $this->title(),
        ]);
    }
}
