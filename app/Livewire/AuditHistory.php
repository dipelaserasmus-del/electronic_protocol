<?php

namespace App\Livewire;

use App\Models\AuditEntry;
use App\Models\Protocol;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\Audit\AuditPresenter;
use App\Support\DateInput;
use App\Support\ProtocolNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * X02: the audit log for administrators (Διαχείριση → Ιστορικό ενεργειών, /history; a protocol's «Ιστορικό» opens it
 * with the protocol filled in). Newest first, PER_PAGE a page; filters by user, action, dates and protocol, all in the
 * address; «Εξαγωγή CSV» downloads what is filtered. Only reads: the log cannot be changed (X01).
 */
class AuditHistory extends Component
{
    use WithPagination;

    public const PER_PAGE = 50;

    /** user id, NOBODY (no user: failed sign-ins, the automatic clean-ups) or '' (all) */
    public const NOBODY = 'none';

    protected string $paginationTheme = 'bootstrap';

    #[Url]
    public string $user = '';

    #[Url]
    public string $action = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /** «125/2026», or «125»: the current year's (X05) */
    #[Url]
    public string $protocol = '';

    public static function allowed(?User $user): bool
    {
        return $user !== null && ProtocolPolicy::role($user) === ProtocolPolicy::ADMIN;
    }

    public function boot(): void
    {
        abort_unless(self::allowed(Auth::user()), 403);
    }

    /** «Αναζήτηση»: the typed filters checked, from the first page */
    public function apply(): void
    {
        $this->resetErrorBag();
        foreach (['from', 'to'] as $field) {
            $value = trim($this->{$field});
            if ($value !== '' && ! ($this->{$field} = (string) DateInput::expand($value))) {
                $this->{$field} = $value;
                $this->addError($field, 'Μη έγκυρη ημερομηνία (π.χ. 9, 9/4 ή 09/04/2026).');
            }
        }
        $this->protocol = trim($this->protocol);
        if ($this->protocol !== '') {
            $number = ProtocolNumber::parse($this->protocol);
            // X05: the field then shows the year that was searched
            $number ? $this->protocol = implode('/', $number)
                : $this->addError('protocol', 'Γράψτε αριθμό πρωτοκόλλου, π.χ. 125, ή 125/2025 για άλλο έτος.');
        }
        $this->resetPage();
    }

    public function clear(): void
    {
        $this->reset('user', 'action', 'from', 'to', 'protocol');
        $this->resetErrorBag();
        $this->resetPage();
    }

    /** The page's filters, as the export's address takes them */
    private function filters(): array
    {
        return array_filter(['user' => $this->user, 'action' => $this->action, 'from' => $this->from, 'to' => $this->to,
            'protocol' => $this->protocol], fn (string $value) => trim($value) !== '');
    }

    /**
     * «Εξαγωγή CSV»: the export's own address with the filters (App\Http\Controllers\AuditExportController). Z33 (C37):
     * it was the download itself, from this action, and Livewire keeps a download whole in memory (and again in base64
     * in its answer): an unfiltered export of a log some years old ran out of memory.
     */
    public function export()
    {
        $query = http_build_query($this->filters());

        return $this->redirect(url('/history/export').($query !== '' ? '?'.$query : ''));
    }

    /**
     * Every filtered entry (all pages), newest first, for Excel (UTF-8 with BOM, «;»), streamed a chunk at a time.
     *
     * @param array<string, string> $filters user, action, from, to, protocol (as on the page)
     */
    public static function csv(array $filters): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = self::filtered($filters);
        AuditPresenter::fresh();
        $name = 'istoriko-'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Ημερομηνία', 'Ώρα', 'Χρήστης', 'IP', 'Ενέργεια', 'Αφορά', 'Πρωτόκολλο (id)', 'Αλλαγές', 'Σημειώσεις'], ';', '"', '');
            // newest first by id, 500 at a time (by id, not by offset: a long log is not read again from its start)
            $query->reorder()->chunkByIdDesc(500, function ($entries) use ($out) {
                foreach ($entries as $e) {
                    fputcsv($out, array_map(self::csvText(...), [
                        $e->created_at->format('d/m/Y'), $e->created_at->format('H:i:s'), (string) $e->username, (string) $e->ip,
                        AuditPresenter::action($e->action), AuditPresenter::subject($e), (string) $e->protocol_id,
                        implode("\n", array_map(fn ($c) => "{$c[0]}: {$c[1]} → {$c[2]}", AuditPresenter::changes($e, short: false))),
                        AuditPresenter::notes($e),
                    ]), ';', '"', '');
                }
                fflush($out);
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Z17c (second security review): a cell that starts with = + - @ (or a tab / CR) is a formula to Excel: a typed name
     * or subject like «=HYPERLINK(…)» would run when the administrator opens the file. A leading «'» keeps it text.
     */
    public static function csvText(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function query(): Builder
    {
        return self::filtered(['user' => $this->user, 'action' => $this->action, 'from' => $this->from, 'to' => $this->to,
            'protocol' => $this->protocol]);
    }

    /**
     * The filtered entries, newest first (dates and numbers that are not valid are left out of the filter)
     *
     * @param array<string, string> $filters user, action, from, to, protocol
     */
    private static function filtered(array $filters): Builder
    {
        [$user, $action, $from, $to, $protocol] = array_map(fn ($k) => (string) ($filters[$k] ?? ''), ['user', 'action', 'from', 'to', 'protocol']);
        // AR01c: the history of a year detached to ΑΡΙΑΔΝΗ is in its package (the detach entries themselves stay)
        $q = \App\Services\Archive\DetachedYears::excludeAudit(AuditEntry::query())->orderByDesc('id');
        if ($user === self::NOBODY) {
            $q->whereNull('user_id');
        } elseif (ctype_digit($user)) {
            $q->where('user_id', (int) $user);
        }
        if (isset(AuditPresenter::ACTIONS[$action])) {
            $q->where('action', $action);
        }
        foreach (['from' => [$from, '>='], 'to' => [$to, '<']] as $field => [$typed, $op]) {
            $date = DateInput::expand(trim($typed));
            if ($date) {
                $day = CarbonImmutable::createFromFormat('!'.DateInput::FORMAT, $date);
                $q->where('created_at', $op, $field === 'to' ? $day->addDay() : $day);
            }
        }
        if (($number = ProtocolNumber::parse($protocol)) !== null) {
            // every entry of the protocols that have or had this number (their attachments and assignments too): the one
            // with it now, and (review of X02) one that had it and is in the trash, purged, or back with a new number,
            // whose id only the log's own entries under that number still know
            $ref = $number[0].'/'.$number[1];
            $ids = Protocol::where('protocolnum', $number[0])->where('etos', $number[1])->pluck('id')
                ->merge(AuditEntry::where('entity_type', 'protocol')->where('context->ref', $ref)->whereNotNull('protocol_id')->distinct()->pluck('protocol_id'))
                ->unique()->values();
            $q->whereIn('protocol_id', $ids);
        }

        return $q;
    }

    public function render()
    {
        $number = ProtocolNumber::parse($this->protocol);
        AuditPresenter::fresh();

        return view('livewire.audit-history', [
            'entries' => $this->query()->paginate(self::PER_PAGE),
            'users' => User::orderBy('name')->get(['id', 'name', 'username']),
            'protocolId' => $number ? Protocol::where('protocolnum', $number[0])->where('etos', $number[1])->value('id') : null,
            'keepDays' => \App\Services\Audit\AuditLog::keepDays(),
        ]);
    }
}
