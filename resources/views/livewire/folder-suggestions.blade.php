{{-- FS02: the suggested folder's learning (App\Livewire\FolderSuggestions; App\Services\Folders\Suggestions\FolderSuggester) --}}
{{-- R6n (owner, 2026-12-02): drawn in Ρυθμίσεις → «Προτεινόμενος φάκελος», under its settings --}}
<div class="folder-suggestions">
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
                    η ρύθμιση πιο πάνω λέει «Από κανόνες και από εκμάθηση».</p>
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
                    <x-date-input label-class="form-label small fw-semibold mb-1" name="from" id="suggest-from" label="Ημ/νία από" :value="$from" wire:model="from" help="" />
                </div>
                <div class="col-sm-6 col-lg-3">
                    <x-date-input label-class="form-label small fw-semibold mb-1" name="to" id="suggest-to" label="Ημ/νία έως" :value="$to" wire:model="to" help="" />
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

    {{-- FS04: the administrator's rules (if this, then that), tried in order before learning --}}
    <div class="card shadow-sm mb-3" id="suggest-rules">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h2 class="h6 mb-0">Κανόνες</h2>
                @if ($rule === null)
                    <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="rule-new" wire:click="newRule">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Νέος κανόνας</button>
                @endif
            </div>
            <p class="small text-body-secondary">Αν το θέμα, ο αποστολέας ή ένα όνομα αρχείου ταιριάζει με τις συνθήκες ενός κανόνα,
                προτείνεται ο φάκελός του. Οι κανόνες δοκιμάζονται με τη σειρά τους, πριν από την εκμάθηση: μετρά ο πρώτος που ταιριάζει.
                Πεζά-κεφαλαία, τόνοι και διπλά κενά δεν μετρούν (στην κανονική έκφραση μετρούν οι τόνοι).
                @if ($mode === '')<strong>Οι προτάσεις είναι ανενεργές</strong> (ρύθμιση πιο πάνω): οι κανόνες δεν εμφανίζονται ακόμη.@endif</p>

            @if ($rules->isEmpty())
                <p class="mb-0" id="rules-none">Κανένας κανόνας ακόμη.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" id="rules-table">
                        <thead><tr><th>#</th><th>Κανόνας</th><th>Αν</th><th>Φάκελος</th><th>Ενεργός</th><th class="text-end">Ενέργειες</th></tr></thead>
                        <tbody>
                            @foreach ($rules as $n => $row)
                                @php $r = $row['rule']; @endphp
                                <tr wire:key="rule-{{ $r->id }}" data-rule="{{ $r->id }}" @class(['text-body-secondary' => ! $r->active])>
                                    <td>{{ $n + 1 }}</td>
                                    <td class="fw-semibold">{{ $r->name }}</td>
                                    <td class="small">{{ implode($r->match === 'any' ? ' ή ' : ' και ', array_map([\App\Services\Folders\Suggestions\SuggestRules::class, 'describe'], (array) $r->conditions)) }}</td>
                                    <td class="text-nowrap">{{ $r->folder }}
                                        @if ($row['missing'])<span class="badge text-bg-warning rule-missing" title="Ο φάκελος δεν υπάρχει πια στη λίστα: ο κανόνας δεν προτείνει τίποτα">⚠ δεν υπάρχει</span>@endif
                                    </td>
                                    <td>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input rule-active" type="checkbox" role="switch" id="rule-active-{{ $r->id }}" @checked($r->active)
                                                   wire:click="toggleRule({{ $r->id }})" aria-label="Ενεργός κανόνας «{{ $r->name }}»">
                                        </div>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="moveRule({{ $r->id }}, -1)" @disabled($loop->first) title="Νωρίτερα" aria-label="Νωρίτερα">↑</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="moveRule({{ $r->id }}, 1)" @disabled($loop->last) title="Αργότερα" aria-label="Αργότερα">↓</button>
                                        <button type="button" class="btn btn-sm btn-outline-primary rule-edit" wire:click="editRule({{ $r->id }})">Αλλαγή</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger rule-delete" wire:click="deleteRule({{ $r->id }})"
                                                wire:confirm="Διαγραφή του κανόνα «{{ $r->name }}»;">Διαγραφή</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($rule !== null)
                <form wire:submit="saveRule" class="border rounded p-3 mt-3 bg-body-tertiary" id="rule-form" novalidate>
                    <h3 class="h6">{{ $rule['id'] === null ? 'Νέος κανόνας' : 'Αλλαγή κανόνα' }}</h3>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label for="rule-name" class="form-label small fw-semibold mb-1">Όνομα</label>
                            <input id="rule-name" class="form-control @error('rule.name') is-invalid @enderror" wire:model="rule.name" maxlength="100"
                                   placeholder="π.χ. Άδειες εκπαιδευτικών">
                            @error('rule.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 position-relative" x-data="folderPicker({ model: 'rule.folder', choices: [], live: false })" x-on:click.outside="close()">
                            <label for="rule-folder" class="form-label small fw-semibold mb-1">Τότε πρότεινε τον φάκελο</label>
                            <input id="rule-folder" class="form-control folder-input @error('rule.folder') is-invalid @enderror" autocomplete="off" data-combobox
                                   role="combobox" aria-autocomplete="list" aria-controls="rule-folder-list" :aria-expanded="open"
                                   :value="open ? query : label()" :placeholder="open ? (label() || 'Γράψτε κωδικό ή λέξη της περιγραφής') : '—'"
                                   x-on:focus="show()" x-on:click="show()" x-on:input="input($event)" x-on:keydown="key($event)"
                                   x-on:blur="setTimeout(() => { if (! $root.contains(document.activeElement)) close() }, 150)">
                            <ul class="list-group shadow folder-list" id="rule-folder-list" role="listbox" tabindex="-1" x-show="open" x-cloak>
                                <template x-for="(f, n) in items" :key="f[0]">
                                    <li class="list-group-item list-group-item-action py-1" role="option" :aria-selected="n === active"
                                        :class="{ active: n === active }" :data-folder-active="n === active ? '' : null" :title="f[1]"
                                        x-on:mousedown.prevent="choose(f)" x-on:mousemove="active = n">
                                        <span class="fw-semibold" x-html="mark(f[0])"></span>
                                        <span class="folder-describe" x-html="mark(f[1])"></span>
                                    </li>
                                </template>
                                <li class="list-group-item text-body-secondary py-1" x-show="! items.length">Κανένας φάκελος δεν ταιριάζει.</li>
                            </ul>
                            @error('rule.folder')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-2">
                        <span class="small fw-semibold me-2">Αν ισχύει</span>
                        @foreach (['all' => 'όλες οι συνθήκες', 'any' => 'μία από τις συνθήκες'] as $value => $label)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" id="rule-match-{{ $value }}" value="{{ $value }}" wire:model="rule.match">
                                <label class="form-check-label" for="rule-match-{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>

                    @foreach ($rule['conditions'] as $n => $c)
                        <div class="row g-2 mb-2 rule-condition" wire:key="condition-{{ $n }}">
                            <div class="col-sm-4 col-lg-3">
                                <select class="form-select" id="rule-field-{{ $n }}" wire:model="rule.conditions.{{ $n }}.field" aria-label="Πεδίο της συνθήκης {{ $n + 1 }}">
                                    @foreach (\App\Services\Folders\Suggestions\SuggestRules::FIELDS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-sm-4 col-lg-3">
                                <select class="form-select" id="rule-op-{{ $n }}" wire:model="rule.conditions.{{ $n }}.op" aria-label="Έλεγχος της συνθήκης {{ $n + 1 }}">
                                    @foreach (\App\Services\Folders\Suggestions\SuggestRules::OPS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col">
                                <input class="form-control @error('rule.conditions.'.$n.'.value') is-invalid @enderror" id="rule-value-{{ $n }}"
                                       wire:model="rule.conditions.{{ $n }}.value" maxlength="{{ \App\Services\Folders\Suggestions\SuggestRules::MAX_VALUE }}"
                                       aria-label="Τιμή της συνθήκης {{ $n + 1 }}" placeholder="π.χ. άδεια">
                                @error('rule.conditions.'.$n.'.value')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-auto">
                                <button type="button" class="btn btn-outline-secondary" wire:click="removeCondition({{ $n }})" @disabled(count($rule['conditions']) === 1)
                                        title="Αφαίρεση συνθήκης" aria-label="Αφαίρεση της συνθήκης {{ $n + 1 }}">✕</button>
                            </div>
                        </div>
                    @endforeach
                    @error('rule.conditions')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    @if (count($rule['conditions']) < \App\Services\Folders\Suggestions\SuggestRules::MAX_CONDITIONS)
                        <button type="button" class="btn btn-sm btn-link px-0 mb-2" id="rule-add-condition" wire:click="addCondition">+ Συνθήκη</button>
                    @endif
                    <p class="small text-body-secondary mb-2">Κανονική έκφραση: όπως στο PHP, χωρίς οριοθέτες, π.χ. <code>^(αίτηση|δήλωση)\b</code>·
                        πεζά-κεφαλαία δεν μετρούν. Ελέγχεται με την αποθήκευση.</p>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="rule-active" wire:model="rule.active">
                        <label class="form-check-label" for="rule-active">Ενεργός</label>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary" id="rule-save">Αποθήκευση</button>
                        <button type="button" class="btn btn-outline-primary" id="rule-try" wire:click="tryRule">
                            <i class="bi bi-search me-1" aria-hidden="true"></i>Δοκιμή</button>
                        <button type="button" class="btn btn-outline-secondary" id="rule-cancel" wire:click="cancelRule">Άκυρο</button>
                    </div>

                    @if ($tried !== null)
                        <div class="mt-3" id="rule-tried">
                            <p class="mb-1">Από τα τελευταία {{ number_format($tried['of'], 0, ',', '.') }} πρωτόκολλα ταιριάζει με
                                <strong>{{ number_format($tried['matched'], 0, ',', '.') }}</strong>@if ($tried['matched'])
                                (ήδη στον φάκελο του κανόνα: {{ number_format($tried['same'], 0, ',', '.') }})@endif.</p>
                            @if ($tried['shown'])
                                <ul class="list-unstyled small mb-0">
                                    @foreach ($tried['shown'] as $t)
                                        <li>@if ($t['agrees'])<span class="text-success" title="Έχει τον φάκελο του κανόνα">✔</span>@else<span class="text-warning" title="Έχει άλλον φάκελο">≠</span>@endif
                                            <a href="{{ url('/home/'.$t['id']) }}" target="_blank">{{ $t['label'] }}</a>
                                            {{ \Illuminate\Support\Str::limit($t['thema'], 90) }} · {{ $t['fakelos'] !== '' ? $t['fakelos'] : 'χωρίς φάκελο' }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif
                </form>
            @endif
        </div>
    </div>
    {{-- FS04: the folders, for the rule form's folder picker (R1f); R6n: inside the component, the page is Ρυθμίσεις --}}
    <script type="application/json" id="suggest-folders">@json(\App\Support\Suggestions::folders(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
</div>
