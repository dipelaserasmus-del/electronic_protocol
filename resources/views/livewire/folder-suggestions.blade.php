{{-- FS02: the suggested folder's learning (App\Livewire\FolderSuggestions; App\Services\Folders\Suggestions\FolderSuggester) --}}
<div class="folder-suggestions">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Προτεινόμενος φάκελος</h1>
        <x-page-preferences />   {{-- R3l --}}
    </div>
    <p class="text-body-secondary small mb-3">
        Κατά την καταχώριση (στα Εισερχόμενα και στη φόρμα) εμφανίζεται κάτω από το πεδίο Φάκελος ένας προτεινόμενος φάκελος,
        από τους κανόνες του διαχειριστή ή από όσα έμαθε η εφαρμογή από τα υπάρχοντα πρωτόκολλα: τις λέξεις του θέματος, τα ονόματα
        των συνημμένων και τον αποστολέα. Η εκμάθηση τρέχει μόνο όταν τη ζητήσετε εδώ.
    </p>

    <div class="card shadow-sm mb-3" id="suggest-state">
        <div class="card-body">
            <h2 class="h6">Κατάσταση</h2>
            <ul class="list-unstyled mb-2">
                <li>Προτάσεις:
                    <strong>{{ ['' => 'Ανενεργές', 'rules' => 'Μόνο από κανόνες', 'learn' => 'Από κανόνες και από εκμάθηση'][$mode] }}</strong>
                    @if ($mode === 'learn')
                        · ελάχιστη βεβαιότητα {{ $minConfidence }}% · εκμάθηση σε κάθε καταχώριση: {{ $onSave ? 'ναι' : 'όχι' }}
                    @endif
                    · <a href="{{ url('/settings?setting=folderSuggestMode') }}">Ρυθμίσεις</a>
                </li>
                <li id="suggest-learned">Τελευταία εκμάθηση:
                    @if ($learned)
                        <strong>{{ \Carbon\Carbon::parse($learned['at'])->format('d/m/Y H:i') }}</strong>@if ($learned['by'] !== '') ({{ $learned['by'] }})@endif
                        @php
                            $range = trim(($learned['from'] ? 'από '.\Carbon\Carbon::parse($learned['from'])->format('d/m/Y') : '')
                                .($learned['to'] ? ' έως '.\Carbon\Carbon::parse($learned['to'])->format('d/m/Y') : ''));
                        @endphp
                        · περίοδος: {{ $range === '' ? 'όλα τα έτη' : $range }} ·
                        {{ number_format($learned['protocols'], 0, ',', '.') }} πρωτόκολλα,
                        {{ number_format($learned['folders'], 0, ',', '.') }} φάκελοι,
                        {{ number_format($learned['words'], 0, ',', '.') }} λέξεις,
                        σε {{ number_format($learned['seconds'], 2, ',', '.') }} δευτ.
                    @else
                        <strong>καμία ακόμη</strong>: πατήστε «Εκμάθηση τώρα».
                    @endif
                </li>
                {{-- FS03: counted when a new protocol is saved with a suggestion shown --}}
                <li id="suggest-acceptance">Αποδοχή:
                    @if ($ever['shown'] === 0)
                        <strong>καμία πρόταση ακόμη</strong> σε καταχώριση.
                    @else
                        @foreach (['τελευταίες '.\App\Livewire\FolderSuggestions::RECENT_DAYS.' ημέρες' => $recent, 'συνολικά' => $ever] as $when => $a)
                            {{ $when }}: <strong>{{ $a['shown'] ? round(100 * $a['taken'] / $a['shown']) : 0 }}%</strong>
                            ({{ number_format($a['taken'], 0, ',', '.') }} από {{ number_format($a['shown'], 0, ',', '.') }} καταχωρίσεις με πρόταση πήραν τον
                            προτεινόμενο φάκελο, {{ number_format($a['other'], 0, ',', '.') }} άλλον)@if (! $loop->last) ·@endif
                        @endforeach
                    @endif
                </li>
            </ul>
            @if ($mode !== 'learn')
                <p class="small text-body-secondary mb-0">Η εκμάθηση γίνεται και με τις προτάσεις κλειστές· οι προτάσεις της εμφανίζονται όταν
                    οι Ρυθμίσεις λένε «Από κανόνες και από εκμάθηση».</p>
            @endif
        </div>
    </div>

    <form wire:submit="learn" class="card card-body shadow-sm mb-3" id="suggest-learn">
        <h2 class="h6">Εκμάθηση</h2>
        <p class="small text-body-secondary">Από ποια πρωτόκολλα να μάθει η εφαρμογή (μόνο όσα έχουν φάκελο). Ό,τι είχε μάθει πριν αντικαθίσταται.</p>
        <div class="mb-2">
            @foreach (['days' => 'Τελευταίες '.\App\Services\Folders\Suggestions\FolderSuggester::DEFAULT_DAYS.' ημέρες', 'all' => 'Όλα τα έτη', 'range' => 'Από – έως'] as $value => $label)
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" id="suggest-period-{{ $value }}" value="{{ $value }}" wire:model.live="period">
                    <label class="form-check-label" for="suggest-period-{{ $value }}">{{ $label }}</label>
                </div>
            @endforeach
        </div>
        {{-- the button on the dates' line, at their top: a message under a date (shown or hidden when the field is left)
             never moves it from under the mouse --}}
        <div class="row g-2 align-items-start">
            @if ($period === 'range')
                <div class="col-sm-6 col-lg-3">
                    <x-date-input name="from" id="suggest-from" label="Ημ/νία από" :value="$from" wire:model="from" help="" />
                </div>
                <div class="col-sm-6 col-lg-3">
                    <x-date-input name="to" id="suggest-to" label="Ημ/νία έως" :value="$to" wire:model="to" help="" />
                </div>
            @endif
            <div class="col-12 col-lg-auto d-flex flex-wrap align-items-center gap-2 @if ($period === 'range') suggest-range-button @endif">
                <button type="submit" class="btn btn-primary" id="suggest-learn-now" wire:loading.attr="disabled" wire:target="learn">
                    <i class="bi bi-lightbulb me-1" aria-hidden="true"></i>Εκμάθηση τώρα</button>
                <span class="text-body-secondary small" wire:loading wire:target="learn">
                    <span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Εκμάθηση σε εξέλιξη…</span>
            </div>
        </div>
        @if ($done)
            <x-notice type="success" id="suggest-done" class="mt-3 mb-0">{{ $done }}</x-notice>
        @endif
    </form>
</div>
