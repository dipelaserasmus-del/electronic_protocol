{{-- R1b: the protocol form. Rules and saving: App\Livewire\ProtocolForm → App\Services\Protocols\ProtocolWriter. --}}
@php
    $mayCreate = auth()->user()?->can('create', \App\Models\Protocol::class);   // R1j: readers get no copy as new
    $tone = ['new' => 'primary', 'edit' => 'success', 'readonly' => 'secondary', 'admin' => 'danger'][$access->tone] ?? 'primary';
    $e = fn (string $f) => $errors->first($f) ?: null;
    // R1i: a collapsed section opens by itself when one of its fields has an error
    $sectionFields = ['general' => ['fakelos', 'thema', 'sxetiko', 'keywords', 'paratiriseis'],
        'incoming' => ['in_num', 'in_date', 'in_topos_ekdosis', 'in_paraliptis', 'in_arxi_ekdosis', 'in_perilipsi'],
        'done' => ['diekp_date'], 'outgoing' => ['out_to', 'out_date', 'out_perilipsi'], 'attachments' => ['picked', 'uploads', 'ada', 'keep'],
        'assign' => ['diekperaiosi', 'diekp_eos'], 'receipt' => ['receipt_email', 'reply_to_email']];
    // Codex review on #222: also «Γενικά» with the folder warning (R1t), which is not an error
    $open = fn (string $id) => ! in_array($id, $layout['collapsed'], true)
        || ($id === 'general' && $noFolderWarning)
        || collect($sectionFields[$id] ?? [])->contains(fn ($f) => $errors->has($f) || $errors->has($f.'.*'));
@endphp
{{-- progress: upload in progress (0–100) or null; the save buttons wait for it (review of R1c) --}}
{{-- R1k: unsavedChanges (resources/modern/unsaved.js): red dot on Αποθήκευση, question before leaving --}}
<form wire:submit="save" class="protocol-form" id="protocol-form" novalidate
      x-data="unsavedChanges({ labels: @js(\App\Livewire\ProtocolForm::LABELS), users: @js($users->pluck('name', 'id')), enabled: @js($access->canSave) })"
      x-on:submit.capture="if (progress !== null) { $event.preventDefault(); $event.stopImmediatePropagation() }">
    <div class="card shadow-sm mb-3 border-{{ $tone }}">
        {{-- R1q (owner, 2026-11-27): ◀ Προηγούμενο / Επόμενο ▶ in the middle of the title line (saves a line of the page) --}}
        <div class="card-header bg-{{ $tone }}-subtle form-head">
            <h1 class="h4 mb-0 form-head-title">{{ $title }}</h1>
            @if ($protocol->exists)
                <div class="form-head-nav d-flex gap-2" data-pill-nav>
                    <x-pill :href="url('/goto/'.$protocol->etos.'/'.$protocol->protocolnum.'/b')" title="Προηγούμενο" data-action="previous">◀ Προηγούμενο</x-pill>
                    <x-pill :href="url('/goto/'.$protocol->etos.'/'.$protocol->protocolnum.'/f')" title="Επόμενο" data-action="next">Επόμενο ▶</x-pill>
                </div>
            @endif
            @if ($protocol->exists && ($lastEditor || $protocol->updated_at))
                @php
                    // Z34: without an entry in the history, the time and who registered it (not «who changed it»)
                    $changed = $lastEditor ? 'Τελευταία αλλαγή: '.$lastEditor.', '.$protocol->updated_at?->format('d/m/Y H:i')
                        : 'Τελευταία αλλαγή: '.$protocol->updated_at->format('d/m/Y H:i').($creator ? ' · Καταχώριση: '.$creator->name : '');
                @endphp
                @if ($historyPopover)
                    {{-- X03: Διαχειριστής and Υπεύθυνος Πρωτοκόλλου open the protocol's history below the line (loaded on demand) --}}
                    <div class="form-head-changed protocol-history" wire:key="protocol-history-{{ $protocol->id }}" data-protocol-history
                         data-history-url="{{ url('/protocol-history/'.$protocol->id) }}"
                         x-data="protocolHistory" x-on:keydown.escape.window="close(true)" x-on:click.outside="close()">
                        <button type="button" class="btn btn-link btn-sm p-0 text-body-secondary small protocol-history-trigger" x-ref="trigger"
                                x-on:click="toggle()" x-bind:aria-expanded="open" aria-controls="protocol-history-pop" aria-haspopup="dialog"
                                title="Ιστορικό του πρωτοκόλλου">{{ $changed }} <i class="bi bi-clock-history" aria-hidden="true"></i></button>
                        {{-- review of X03: wire:ignore, so a re-render of the form while it is open keeps the entries fetched into it.
                             X04: closed in the page itself (style), so it stays closed even before the scripts run or with an
                             old build; x-show opens it; it floats over the page and moves nothing --}}
                        <div id="protocol-history-pop" wire:ignore class="protocol-history-pop" role="dialog" aria-label="Ιστορικό του πρωτοκόλλου"
                             style="display: none" x-show="open" x-transition.opacity>
                            <div x-show="loading" class="protocol-history-line"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Φόρτωση…</div>
                            <div x-show="! loading" x-html="html"></div>
                        </div>
                    </div>
                @else
                    <small class="text-body-secondary form-head-changed">{{ $changed }}</small>
                @endif
            @endif
            <x-page-preferences :form="$layout['columns']" />   {{-- R3l: the page's own choices (⚙), at the right end of the title line; R1za: the sections' layout --}}
        </div>
        <div class="card-body">
            @if ($listEmailFile !== '')
                {{-- R7f: the e-mail dropped on the list, taken once the page is open (after unsavedChanges noted the empty
                     form, so the filled-in fields are changes not saved, as after a drop here) --}}
                <div hidden data-list-email x-init="setTimeout(() => $wire.takeListEmail())"></div>
            @endif
            @if ($emailNotice !== '' && ! $protocol->exists)
                {{-- R1r: what an e-mail file (.eml) filled in; nothing is saved until Αποθήκευση --}}
                <div class="alert alert-info d-flex align-items-start gap-2 py-2" role="status" id="email-filled">
                    <i class="bi bi-envelope-paper" aria-hidden="true"></i><span>{{ $emailNotice }}</span>
                </div>
            @endif
            @if ($yearBehind)
                {{-- R5zo: «Ενεργό έτος πρωτοκόλλησης» still last year: red when Αποθήκευση will be refused, amber otherwise --}}
                <div class="alert {{ $yearBehind['refused'] ? 'alert-danger' : 'alert-warning' }} d-flex align-items-start gap-2 py-2" role="alert" id="year-behind">
                    <i class="bi bi-calendar-x" aria-hidden="true"></i>
                    <div>
                        <strong>Το «Ενεργό έτος πρωτοκόλλησης» είναι {{ $yearBehind['active'] }}, ενώ σήμερα είναι {{ $yearBehind['now'] }}.</strong>
                        @if ($yearBehind['refused'])
                            Νέο πρωτόκολλο δεν καταχωρίζεται μέχρι να αλλάξει.
                        @else
                            Το νέο πρωτόκολλο θα καταχωριστεί στο {{ $yearBehind['active'] }}, με τον επόμενο αριθμό του {{ $yearBehind['active'] }}.
                        @endif
                        @if ($yearBehind['admin'])
                            Αλλάξτε το στις <a href="{{ url('/settings?setting=yearInUse') }}" class="alert-link">Ρυθμίσεις → Αρίθμηση και έλεγχοι</a>:
                            {{ $yearBehind['now'] }} (η αρίθμηση ξεκινά από το 1) ή κενό (ο αριθμός συνεχίζει).
                        @else
                            Ενημερώστε τον διαχειριστή.
                        @endif
                    </div>
                </div>
            @endif
            {{-- number, year, date: TAB from the number goes straight to the date (owner). R1g (owner, 2026-11-18): the number is
                 the most important piece of information, so it is large, in the middle; the year small next to it. --}}
            <div class="number-head">
                {{-- R1q (owner, 2026-11-27): the rarely used actions stacked at the right: Αντιγραφή ως νέο, Απόδειξη, (X02: Ιστορικό, administrators) Διαγραφή
                     (no «Σύνδεσμος»: the owner does not need it; /protocol/N/YYYY still opens a protocol). First in the page's
                     order, so that TAB goes Έτος → number → date → the first section's fields without passing them. --}}
                @if ($protocol->exists)
                    <div class="number-head-actions d-flex flex-column align-items-stretch gap-2" data-form-actions>
                        @if ($mayCreate)   {{-- a copy is a new protocol: not for readers, who only view --}}
                            <x-pill :href="url('/home/'.$protocol->id.'/1')" data-action="copy" title="Νέο πρωτόκολλο με το περιεχόμενο αυτού">
                                <i class="bi bi-copy me-1" aria-hidden="true"></i>Αντιγραφή ως νέο</x-pill>
                        @endif
                        @if (\App\Support\Roles::writes(auth()->user()))   {{-- Z34: the receipt's route is for writers (PrintController), not readers --}}
                            <x-pill :href="url('/receipt/'.$protocol->id)" target="_blank" data-action="receipt" title="Απόδειξη παραλαβής, σε νέα καρτέλα">
                                <i class="bi bi-receipt me-1" aria-hidden="true"></i>Απόδειξη</x-pill>
                        @endif
                        @if (\App\Livewire\AuditHistory::allowed(auth()->user()))   {{-- X02: administrators --}}
                            <x-pill :href="url('/history').'?protocol='.urlencode($protocol->protocolnum.'/'.$protocol->etos)" data-action="history"
                                    title="Ποιος άλλαξε τι σε αυτό το πρωτόκολλο και πότε">
                                <i class="bi bi-clock-history me-1" aria-hidden="true"></i>Ιστορικό</x-pill>
                        @endif
                        @if ($access->canDelete)
                            <x-pill variant="danger" wire:click="deleteProtocol" data-action="delete"
                                    data-confirm="Να μεταφερθεί στον κάδο το πρωτόκολλο {{ $protocol->protocolnum }}/{{ $protocol->etos }} με τα συνημμένα του; Ο αριθμός του γίνεται πάλι ελεύθερος.">
                                <i class="bi bi-trash me-1" aria-hidden="true"></i>Διαγραφή</x-pill>
                        @endif
                    </div>
                @endif
                <div class="number-head-year">
                    <label for="f-etos" class="form-label small text-body-secondary mb-1">Έτος</label>
                    <input id="f-etos" class="form-control form-control-sm text-center @if ($e('etos')) is-invalid @endif" inputmode="numeric"
                           value="{{ $form['etos'] }}" wire:model.live.debounce.400ms="form.etos" @disabled(! $access->number)>{{-- R1q: in the TAB order, before the number --}}
                    @if ($e('etos'))<div class="invalid-feedback">{{ $e('etos') }}</div>@endif
                </div>
                <div class="number-head-number text-center">
                    <label for="f-protocolnum" class="form-label small fw-semibold mb-1">Αριθμός πρωτοκόλλου</label>
                    @if ($access->number)
                        <input id="f-protocolnum" class="form-control text-center fw-bold protocol-number @if ($e('protocolnum') || in_array($numberStatus[0] ?? '', ['taken', 'invalid', 'too-large', 'detached'], true)) is-invalid @elseif (in_array($numberStatus[0] ?? '', ['free', 'quiet'], true)) is-valid @elseif (($numberStatus[0] ?? '') === 'ahead') border-warning @endif"
                               inputmode="numeric" autocomplete="off" value="{{ $form['protocolnum'] }}" wire:model.live.debounce.400ms="form.protocolnum"
                               @if ($nextNumber) placeholder="{{ $nextNumber }}" @endif autofocus>
                        {{-- said only when the user changes the number (or it is a problem) --}}
                        <div class="small mt-1" id="number-status" aria-live="polite">
                            @switch($numberStatus[0] ?? null)
                                @case('auto')
                                    <span class="text-body-secondary">Κενό: ο επόμενος ελεύθερος κατά την αποθήκευση ({{ $nextNumber }}).</span>
                                    @break
                                @case('free')
                                    <span class="text-success">✔ Ελεύθερος</span>
                                    @break
                                @case('ahead')
                                    {{-- R5zn: free, but above the next number: a warning, it can be saved --}}
                                    <span class="text-success">✔ Ελεύθερος</span>
                                    <div class="text-warning-emphasis mt-1" id="number-ahead" role="status">
                                        <i class="bi bi-exclamation-triangle-fill text-warning" aria-hidden="true"></i>
                                        Μεγαλύτερος από τον επόμενο ({{ $numberStatus[1]['next'] }}):
                                        @if ($numberStatus[1]['empty'] === 1)
                                            θα μείνει κενός ο {{ $numberStatus[1]['next'] }}
                                        @else
                                            θα μείνουν κενοί οι {{ $numberStatus[1]['next'] }}–{{ $numberStatus[1]['typed'] - 1 }} ({{ $numberStatus[1]['empty'] }} αριθμοί)
                                        @endif
                                        και η αυτόματη αρίθμηση θα συνεχίσει από το {{ $numberStatus[1]['typed'] + 1 }}. Ελέγξτε ότι γράφτηκε σωστά.
                                    </div>
                                    @break
                                @case('invalid')
                                    <span class="text-danger">Γράψτε θετικό ακέραιο αριθμό.</span>
                                    @break
                                @case('too-large')
                                    <span class="text-danger">{{ \App\Services\Protocols\ProtocolWriter::tooLargeMessage() }}</span>
                                    @break
                                @case('detached')
                                    {{-- AR01c --}}
                                    <span class="text-danger" id="number-detached">✖ Το έτος {{ (int) $form['etos'] }} είναι στο αρχείο ΑΡΙΑΔΝΗ (κλειδωμένο): δεν καταχωρίζονται πρωτόκολλα σε αυτό.</span>
                                    @break
                                @case('taken')
                                    <span class="text-danger">✖ Δεσμευμένος από το
                                        <a href="{{ url('/home/'.$numberStatus[1]->id) }}" target="_blank">{{ $numberStatus[1]->protocolnum }}/{{ $numberStatus[1]->etos }}</a></span>
                                    @break
                                @case('placeholder')
                                    <span class="text-warning-emphasis">Κρατημένος ως «ΕΛΕΥΘΕΡΟ»
                                        (<a href="{{ url('/home/'.$numberStatus[1]->id) }}" target="_blank">{{ $numberStatus[1]->protocolnum }}/{{ $numberStatus[1]->etos }}</a>)</span>
                                    <div class="form-check d-inline-block mt-1">
                                        <input class="form-check-input" type="checkbox" id="f-replace" wire:model="replacePlaceholder">
                                        <label class="form-check-label" for="f-replace">Το νέο πρωτόκολλο παίρνει τη θέση του</label>
                                    </div>
                                    @break
                            @endswitch
                        </div>
                    @else
                        <div class="form-control text-center fw-bold bg-body-secondary protocol-number" id="f-protocolnum">
                            {{ $protocol->exists ? $protocol->protocolnum : '—' }}
                        </div>
                        @unless ($protocol->exists)
                            <div class="small mt-1 text-body-secondary">Δίνεται κατά την αποθήκευση (επόμενος: {{ $nextNumber }}).</div>
                        @endunless
                    @endif
                    @if ($e('protocolnum'))<div class="text-danger small">{{ $e('protocolnum') }}</div>@endif
                    @if ($e('replace_placeholder'))<div class="text-danger small">{{ $e('replace_placeholder') }}</div>@endif
                </div>
                <div class="number-head-date">
                    <x-date-input label-class="form-label small fw-semibold mb-1" name="protocoldate" label="Ημερομηνία παραλαβής" :value="$form['protocoldate']"
                                  wire:model.live.change="form.protocoldate" id="f-protocoldate" :readonly="! $access->date"
                                  :help="$access->date ? null : 'Η σημερινή, όπως ορίζουν οι ρυθμίσεις.'" />
                    {{-- R2f: out of order with the numbers around it, or after today: a warning, it can be saved --}}
                    @if ($dateWarning)
                        <div class="small mt-1 text-warning-emphasis" id="date-warning" role="status">
                            <i class="bi bi-exclamation-triangle-fill text-warning" aria-hidden="true"></i> {{ $dateWarning }}</div>
                    @endif
                </div>
            </div>

            @if ($access->secondsLeft > 0)
                <x-notice type="info" class="mt-2 text-center">Μπορείτε να αλλάξετε το πρωτόκολλο για ακόμη {{ \App\Support\Duration::text($access->secondsLeft) }}.</x-notice>{{-- R1o --}}
            @endif

            {{-- R1j (owner, 2026-11-20): Αποθήκευση floats at the bottom right (below); Νέο and Λίστα are in the top bar.
                 R1q: Προηγούμενο / Επόμενο in the title line, the other actions at the right of the number; here only what
                 some users have (hidden when there is none) --}}
            <x-pill-actions class="mt-3 pill-actions-center">
                @if ($protocol->exists && $access->canAssign && ! $access->canSave)
                    <x-pill variant="primary" wire:click="assignOnly">Ανάθεση</x-pill>
                @endif
                @if ($canComplete && ! $protocol->diekp_date)
                    <x-pill variant="success" wire:click="markDone">Διεκπεραιώθηκε</x-pill>
                @endif
            </x-pill-actions>
        </div>
    </div>

    {{-- R1i (owner, 2026-11-18): each user arranges the sections: drag one by ⠿ to another place (two columns and a row
         below them), ▴/▾ collapses it. R1za (owner, 2026-12-08): Μία / Δύο στήλες and Επαναφορά διάταξης are under ⚙
         (x-page-preferences :form), no longer a row here. Saved with the account (UserPreferences). --}}
    <div class="form-sections {{ $layout['columns'] === 1 ? 'one-column' : 'two-columns' }}" id="form-sections">
        @foreach (\App\Support\UserPreferences::FORM_ZONES as $zone)
            <div class="form-zone form-zone-{{ $zone }}" data-zone="{{ $zone }}" wire:key="zone-{{ $zone }}"
                 wire:sort="moveSection" wire:sort:group="form-sections" wire:sort:group-id="{{ $zone }}">
                @foreach ($layout['zones'][$zone] as $sectionId)
                    <div class="form-section" data-section="{{ $sectionId }}" wire:key="section-{{ $sectionId }}" wire:sort:item="{{ $sectionId }}">
                    @switch($sectionId)
                        @case('general')
            <fieldset class="card shadow-sm mb-3" @disabled(! $access->head)>
                <legend class="card-header h6 mb-0 w-100 section-head"><x-form.section-head id="general" :open="$open('general')">Γενικά</x-form.section-head></legend>
                <div class="card-body" @unless ($open('general')) hidden @endunless>
                    {{-- R1f: folder picker — typing filters by code and description (no case/accents); ↑ ↓ Enter/Tab or a click.
                         R1q: its list is not in the TAB order (a list that scrolls is, by default: TAB went into it and was lost) --}}
                    <div class="mb-2 position-relative" x-data="folderPicker" x-on:click.outside="close()">
                        <label for="f-fakelos" class="form-label small fw-semibold mb-1">Φάκελος</label>
                        <input id="f-fakelos" class="form-control folder-input @if ($e('fakelos')) is-invalid @endif" autocomplete="off" data-combobox
                               role="combobox" aria-autocomplete="list" aria-controls="folder-list" :aria-expanded="open"
                               :value="open ? query : label()" :placeholder="open ? (label() || 'Γράψτε κωδικό ή λέξη της περιγραφής') : '—'"
                               x-on:focus="show()" x-on:click="show()" x-on:input="input($event)" x-on:keydown="key($event)"
                               x-on:blur="setTimeout(() => { if (! $root.contains(document.activeElement)) close() }, 150)">
                        <ul class="list-group shadow folder-list" id="folder-list" role="listbox" tabindex="-1" x-show="open" x-cloak>
                            <template x-for="(f, n) in items" :key="f[0]">
                                <li class="list-group-item list-group-item-action py-1" role="option" :aria-selected="n === active"
                                    :class="{ active: n === active }" :data-folder-active="n === active ? '' : null" :title="f[1]"
                                    x-on:mousedown.prevent="choose(f)" x-on:mousemove="active = n">
                                    <span class="fw-semibold" x-html="f[0] === '' ? '—' : mark(f[0])"></span>
                                    <span class="folder-describe" x-html="mark(f[1])"></span>
                                </li>
                            </template>
                            <li class="list-group-item text-body-secondary py-1" x-show="! items.length">Κανένας φάκελος δεν ταιριάζει.</li>
                        </ul>
                        @if ($folder?->describe)
                            <div class="form-text folder-help" id="folder-help" title="{{ $folder->describe }}">{{ $folder->describe }}</div>
                        @endif
                        @if ($e('fakelos'))<div class="invalid-feedback">{{ $e('fakelos') }}</div>@endif
                        <x-folder-suggestion :suggestion="$folderSuggestion" model="form.fakelos" :current="$form['fakelos']" id="folder-suggestion" />
                        @if ($noFolderWarning)
                            {{-- R1t (owner, 2026-12-02): a new protocol is normally filed in a folder; R1u: asked when it has attachments --}}
                            <x-notice type="warning" class="mt-1" id="notice-no-folder" data-refused>
                                <div><strong>Δεν ορίσατε φάκελο.</strong> Το πρωτόκολλο έχει συνημμένα: κανονικά καταχωρίζεται σε φάκελο, όπου
                                    βρίσκεται και όπου αποθηκεύονται τα συνημμένα του@if ($folderSuggestion) (δείτε την πρόταση παραπάνω)@endif.
                                    Χωρίς φάκελο το πρωτόκολλο μένει σε αναμονή και φαίνεται με ⚠ στη λίστα, μέχρι να οριστεί.</div>
                                {{-- Codex review on #222: waits for an upload in progress, as «Αποθήκευση» does --}}
                                <button type="button" class="btn btn-sm btn-outline-secondary mt-1" wire:click="save(null, true)" id="save-without-folder"
                                        wire:loading.attr="disabled" wire:target="save,picked" x-bind:disabled="progress !== null">
                                    Καταχώριση χωρίς φάκελο</button>
                            </x-notice>
                        @endif
                        @if ($autoAssign)
                            <x-notice type="info" class="mt-1" id="notice-auto-assign">Με την αποθήκευση: {{ $autoAssign }}</x-notice>
                        @endif
                    </div>
                    {{-- R1t (owner, 2026-12-02): in a new protocol the subject is sent as it is typed, so the folder suggestion under
                         «Φάκελος» follows it until a folder is chosen --}}
                    <x-form.text name="thema" :value="$form['thema']" :live="$protocol->exists ? true : 'typing'" label="Θέμα" rows="2" :error="$e('thema')" :placeholder="$suggestedSubject">
                        @if ($suggestedSubject)
                            <div class="form-text" id="subject-from-file">Αν μείνει κενό, θέμα θα γίνει το όνομα του αρχείου. Κάντε κλικ στο πεδίο για να το αλλάξετε.</div>
                        @endif
                        @if ($sameSubject)
                            <x-notice type="warning" class="mt-1" id="notice-thema">Υπάρχει ήδη πρωτόκολλο με το ίδιο θέμα:
                                @foreach ($sameSubject as $p)<a href="{{ url('/home/'.$p->id) }}" target="_blank">{{ $p->protocolnum }}/{{ $p->etos }}</a>@if (! $loop->last), @endif @endforeach
                            </x-notice>
                        @endif
                    </x-form.text>
                    <div class="row g-2">
                        {{-- R1e/R1f: related numbers as tags. Enter, a comma or leaving the box adds what was typed (a bare
                             number gets the year); a click on a tag's text edits it; ✕ or Backspace in the empty box removes.
                             Green ✔ = the protocol exists (↗ opens it in a new tab), orange ⚠ = no such protocol. --}}
                        <div class="col-md-6 mb-2" x-data="tagBox('sxetiko')">
                            <label for="f-sxetiko" class="form-label small fw-semibold mb-1">Σχετικοί αριθμοί</label>
                            <div class="form-control d-flex flex-wrap align-items-center gap-1 tag-box @if ($e('sxetiko')) is-invalid @endif" id="related-box"
                                 x-on:click.self="$el.querySelector('#f-sxetiko')?.focus()">
                                @foreach ($related as $i => $r)
                                    @php
                                        $title = match (true) {
                                            $r['detached'] ?? false => 'Στο αρχείο ΑΡΙΑΔΝΗ (το έτος αποσπάστηκε)',   // AR01c
                                            $r['protocol'] !== null => $r['protocol']->thema,
                                            $r['exists'] => 'Υπάρχει πρωτόκολλο με αυτόν τον αριθμό',
                                            (bool) preg_match('~^\d+/\d{4}$~', $r['text']) => 'Δεν υπάρχει πρωτόκολλο '.$r['text'],
                                            default => 'Δεν είναι αριθμός πρωτοκόλλου (π.χ. 12/2026)',
                                        };
                                    @endphp
                                    <span class="badge rounded-pill border d-inline-flex align-items-center gap-1 tag-pill related-pill {{ ($r['detached'] ?? false) ? 'tag-archive text-bg-light' : ($r['exists'] ? 'tag-ok' : 'tag-missing') }}"
                                          wire:key="rel-{{ $i }}-{{ $r['text'] }}" data-tag="{{ $r['text'] }}" title="{{ $title }}">
                                        <span class="d-inline-flex align-items-center gap-1" x-show="editing !== {{ $i }}">
                                            @if ($r['detached'] ?? false)<i class="bi bi-archive tag-icon" aria-hidden="true"></i>@elseif ($r['exists'])<x-icon name="check" class="tag-icon" />@else<x-icon name="warning" class="tag-icon" />@endif
                                            <button type="button" class="tag-text" x-on:click="edit({{ $i }})" aria-label="Αλλαγή {{ $r['text'] }}">{{ $r['text'] }}</button>
                                            @if (($r['detached'] ?? false) && $r['ariadne'])
                                                {{-- AR01c: the year is in ΑΡΙΑΔΝΗ --}}
                                                <a href="{{ $r['ariadne'] }}" target="_blank" rel="noopener" class="tag-open text-reset text-decoration-none related-ariadne"
                                                   aria-label="Άνοιγμα του {{ $r['text'] }} στην ΑΡΙΑΔΝΗ">↗</a>
                                            @endif
                                            @if ($r['protocol'])
                                                <a href="{{ url('/home/'.$r['protocol']->id) }}" target="_blank" class="tag-open text-reset text-decoration-none"
                                                   aria-label="Άνοιγμα του {{ $r['text'] }} σε νέα καρτέλα">↗</a>
                                            @endif
                                            <button type="button" class="btn-close" style="font-size: .55em" x-on:click="pending($wire.removeTag('sxetiko', {{ $i }}), '')"
                                                    aria-label="Αφαίρεση {{ $r['text'] }}"></button>
                                        </span>
                                        <input class="tag-edit" data-edit="{{ $i }}" x-show="editing === {{ $i }}" x-cloak autocomplete="off" aria-label="Αλλαγή {{ $r['text'] }}"
                                               x-on:keydown="key($event, {{ $i }})" x-on:blur="left($event, {{ $i }})">
                                    </span>
                                @endforeach
                                <input id="f-sxetiko" class="border-0 flex-grow-1 p-0 bg-transparent tag-input" autocomplete="off"
                                       placeholder="{{ $related ? '' : 'π.χ. 12/2026' }}" aria-describedby="sxetiko-help"
                                       x-on:keydown="key($event)" x-on:input="typed($event)" x-on:blur="left($event)">
                            </div>
                            @if ($e('sxetiko'))<div class="invalid-feedback d-block">{{ $e('sxetiko') }}</div>@endif
                            {{-- R1zb (owner, 2026-12-09): a copy offers the original's number, as the keywords are offered --}}
                            @if ($suggestedRelated)
                                <div class="d-flex flex-wrap align-items-center gap-1 mt-1 related-suggestions" id="related-suggestions">
                                    <small class="text-body-secondary me-1">Πρόταση από το αρχικό πρωτόκολλο:</small>
                                    <button type="button" class="btn btn-sm rounded-pill py-0 btn-outline-primary"
                                            wire:click="addTag('sxetiko', @js($suggestedRelated))" data-suggest="{{ $suggestedRelated }}"
                                            title="Ο αριθμός του πρωτοκόλλου από το οποίο έγινε η αντιγραφή">+ {{ $suggestedRelated }}</button>
                                </div>
                            @endif
                            <div class="form-text" id="sxetiko-help">Αριθμός (π.χ. 12/2026 ή 12) και Enter ή κόμμα. Κλικ σε ετικέτα για αλλαγή.</div>
                        </div>
                        {{-- R1f: keywords as tags, with suggestions from the keywords already used (most used first) --}}
                        <div class="col-md-6 mb-2" x-data="tagBox('keywords', true)">
                            <label for="f-keywords" class="form-label small fw-semibold mb-1">Λέξεις κλειδιά</label>
                            <div class="position-relative">
                                <div class="form-control d-flex flex-wrap align-items-center gap-1 tag-box @if ($e('keywords')) is-invalid @endif" id="keywords-box"
                                     x-on:click.self="$el.querySelector('#f-keywords')?.focus()">
                                    @foreach ($keywords as $i => $k)
                                        <span class="badge rounded-pill border d-inline-flex align-items-center gap-1 tag-pill keyword-pill"
                                              wire:key="kw-{{ $i }}-{{ $k }}" data-tag="{{ $k }}">
                                            <span class="d-inline-flex align-items-center gap-1" x-show="editing !== {{ $i }}">
                                                <button type="button" class="tag-text" x-on:click="edit({{ $i }})" aria-label="Αλλαγή {{ $k }}">{{ $k }}</button>
                                                <button type="button" class="btn-close" style="font-size: .55em" x-on:click="pending($wire.removeTag('keywords', {{ $i }}), '')"
                                                        aria-label="Αφαίρεση {{ $k }}"></button>
                                            </span>
                                            <input class="tag-edit" data-edit="{{ $i }}" x-show="editing === {{ $i }}" x-cloak autocomplete="off" aria-label="Αλλαγή {{ $k }}"
                                                   x-on:keydown="key($event, {{ $i }})" x-on:input="typed($event, {{ $i }})" x-on:blur="left($event, {{ $i }})">
                                        </span>
                                    @endforeach
                                    <input id="f-keywords" class="border-0 flex-grow-1 p-0 bg-transparent tag-input" autocomplete="off"
                                           role="combobox" aria-autocomplete="list" aria-controls="keywords-suggest" :aria-expanded="items.length > 0"
                                           placeholder="{{ $keywords ? '' : 'π.χ. εκδρομή' }}" aria-describedby="keywords-help"
                                           x-on:keydown="key($event)" x-on:input="typed($event)" x-on:blur="left($event)">
                                </div>
                                <ul class="list-group shadow tag-suggest" id="keywords-suggest" role="listbox" tabindex="-1" x-show="items.length" x-cloak>
                                    <template x-for="(it, n) in items" :key="it[0]">
                                        <li class="list-group-item list-group-item-action py-1 d-flex justify-content-between gap-2" role="option"
                                            :class="{ active: n === active }" :aria-selected="n === active"
                                            x-on:mousedown.prevent="pick(it[0])" x-on:mousemove="active = n">
                                            <span x-html="mark(it[0])"></span>
                                            <small class="opacity-75" x-text="it[1] + (it[1] === 1 ? ' φορά' : ' φορές')"></small>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                            @if ($e('keywords'))<div class="invalid-feedback d-block">{{ $e('keywords') }}</div>@endif
                            {{-- R1p (owner, 2026-11-26): offered from the subject and the files' names, as in the inbox (R5d) --}}
                            @if ($suggestedKeywords)
                                <div class="d-flex flex-wrap align-items-center gap-1 mt-1 keyword-suggestions" id="keyword-suggestions">
                                    <small class="text-body-secondary me-1">Προτάσεις από το θέμα και τα συνημμένα:</small>
                                    @foreach ($suggestedKeywords as [$word, $inUse])
                                        <button type="button" class="btn btn-sm rounded-pill py-0 {{ $inUse ? 'btn-outline-primary' : 'btn-outline-secondary' }}"
                                                wire:click="addTag('keywords', @js($word))" data-suggest="{{ $word }}" wire:key="kws-{{ $word }}"
                                                title="{{ $inUse ? 'Λέξη κλειδί που ήδη χρησιμοποιείται' : 'Νέα λέξη κλειδί' }}">+ {{ $word }}</button>
                                    @endforeach
                                </div>
                            @endif
                            <div class="form-text" id="keywords-help">Enter ή κόμμα μετά από κάθε λέξη· ↑ ↓ για τις προτάσεις.</div>
                        </div>
                    </div>
                    <x-form.text name="paratiriseis" :value="$form['paratiriseis']" label="Παρατηρήσεις" rows="2" :error="$e('paratiriseis')" />
                </div>
            </fieldset>
                        @break
                        @case('incoming')
            <fieldset class="card shadow-sm mb-3 border-success-subtle" @disabled(! $access->in)>
                <legend class="card-header h6 mb-0 w-100 bg-success-subtle section-head"><x-form.section-head id="incoming" :open="$open('incoming')">Εισερχόμενο</x-form.section-head></legend>
                <div class="card-body" @unless ($open('incoming')) hidden @endunless>
                    <div class="row g-2">
                        <x-form.text class="col-md-5" name="in_num" :value="$form['in_num']" live label="Αριθμός εισερχομένου" :error="$e('in_num')" />
                        <div class="col-md-7 mb-2">
                            <x-date-input label-class="form-label small fw-semibold mb-1" name="in_date" label="Ημ/νία εισερχομένου" :value="$form['in_date']" id="f-in_date"
                                          wire:model.live.change="form.in_date" :readonly="! $access->in" help="" />
                        </div>
                    </div>
                    @if ($sameIncoming)
                        <x-notice type="warning" id="notice-in_num">Υπάρχει ήδη πρωτόκολλο με τον ίδιο αριθμό και ημερομηνία εισερχομένου:
                            @foreach ($sameIncoming as $p)<a href="{{ url('/home/'.$p->id) }}" target="_blank">{{ $p->protocolnum }}/{{ $p->etos }}</a>@if (! $loop->last), @endif @endforeach
                        </x-notice>
                    @endif
                    {{-- R1zc (owner): Αρχή έκδοσης first, then Τόπος έκδοσης and Παραλήπτης --}}
                    <x-form.text name="in_arxi_ekdosis" :value="$form['in_arxi_ekdosis']" live label="Αρχή έκδοσης" list="suggest-in_arxi_ekdosis" :error="$e('in_arxi_ekdosis')" />
                    <div class="row g-2">
                        <x-form.text class="col-md-6" name="in_topos_ekdosis" :value="$form['in_topos_ekdosis']" label="Τόπος έκδοσης" list="suggest-in_topos_ekdosis" :error="$e('in_topos_ekdosis')" />
                        <x-form.text class="col-md-6" name="in_paraliptis" :value="$form['in_paraliptis']" label="Παραλήπτης" list="suggest-in_paraliptis" :error="$e('in_paraliptis')" />
                    </div>
                    <x-form.text name="in_perilipsi" :value="$form['in_perilipsi']" label="Περίληψη" rows="2" :error="$e('in_perilipsi')" />
                </div>
            </fieldset>
                        @break
                        @case('done')
            <fieldset class="card shadow-sm mb-3" id="done-card">
                <legend class="card-header h6 mb-0 w-100 section-head"><x-form.section-head id="done" :open="$open('done')">Διεκπεραίωση</x-form.section-head></legend>
                <div class="card-body" @unless ($open('done')) hidden @endunless>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-7 mb-2">
                            <x-date-input label-class="form-label small fw-semibold mb-1" name="diekp_date" label="Διεκπεραιώθηκε την" :value="$form['diekp_date']" id="f-diekp_date"
                                          wire:model.live.change="form.diekp_date" :readonly="! $access->doneDate" help="" />
                            {{-- its error is shown by x-date-input itself (R1t: the line repeated here showed it twice); R1w: .live, so
                                 the note below follows the date at once (a bare .change waited for the next request) --}}
                            @if (! $e('diekp_date') && $doneNeedsFolder && $access->doneDate)
                                {{-- R1t: said before saving, so the refusal is no surprise --}}
                                <div class="form-text text-warning-emphasis" id="done-needs-folder">{{ \App\Services\Protocols\ProtocolWriter::DONE_NEEDS_FOLDER_SHORT }}</div>
                            @endif
                        </div>
                        @if ($form['diekp_eos'] !== '')
                            <div class="col-md-5 mb-2 small text-body-secondary" id="done-deadline">Προθεσμία: {{ $form['diekp_eos'] }}</div>
                        @endif
                    </div>
                </div>
            </fieldset>
                        @break
                        @case('outgoing')
            <fieldset class="card shadow-sm mb-3 border-info-subtle" @disabled(! $access->out)>
                <legend class="card-header h6 mb-0 w-100 bg-info-subtle section-head"><x-form.section-head id="outgoing" :open="$open('outgoing')">Εξερχόμενο</x-form.section-head></legend>
                <div class="card-body" @unless ($open('outgoing')) hidden @endunless>
                    <div class="row g-2">
                        <x-form.text class="col-md-6" name="out_to" :value="$form['out_to']" label="Απευθύνεται σε" list="suggest-out_to" :error="$e('out_to')" />
                        <div class="col-md-6 mb-2">
                            <x-date-input label-class="form-label small fw-semibold mb-1" name="out_date" label="Ημ/νία εξερχομένου" :value="$form['out_date']" id="f-out_date"
                                          wire:model.change="form.out_date" :readonly="! $access->out" help="" />
                        </div>
                    </div>
                    <x-form.text name="out_perilipsi" :value="$form['out_perilipsi']" label="Περίληψη" rows="2" :error="$e('out_perilipsi')" />
                </div>
            </fieldset>
                        @break
                        @case('attachments')
            {{-- attachments (R1c): open on new and copy, files can be dropped anywhere on the window --}}
            <section class="card shadow-sm mb-3" id="attachments" aria-labelledby="attachments-title"
                @if ($access->canSave)
                     {{-- R1e: Firefox on Linux (Wayland) may announce dragged files only as application/x-moz-file or
                          text/uri-list, or with no types until the drop; anything dragged in from outside the page counts,
                          and the drop uploads only when it really carries files --}}
                     {{-- Z17e: files go up one at a time (several together could pass nginx's limit as one request, and all
                          were refused); one over the limit is named here and not sent --}}
                     x-data="{ over: false, depth: 0, inside: false, tooLarge: [], waiting: 0, maxBytes: {{ (int) config('attachments.max_kb', 65536) * 1024 }},
                               async send(files) {
                                   this.tooLarge = files.filter(f => f.size > this.maxBytes).map(f => f.name);
                                   const ok = files.filter(f => f.size <= this.maxBytes);
                                   if (! ok.length) return;
                                   {{-- review of Z17e: batches of at most the limit together and at most 20 files (PHP's
                                        max_file_uploads: more were dropped silently); small files share a request (the upload
                                        throttle counts requests); refusals of every batch kept (newSelection) --}}
                                   const batches = []; let batch = [], size = 0;
                                   for (const f of ok) {
                                       if (batch.length && (size + f.size > this.maxBytes || batch.length >= 20)) { batches.push(batch); batch = []; size = 0; }
                                       batch.push(f); size += f.size;
                                   }
                                   batches.push(batch);
                                   const total = ok.reduce((n, f) => n + f.size, 0) || 1;
                                   let sent = 0;
                                   this.progress = 0;
                                   await this.$wire.newSelection();
                                   {{-- Z33 (C44): a batch the upload throttle refused (20 requests a minute; a large file goes
                                        up alone) is sent again when the server says it may (uploadWait), up to 5 times; the
                                        files of one it still refuses are named (uploadGaveUp). Any other failure: its message --}}
                                   for (const b of batches) {
                                       const bytes = b.reduce((n, f) => n + f.size, 0);
                                       for (let tries = 0; ; tries++) {
                                           const ok = await new Promise(done => this.$wire.uploadMultiple('picked', b, () => done(true), () => done(false),
                                               (p) => this.progress = Math.round((sent + bytes * p.detail.progress / 100) * 100 / total)));
                                           if (ok) break;
                                           const wait = await this.$wire.uploadWait();
                                           if (! wait) break;
                                           if (tries >= 5) { await this.$wire.uploadGaveUp(b.map(f => f.name)); break; }
                                           this.waiting = wait;
                                           await new Promise(r => setTimeout(r, wait * 1000 + 500));
                                           this.waiting = 0;
                                       }
                                       sent += bytes;
                                   }
                                   this.progress = null;
                               },
                               hasFiles(e) {
                                   if (this.inside) return false;
                                   const t = [...(e.dataTransfer?.types || [])];
                                   return t.length === 0 || t.includes('Files') || t.includes('application/x-moz-file') || t.includes('text/uri-list');
                               },
                               enter(e) { if (this.hasFiles(e)) { e.preventDefault(); this.depth++; this.over = true } },
                               hover(e) { if (this.hasFiles(e)) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; this.over = true } },
                               leave(e) { if (this.hasFiles(e)) { this.depth = Math.max(0, this.depth - 1); if (! this.depth) this.over = false } },
                               drop(e) {
                                   const fromOutside = this.hasFiles(e);
                                   this.inside = false;
                                   if (! fromOutside) return;
                                   e.preventDefault();
                                   this.depth = 0; this.over = false;
                                   const files = [...(e.dataTransfer?.files || [])];
                                   if (! files.length) return;
                                   this.send(files);
                               } }"
                     x-on:dragstart.window="inside = true" x-on:dragend.window="inside = false"
                     x-on:dragenter.window="enter($event)" x-on:dragover.window="hover($event)"
                     x-on:dragleave.window="leave($event)" x-on:drop.window="drop($event)"
                @endif>
                <h2 class="card-header h6 mb-0 section-head" id="attachments-title">
                    <x-form.section-head id="attachments" :open="$open('attachments')">Συνημμένα
                        <span class="badge rounded-pill text-bg-secondary ms-1">{{ count($attachments) + count((array) $uploads) }}</span></x-form.section-head>
                </h2>
                <div class="card-body" @unless ($open('attachments')) hidden @endunless>
                    @if (count($attachments))
                        {{-- R4f: files open / download / print with the stamp, or as stored --}}
                        <div class="d-flex justify-content-end mb-1" wire:ignore><x-stamp-toggle id="form-stamp" /></div>
                    @endif
                    @forelse ($attachments as $a)
                        <div class="d-flex flex-wrap align-items-center gap-2 border-bottom py-1 attachment-row" wire:key="att-{{ $a->id }}">
                            {{-- R1m (owner, 2026-11-25): only an ΑΔΑ (no file): the pill says ΑΔΑ and the code itself, on the left, is the link --}}
                            @php $adaOnly = ! $a->savedPath && $a->ada; @endphp
                            @if ($adaOnly)
                                <span class="file-badge d-inline-flex align-items-center text-nowrap"><span class="badge text-bg-info">ΑΔΑ</span></span>
                            @else
                                <x-file-badge :name="$a->name" :size="$a->size" :mime="$a->mimeType" />
                            @endif
                            @if ($a->savedPath)
                                {{-- R4c: 👁 opens it here; ‹ › go through this protocol's files --}}
                                <x-preview-button :name="$a->name" :download="url('/download/'.$a->id)" :preview="url('/preview/'.$a->id)" :group="'protocol-'.$protocol->id"
                                                  :stamp-in-file="(bool) $a->stamp_in_file" :stampable="\App\Services\Stamp\StampedCopy::applies($a)" :stamp-place="$a" />
                            @endif
                            @if ($a->savedPath && $access->canSave)
                                {{-- R4d: ✎ renames (the name shown; the file keeps its path; the extension stays) --}}
                                @php
                                    $ext = \App\Services\Protocols\ProtocolWriter::extensionOf($a);
                                    $base = $ext !== '' && str_ends_with(mb_strtolower((string) $a->name), '.'.mb_strtolower($ext)) ? mb_substr($a->name, 0, -mb_strlen($ext) - 1) : (string) $a->name;
                                @endphp
                                <div class="me-auto d-flex align-items-center gap-1 flex-grow-1 attachment-name" x-data="{ editing: false, base: @js($base) }">
                                    <a href="{{ url('/download/'.$a->id) }}" target="_blank" class="text-break" x-show="! editing">{{ $a->name }}</a>
                                    <button type="button" class="btn btn-sm btn-link p-0 text-body-secondary" x-show="! editing" data-action="rename"
                                            x-on:click="editing = true; base = @js($base); $nextTick(() => { $refs.input.focus(); $refs.input.select() })"
                                            title="Μετονομασία" aria-label="Μετονομασία του «{{ $a->name }}»"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                                    <div class="input-group input-group-sm flex-grow-1" x-show="editing" x-cloak style="max-width: 32rem">
                                        <input type="text" class="form-control rename-input" x-ref="input" x-model="base" maxlength="200"
                                               aria-label="Νέο όνομα του «{{ $a->name }}»"
                                               x-on:keydown.enter.prevent="editing = false; $wire.renameAttachment({{ $a->id }}, base)"
                                               x-on:keydown.escape.prevent.stop="editing = false">
                                        @if ($ext !== '')<span class="input-group-text">.{{ $ext }}</span>@endif
                                        <button type="button" class="btn btn-primary" data-action="rename-save"
                                                x-on:click="editing = false; $wire.renameAttachment({{ $a->id }}, base)">Αποθήκευση</button>
                                        <button type="button" class="btn btn-outline-secondary" x-on:click="editing = false">Άκυρο</button>
                                    </div>
                                </div>
                            @elseif ($a->savedPath)
                                <a href="{{ url('/download/'.$a->id) }}" target="_blank" class="text-break me-auto">{{ $a->name }}</a>
                            @elseif ($adaOnly)
                                @if ($diavgeiaUrl)<a href="{{ $diavgeiaUrl . rawurlencode($a->ada) }}" target="_blank" class="text-break me-auto attachment-ada" title="Στη Διαύγεια">{{ $a->ada }}</a>
                                @else<span class="text-break me-auto attachment-ada">{{ $a->ada }}</span>@endif
                            @else
                                <span class="me-auto text-body-secondary">{{ $a->name }}</span>
                            @endif
                            @if ($a->stamp_in_file && $a->savedPath)
                                {{-- R4f: saved before R4f with the stamp inside: shown as it is, never stamped twice --}}
                                <span class="small text-body-secondary stamp-in-file" title="Αποθηκεύτηκε με τη σφραγίδα μέσα στο αρχείο: ανοίγει όπως είναι, με ή χωρίς «Με σφραγίδα».">
                                    <i class="bi bi-patch-check" aria-hidden="true"></i> η σφραγίδα είναι μέσα στο αρχείο</span>
                            @endif
                            @if ($a->ada && ! $adaOnly)
                                @if ($diavgeiaUrl)<a href="{{ $diavgeiaUrl . rawurlencode($a->ada) }}" target="_blank" class="badge text-bg-light">ΑΔΑ {{ $a->ada }}</a>
                                @else<span class="badge text-bg-light">ΑΔΑ {{ $a->ada }}</span>@endif
                            @endif
                            @if ($access->canSave)
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" wire:click="removeAttachment({{ $a->id }})"
                                        data-confirm="Να μεταφερθεί στον κάδο το «{{ $a->name ?: $a->ada }}»;" title="Στον κάδο" aria-label="Στον κάδο">✕</button>
                            @endif
                        </div>
                    @empty
                        @unless ($access->canSave)<p class="text-body-secondary small mb-0">Δεν υπάρχουν συνημμένα.</p>@endunless
                    @endforelse

                    @if ($access->canSave)
                        @foreach ((array) $uploads as $i => $file)
                            {{-- R1q (owner, 2026-11-27): a file not saved yet: a coloured «ΝΕΟ» and the whole line tinted --}}
                            <div class="d-flex flex-wrap align-items-center gap-2 border-bottom py-1 px-2 upload-row" wire:key="upload-{{ $i }}-{{ $file->getFilename() }}"
                                 title="Νέο αρχείο: αποθηκεύεται με το πρωτόκολλο">
                                <span class="badge text-bg-warning upload-new">ΝΕΟ</span>
                                <x-file-badge :name="$file->getClientOriginalName()" :size="$file->getSize()" />
                                <span class="me-auto text-break">{{ $file->getClientOriginalName() }}
                                    <span class="visually-hidden">(νέο: αποθηκεύεται με το πρωτόκολλο)</span></span>
                                <input class="form-control form-control-sm w-auto" placeholder="ΑΔΑ" aria-label="ΑΔΑ του {{ $file->getClientOriginalName() }}"
                                       wire:model="uploadAdas.{{ $i }}" autocomplete="off">
                                <button type="button" class="btn btn-sm btn-link" wire:click="removeUpload({{ $i }})">αφαίρεση</button>
                            </div>
                        @endforeach

                        <label for="f-uploads" class="dropzone d-block border border-2 border-dashed rounded-3 text-center p-3 mt-2 text-body-secondary"
                               :class="over && 'border-primary bg-primary-subtle'">
                            <span class="fs-4 d-block" aria-hidden="true">📎</span>
                            Σύρετε αρχεία οπουδήποτε στο παράθυρο ή <span class="text-primary text-decoration-underline">επιλέξτε</span>
                            @unless ($protocol->exists)
                                {{-- R1r --}}
                                <span class="d-block small mt-1">Ένα email αποθηκευμένο ως .eml συμπληρώνει και τη φόρμα.</span>
                            @endunless
                            <input id="f-uploads" type="file" multiple class="visually-hidden" x-on:change="send([...$event.target.files]); $event.target.value = ''">
                        </label>
                        <div class="progress mt-2" role="progressbar" aria-label="Ανέβασμα αρχείων" x-show="progress !== null" x-cloak
                             :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar" :style="'width: ' + progress + '%'" x-text="progress + '%'"></div>
                        </div>
                        <div class="text-body-secondary small" id="upload-waiting" x-show="waiting" x-cloak>
                            {{-- Z33 (C44); review (R14): «1 δευτερόλεπτο» --}}<span x-text="'Πολλά αρχεία σε λίγο χρόνο: τα επόμενα ανεβαίνουν σε ' + waiting + (waiting === 1 ? ' δευτερόλεπτο…' : ' δευτερόλεπτα…')"></span>
                        </div>
                        <div class="text-danger small" id="upload-too-large" x-show="tooLarge.length" x-cloak>
                            <template x-for="name in tooLarge" :key="name"><div x-text="'Το «' + name + '» είναι μεγαλύτερο από {{ \App\Support\FileBadge::size(config('attachments.max_kb') * 1024) }} και δεν ανέβηκε.'"></div></template>
                        </div>
                        @if ($errors->has('picked'))<div class="text-danger small" id="upload-refused">{!! implode('<br>', array_map('e', $errors->get('picked'))) !!}</div>@endif
                        @error('picked.*')<div class="text-danger small">{{ $message }}</div>@enderror
                        @if ($e('uploads'))<div class="text-danger small">{{ $e('uploads') }}</div>@endif
                        <div class="form-text">Έως {{ \App\Support\FileBadge::size(config('attachments.max_kb') * 1024) }} ανά αρχείο. Δεν επιτρέπονται αρχεία που εκτελούν κώδικα (π.χ. .exe, .bat, .js, .html).</div>
                        @if ($e('ada'))<div class="text-danger small">{{ $e('ada') }}</div>@endif

                        <div class="row g-2 mt-1">
                            <div class="col-md-6">
                                <label for="f-ada" class="form-label small fw-semibold mb-1">ΑΔΑ (Διαύγεια, χωρίς αρχείο)</label>
                                <input id="f-ada" class="form-control" wire:model="newAda" autocomplete="off">
                            </div>
                            <div class="col-md-6">
                                <label for="f-keep" class="form-label small fw-semibold mb-1">Διατήρηση</label>
                                {{-- R6d: when the settings do not allow a change, the folder's retention, as in the inbox --}}
                                <select id="f-keep" class="form-select" wire:model="form.keep" @disabled(! $mayChangeKeep)
                                        @unless ($mayChangeKeep) title="Οι ρυθμίσεις δεν επιτρέπουν αλλαγή: ακολουθεί τον φάκελο" @endunless>
                                    <option value="">—</option>
                                    @foreach ($keepYears as $y)<option value="{{ $y }}" @selected((string) $y === $form['keep'])>{{ $y }} {{ $y == 1 ? 'έτος' : 'έτη' }}</option>@endforeach
                                    @foreach ($keepWords as $w)<option value="{{ $w }}" @selected((string) $w === $form['keep'])>{{ $w }}</option>@endforeach
                                </select>
                            </div>
                        </div>

                    @endif
                </div>
                @if ($access->canSave)
                    {{-- whole-window drop target, shown while files are dragged over the page (outside the card body, so it
                         also works while the section is collapsed, R1i) --}}
                    <div class="drop-overlay position-fixed top-0 start-0 w-100 h-100"
                         x-show="over" x-cloak x-transition.opacity aria-hidden="true">
                        <div class="bg-body rounded-4 shadow p-4 fs-4 border border-primary border-2">📎 Αφήστε τα αρχεία για επισύναψη</div>
                    </div>
                @endif
            </section>
                        @break
                        @case('assign')
            <fieldset class="card shadow-sm mb-3">
                <legend class="card-header h6 mb-0 w-100 section-head"><x-form.section-head id="assign" :open="$open('assign')">Ανάθεση</x-form.section-head></legend>
                <div class="card-body" @unless ($open('assign')) hidden @endunless>
                    <div class="row g-2">
                        <div class="col-md-6 mb-2">
                            <label for="f-handle" class="form-label small fw-semibold mb-1">Διεκπεραίωση</label>
                            <select id="f-handle" multiple size="4" class="form-select @if ($e('diekperaiosi')) is-invalid @endif"
                                    wire:model="handle" @disabled(! $access->canAssign)>
                                @foreach ($users as $u)<option value="{{ $u->id }}" @selected(in_array((string) $u->id, $handle, true))>{{ $u->name }}</option>@endforeach
                            </select>
                            @if ($e('diekperaiosi'))<div class="invalid-feedback">{{ $e('diekperaiosi') }}</div>@endif
                        </div>
                        <div class="col-md-6 mb-2">
                            <label for="f-inform" class="form-label small fw-semibold mb-1">Ενημέρωση</label>
                            <select id="f-inform" multiple size="4" class="form-select" wire:model="inform" @disabled(! $access->canAssign)>
                                @foreach ($users as $u)<option value="{{ $u->id }}" @selected(in_array((string) $u->id, $inform, true))>{{ $u->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    @if ($access->canAssign)<div class="form-text mb-2">Ctrl + κλικ για περισσότερους χρήστες.</div>@endif
                    <div class="row g-2">
                        <div class="col-md-6 mb-2">
                            <x-date-input label-class="form-label small fw-semibold mb-1" name="diekp_eos" label="Διεκπεραίωση έως" :value="$form['diekp_eos']" id="f-diekp_eos"
                                          wire:model.change="form.diekp_eos" :readonly="! $access->canAssign" help="" />
                        </div>
                    </div>
                </div>
            </fieldset>
                        @break
                        @case('receipt')
            @if ($canEmailReceipt)
                @php
                    $receiptRetries = \App\Services\Mail\ReceiptRetries::of($protocol->id);   // R5zl
                    $receiptOpen = $open('receipt') || $receiptRetries->isNotEmpty();
                @endphp
                <section class="card shadow-sm mb-3" aria-labelledby="receipt-title">
                    <h2 class="card-header h6 mb-0 section-head" id="receipt-title"><x-form.section-head id="receipt" :open="$receiptOpen">Απόδειξη παραλαβής με email</x-form.section-head></h2>
                    <div class="card-body" @unless ($receiptOpen) hidden @endunless>
                        <label for="f-receipt" class="form-label small fw-semibold mb-1">Διεύθυνση email</label>
                        <div class="input-group">
                            <input id="f-receipt" type="email" class="form-control @if ($e('receipt_email')) is-invalid @endif"
                                   wire:model="receiptEmail" autocomplete="off">
                            {{-- R7b: with changes not saved, asks to save first (unsaved.js sendReceipt()) --}}
                            <button type="button" class="btn btn-outline-primary" x-on:click="sendReceipt()" id="receipt-send"
                                    wire:loading.attr="disabled" wire:target="sendReceipt,saveAndSendReceipt">Αποστολή</button>
                            @if ($e('receipt_email'))<div class="invalid-feedback">{{ $e('receipt_email') }}</div>@endif
                        </div>
                        <div class="form-text">Στέλνεται η απόδειξη του πρωτοκόλλου και σημειώνεται στις Παρατηρήσεις.</div>
                        {{-- R5zl: what waits for the mail server, or was not sent --}}
                        @foreach ($receiptRetries as $r)
                            @if (\App\Services\Mail\ReceiptRetries::willBeSent($r))
                                <div class="small mt-2 receipt-waiting"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Η απόδειξη σε {{ $r->to_address }} θα σταλεί αυτόματα μόλις απαντήσει ο διακομιστής αλληλογραφίας.</div>
                            @else
                                <div class="small mt-2 text-danger-emphasis receipt-not-sent"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Απόδειξη σε {{ $r->to_address }} ({{ $r->created_at->format('d/m/Y H:i') }}): {{ $r->status === 'check' ? 'δεν είναι βέβαιο αν στάλθηκε.' : (in_array($r->status, \App\Models\ReceiptRetry::WAITING, true) ? 'δεν στάλθηκε ακόμη.' : 'δεν στάλθηκε.') }}</div>
                            @endif
                        @endforeach
                    </div>
                </section>
            @endif

            @if (! $protocol->exists && $access->canSave)
                <fieldset class="card shadow-sm mb-3">
                    <legend class="card-header h6 mb-0 w-100 section-head"><x-form.section-head id="receipt" :open="$open('receipt')">Απόδειξη παραλαβής</x-form.section-head></legend>
                    <div class="card-body" @unless ($open('receipt')) hidden @endunless>
                        <x-form.text name="reply_to_email" :value="$form['reply_to_email']" type="email" label="Αποστολή απόδειξης στο email" :error="$e('reply_to_email')">
                            {{-- R1r: the e-mail file's sender, only on a click (a receipt is sent on save) --}}
                            @if ($emailReplyTo !== '' && trim($form['reply_to_email']) === '')
                                <button type="button" class="btn btn-sm btn-link px-0" wire:click="useEmailReplyTo" id="use-email-reply-to">
                                    Στον αποστολέα του email: {{ $emailReplyTo }}</button>
                            @endif
                        </x-form.text>
                    </div>
                </fieldset>
            @endif
                        @break
                    @endswitch
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    {{-- R1j (owner, 2026-11-20): one Αποθήκευση, always visible at the bottom right of the screen --}}
    @if ($access->canSave)
        <div class="form-save-float">
            <button type="submit" class="btn btn-primary btn-lg rounded-pill px-4 shadow position-relative" id="form-save"
                    wire:loading.attr="disabled" wire:target="save,picked" x-bind:disabled="progress !== null">
                <span wire:loading.remove wire:target="save"><i class="bi bi-floppy me-2" aria-hidden="true"></i></span><span
                      wire:loading wire:target="save" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Αποθήκευση
                {{-- R1k (owner, 2026-11-20): changes not saved yet --}}
                <span class="unsaved-dot position-absolute top-0 start-100 translate-middle p-2 bg-danger border border-2 border-light rounded-circle"
                      x-show="dirty" x-cloak title="Υπάρχουν αλλαγές που δεν έχουν αποθηκευτεί">
                    <span class="visually-hidden">Υπάρχουν αλλαγές που δεν έχουν αποθηκευτεί</span></span></button>
        </div>

        {{-- R1k: leaving the page with changes not saved --}}
        <div class="modal fade" id="unsaved-dialog" tabindex="-1" aria-labelledby="unsaved-title" aria-hidden="true" wire:ignore.self>
            <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="unsaved-title">Οι αλλαγές δεν έχουν αποθηκευτεί</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Κλείσιμο"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2" x-show="mode !== 'receipt'">Να αποθηκευτούν πριν φύγετε από τη σελίδα; Άλλαξαν από την τελευταία αποθήκευση:</p>
                        {{-- R7b: the receipt is made from the saved protocol --}}
                        <p class="mb-2" x-show="mode === 'receipt'" x-cloak id="unsaved-receipt-text">Η απόδειξη φτιάχνεται από το αποθηκευμένο πρωτόκολλο.
                            Να αποθηκευτούν πρώτα οι αλλαγές, ώστε να σταλεί με ό,τι δείχνει η φόρμα; Άλλαξαν από την τελευταία αποθήκευση:</p>
                        <table class="table table-sm align-top mb-0 unsaved-changes">
                            <thead><tr><th scope="col">Πεδίο</th><th scope="col">Πριν</th><th scope="col">Τώρα</th></tr></thead>
                            <tbody>
                                <template x-for="([label, before, now], n) in changes()" :key="n + label">
                                    <tr><th scope="row" class="fw-semibold" x-text="label"></th>
                                        <td class="text-body-secondary text-break" x-text="before"></td>
                                        <td class="text-break" x-text="now"></td></tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal" id="unsaved-stay">Ακύρωση</button>
                        <button type="button" class="btn btn-outline-danger rounded-pill" x-on:click="discardAndGo()" id="unsaved-discard" x-show="mode !== 'receipt'">Χωρίς αποθήκευση</button>
                        <button type="button" class="btn btn-primary rounded-pill" x-on:click="saveAndGo()" id="unsaved-save"
                                x-bind:disabled="progress !== null"><i class="bi bi-floppy me-2" aria-hidden="true"></i><span x-text="mode === 'receipt' ? 'Αποθήκευση και αποστολή' : 'Αποθήκευση'">Αποθήκευση</span></button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</form>
