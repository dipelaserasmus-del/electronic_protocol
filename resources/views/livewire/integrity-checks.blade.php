{{-- A01: «Έλεγχοι» (App\Livewire\IntegrityChecks; the rules: App\Services\Integrity\Checks). Only reads. --}}
<div class="integrity-checks">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Έλεγχοι πρωτοκόλλου</h1>
        <x-page-preferences />   {{-- R3l --}}
    </div>
    <p class="text-body-secondary small mb-3">
        Τι μοιάζει λάθος στα πρωτόκολλα με ημερομηνία μέσα στην περίοδο. Δεν αλλάζει τίποτα μόνο του: ανοίξτε ένα πρωτόκολλο
        για να το διορθώσετε, ή αφήστε το αν είναι σωστό.
    </p>

    <form wire:submit="check" class="card card-body shadow-sm mb-3" id="checks-range">
        <div class="row g-2 align-items-end">
            <div class="col-sm-6 col-lg-3">
                <x-date-input label-class="form-label small fw-semibold mb-1" name="from" id="checks-from" label="Ημ/νία από" :value="$from" wire:model="from" help="" />
            </div>
            <div class="col-sm-6 col-lg-3">
                <x-date-input label-class="form-label small fw-semibold mb-1" name="to" id="checks-to" label="Ημ/νία έως" :value="$to" wire:model="to" help="" />
            </div>
            {{-- A09: the quick ranges run the checks at once (no «Έλεγχος» needed); a spinner while a run is on its way --}}
            <div class="col-lg-6 beside-date d-flex flex-wrap align-items-center gap-2">
                <button type="submit" class="btn btn-primary" id="checks-run" wire:loading.attr="disabled" wire:target="check,range"><i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>Έλεγχος</button>
                <button type="button" class="btn btn-outline-secondary" wire:click="range('short')" id="checks-short" wire:loading.attr="disabled" wire:target="check,range">{{ \App\Services\Integrity\Checks::SHORT_DAYS }} ημέρες</button>
                <button type="button" class="btn btn-outline-secondary" wire:click="range('days')" id="checks-days" wire:loading.attr="disabled" wire:target="check,range">{{ \App\Services\Integrity\CheckPeriod::current()->label() }}</button>
                <button type="button" class="btn btn-outline-secondary" wire:click="range('year')" id="checks-year" wire:loading.attr="disabled" wire:target="check,range">Φέτος</button>
                <span wire:loading.flex wire:target="check,range,setFilter" class="align-items-center gap-2 text-body-secondary small" id="checks-loading" role="status">
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Έλεγχος σε εξέλιξη…
                </span>
            </div>
        </div>
    </form>

    {{-- A12 (owner, 2026-12-03): «Όλα» / «Δικά μου», as the list's filter pills; they run the checks at once --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2" role="group" aria-label="Φίλτρα" id="checks-filters">
        @foreach (\App\Livewire\IntegrityChecks::FILTERS as $key => $label)
            <button type="button" wire:click="setFilter('{{ $key }}')" data-filter="{{ $key === '' ? 'all' : $key }}"
                    class="btn btn-sm rounded-pill {{ $filter === $key ? 'btn-primary' : 'btn-outline-primary' }}" title="{{ \App\Livewire\IntegrityChecks::FILTER_HELP[$key] }}"
                    @if ($filter === $key) aria-pressed="true" @endif>{{ $label }}</button>
        @endforeach
    </div>

    <div wire:loading.class="opacity-50" wire:target="check,range,setFilter" id="checks-results">
    @if ($results !== null)
        @if ($total === 0)
            <x-notice type="success" id="checks-summary">Κανένα πρόβλημα από {{ $from }} έως {{ $to }}@if ($filter === 'm') στα δικά σας πρωτόκολλα@endif.</x-notice>
        @else
            <x-notice type="warning" id="checks-summary">
                {{ $total }} {{ $total === 1 ? 'εύρημα' : 'ευρήματα' }} από {{ $from }} έως {{ $to }}@if ($filter === 'm') στα δικά σας πρωτόκολλα@endif.
            </x-notice>
        @endif

        {{-- A07 (owner, 2026-11-30): the protocols the first three checks found something about, one row each, sorted in
             the browser (resources/modern/checks-table.js); a heading's tooltip explains its check, a mark's tooltip
             says what was found; the number and the marks open the protocol in a new window. A new key on every
             render: Livewire replaces the table, and its order starts again from the number.
             A08 (owner, 2026-11-30): a missing number is a row of its own, with «Καταχώριση με το N» as in the box below;
             each check's column its own tint, the rows striped.
             A09 (owner, 2026-11-30): a column for every check; the table and each check's box open and close (Bootstrap's
             collapse, wire:ignore.self keeps what the user opened across Livewire's updates): the table open on load,
             the boxes closed. --}}
        @if ($table)
            @php
                $tableKeys = array_values(array_intersect(\App\Services\Integrity\Checks::TABLE, array_keys($results)));   // A11: no gaps column for writers
                $tableRules = array_map(fn ($k) => $results[$k]['rule'], array_combine($tableKeys, $tableKeys));
                $tip = 'x-data="checksTip"';   // resources/modern/checks-table.js
            @endphp
            <section class="card shadow-sm mb-3" id="checks-table" wire:key="checks-table">
                <h2 class="card-header h6 mb-0 p-0">
                    <button type="button" class="btn w-100 d-flex align-items-center gap-2 text-start fw-semibold checks-toggle" wire:ignore.self
                            data-bs-toggle="collapse" data-bs-target="#checks-table-body" aria-expanded="true" aria-controls="checks-table-body">
                        <i class="bi bi-chevron-down checks-chevron" aria-hidden="true"></i><span class="me-auto">Ανά πρωτόκολλο</span>
                        <span class="badge text-bg-warning rounded-pill">{{ count($table) }}</span>
                    </button>
                </h2>
                <div class="collapse show" id="checks-table-body" wire:ignore.self>
                <div class="table-responsive position-relative" x-data="checksTable" wire:key="checks-table-{{ \Illuminate\Support\Str::random(8) }}">
                    <table class="table table-sm table-striped table-hover align-middle mb-0 small">
                        <thead>
                            <tr>
                                @foreach (['num' => 'Αριθμός πρωτοκόλλου', 'date' => 'Ημ/νία', 'subject' => 'Θέμα'] as $col => $label)
                                    <th scope="col" @class(["ps-3" => $loop->first]) :aria-sort="ariaSort('{{ $col }}')">
                                        <button type="button" class="btn btn-link btn-sm p-0 text-reset fw-semibold text-decoration-none text-nowrap" data-sort="{{ $col }}" @click="sort('{{ $col }}')">{{ $label }}<span x-text="arrow('{{ $col }}')">{{ $col === 'num' ? ' ▲' : '' }}</span></button>
                                    </th>
                                @endforeach
                                @foreach ($tableRules as $key => $rule)
                                    <th scope="col" class="text-center checks-col-{{ $key }}" :aria-sort="ariaSort('{{ $key }}')">
                                        <button type="button" class="btn btn-link btn-sm p-0 text-reset fw-semibold text-decoration-none" data-sort="{{ $key }}" @click="sort('{{ $key }}')"
                                                title="{{ $rule->explanation() }}" {!! $tip !!}>{{ $rule->title() }}<span x-text="arrow('{{ $key }}')"></span></button>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody x-ref="body">
                            @foreach ($table as $row)
                                @php
                                    $href = $row['id'] ? url('/home/'.$row['id']) : null;
                                    $gap = $row['gap'];
                                @endphp
                                <tr class="checks-row" @if ($href) data-id="{{ $row['id'] }}" @else data-gap="{{ $row['ref'] }}" @endif
                                    data-num="{{ $row['etos'] * 1000000 + $row['num'] }}"
                                    data-date="{{ $row['date']?->format('Ymd') ?? 0 }}" data-subject="{{ $row['subject'] }}"
                                    @foreach ($tableRules as $key => $rule) data-{{ $key }}="{{ count($row['marks'][$key] ?? []) }}" @endforeach>
                                    @if ($gap)
                                        <td class="text-nowrap fw-semibold ps-3 checks-ref">{{ $row['ref'] }}</td>
                                        {{-- A14 (owner, 2026-12-18): the date only when certain (the protocols before and after share it) --}}
                                        <td class="text-nowrap text-body-secondary gap-date">@if ($gap['sure_date'] ?? null)<span title="Την ίδια ημερομηνία έχουν το πρωτόκολλο πριν και το πρωτόκολλο μετά">{{ $gap['sure_date']->format('d/m/Y') }}</span>@endif</td>
                                        <td class="text-body-secondary fst-italic">{{ $gap['from'] === $gap['to'] ? 'Λείπει από την αρίθμηση' : 'Λείπουν από την αρίθμηση' }}</td>
                                    @else
                                        <td class="text-nowrap fw-semibold ps-3"><a href="{{ $href }}" target="_blank" rel="noopener" class="checks-ref">{{ $row['ref'] }}</a></td>
                                        <td class="text-nowrap text-body-secondary">{{ $row['date']?->format('d/m/Y') }}</td>
                                        <td class="text-break">{{ $row['subject'] }}</td>
                                    @endif
                                    @foreach ($tableRules as $key => $rule)
                                        <td class="text-center checks-col-{{ $key }}" data-check="{{ $key }}">
                                            @if ($gap && $key === 'gaps' && $canCreate && $gap['year'] == $formYear)
                                                <a href="{{ url('/home') }}?num={{ $gap['from'] }}" target="_blank" rel="noopener"
                                                   class="btn btn-sm btn-outline-success rounded-pill text-nowrap py-0 checks-action">Καταχώριση με το {{ $gap['from'] }}</a>
                                            @elseif ($gap && $key === 'gaps')
                                                <i class="bi bi-check-lg checks-mark text-warning-emphasis" aria-hidden="true"></i><span class="visually-hidden">{{ $rule->title() }}</span>
                                            @elseif ($row['marks'][$key] ?? null)
                                                <a href="{{ $href }}" target="_blank" rel="noopener" class="checks-mark text-warning-emphasis"
                                                   title="{{ implode("\n", $row['marks'][$key]) }}" {!! $tip !!}><i class="bi bi-check-lg" aria-hidden="true"></i><span class="visually-hidden">{{ $rule->title() }}</span></a>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                </div>
            </section>
        @endif

        @foreach ($results as $key => ['rule' => $rule, 'findings' => $findings])
            <section class="card shadow-sm mb-3 checks-rule" id="check-{{ $key }}" data-check="{{ $key }}" data-count="{{ count($findings) }}" wire:key="check-{{ $key }}">
                <h2 class="card-header h6 mb-0 p-0">
                    <button type="button" class="btn w-100 d-flex align-items-center gap-2 text-start fw-semibold checks-toggle collapsed" wire:ignore.self
                            data-bs-toggle="collapse" data-bs-target="#check-{{ $key }}-body" aria-expanded="false" aria-controls="check-{{ $key }}-body">
                        <i class="bi bi-chevron-down checks-chevron" aria-hidden="true"></i><span class="me-auto checks-title">{{ $rule->title() }}</span>
                        @if ($findings)
                            <span class="badge text-bg-warning rounded-pill">{{ count($findings) }}</span>
                        @else
                            <span class="badge text-bg-success rounded-pill"><i class="bi bi-check-lg" aria-hidden="true"></i> κανένα</span>
                        @endif
                    </button>
                </h2>
                <div class="collapse" id="check-{{ $key }}-body" wire:ignore.self>
                <div class="card-body py-2 small text-body-secondary">{{ $rule->explanation() }}</div>
                @if ($findings)
                    <ul class="list-group list-group-flush">
                        @foreach ($findings as $i => $f)
                            <li class="list-group-item d-flex flex-wrap align-items-center gap-2 checks-finding" wire:key="f-{{ $key }}-{{ $i }}">
                                <span class="fw-semibold text-nowrap checks-ref">
                                    @if ($f->protocolId)<a href="{{ url('/home/'.$f->protocolId) }}">{{ $f->ref }}</a>@else{{ $f->ref }}@endif
                                </span>
                                @if ($f->date)<span class="text-body-secondary text-nowrap">{{ $f->date->format('d/m/Y') }}</span>@endif
                                <span class="checks-message">{{ $f->message }}</span>
                                @if ($f->subject)<span class="text-body-secondary text-truncate checks-subject" style="max-width: 40rem">{{ $f->subject }}</span>@endif
                                @if ($key === 'gaps' && $canCreate && ($f->meta['year'] ?? null) == $formYear)
                                    <a href="{{ url('/home') }}?num={{ $f->meta['from'] }}" class="btn btn-sm btn-outline-success rounded-pill ms-auto checks-action">
                                        Καταχώριση με το {{ $f->meta['from'] }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                </div>
            </section>
        @endforeach
    @endif
    </div>

    {{-- A15 (owner, 2026-12-22): what the night's look at the files found (App\Services\Attachments\FileChecks), of all years --}}
    <section class="card shadow-sm mb-3" id="check-files" data-count="{{ count($files) }}">
        <h2 class="card-header h6 mb-0 d-flex align-items-center gap-2">
            <span class="me-auto">Αρχεία που λείπουν ή άλλαξαν στον δίσκο <span class="fw-normal text-body-secondary">(όλα τα έτη)</span></span>
            @if ($files)
                <span class="badge text-bg-danger rounded-pill">{{ count($files) }}</span>
            @elseif ($filesRun && ! $filesRun->unavailable && ! $filesRun->error)
                <span class="badge text-bg-success rounded-pill"><i class="bi bi-check-lg" aria-hidden="true"></i> κανένα</span>
            @endif
        </h2>
        <div class="card-body py-2 small text-body-secondary">
            @if (! $filesRun)
                Δεν έχει γίνει ακόμη έλεγχος. Γίνεται μόνος του μία φορά την ημέρα, εκτός του ωραρίου λειτουργίας.
            @elseif ($filesRun->unavailable)
                <span class="text-danger-emphasis">Στον έλεγχο της {{ $filesRun->started_at->format('d/m/Y H:i') }} ο φάκελος με τα συνημμένα δεν ήταν διαθέσιμος ή έλειπαν τα περισσότερα αρχεία. Ενημερώστε τον Διαχειριστή.</span>
            @elseif ($filesRun->error)
                <span class="text-danger-emphasis">Ο έλεγχος της {{ $filesRun->started_at->format('d/m/Y H:i') }} δεν ολοκληρώθηκε.</span>
            @else
                Τελευταίος έλεγχος: {{ $filesRun->started_at->format('d/m/Y H:i') }}. Κάθε μέρα ελέγχεται αν υπάρχουν όλα τα αρχεία και διαβάζεται
                ολόκληρο ένα μέρος τους, ώστε να διαβάζονται όλα περίπου μία φορά τον μήνα.
            @endif
            @if ($files)
                <div>Ένα αρχείο που χάθηκε ή άλλαξε υπάρχει στα πλήρη αντίγραφα ασφαλείας που έγιναν πριν από αυτό: ζητήστε το από τον Διαχειριστή.</div>
            @endif
            @if ($filesRun?->old_missing)
                <div id="check-files-old">{{ $filesRun->old_missing === 1 ? 'Ένα ακόμη αρχείο έλειπε' : 'Άλλα '.$filesRun->old_missing.' αρχεία έλειπαν' }} ήδη πριν από την πρώτη καταγραφή των αρχείων από τη νέα έκδοση και δεν {{ $filesRun->old_missing === 1 ? 'μετρά' : 'μετρούν' }} παραπάνω.</div>
            @endif
        </div>
        @if ($files)
            <ul class="list-group list-group-flush">
                @foreach ($files as $i => $f)
                    <li class="list-group-item d-flex flex-wrap align-items-center gap-2 checks-finding" wire:key="file-{{ $i }}">
                        <a href="{{ url('/home/'.$f->protocolId) }}" class="fw-semibold text-nowrap checks-ref">{{ $f->ref }}</a>
                        @if ($f->date)<span class="text-body-secondary text-nowrap">{{ $f->date->format('d/m/Y') }}</span>@endif
                        <span class="checks-message text-break">{{ $f->message }}</span>
                        @if ($f->subject)<span class="text-body-secondary text-truncate checks-subject" style="max-width: 40rem">{{ $f->subject }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
