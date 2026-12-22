{{--
    R5zb (owner, 2026-12-08): the e-mail beside its form, as in an e-mail program: one section per e-mail of the page, one
    shown at a time (inboxPage.pane in resources/modern/inbox.js): the e-mail whose form is being worked on (focus or click
    in it) while it is on screen, otherwise the one whose form crosses the middle of the screen; the list on the left, «στη
    φόρμα» and «Επόμενο email» choose it at once. The pane stays in place (sticky) and scrolls on its own.
    - waiting: the e-mail (Από, Προς…), its attachments to open (the ✓ stay in the form: «δεν θα αποθηκευτεί» follows them),
      the text and the HTML;
    - registered: green, as the e-mail's card (R5y): the number, the protocol's files with «Με σφραγίδα» to print them at
      once (R5t), the e-mail itself folded until «Εμφάνιση email» (R5l); moved to «Αναγνωσμένα»: grey, the same way.
    Shown by app.scss only where the page is wide enough; otherwise the e-mail stays below its form, as before.
--}}
<div class="inbox-pane">
    {{-- for screen readers: which e-mail the pane shows now --}}
    <span class="visually-hidden" aria-live="polite" x-text="paneLabel()"></span>
    @foreach ($messages as $uid => $m)
        @php $f = $forms[$uid] ?? []; $state = $done[$uid] ?? null; $n = $first + $loop->index;
             $subject = $m['subject'] !== '' ? $m['subject'] : '(χωρίς θέμα)';
             $mark = match ($state['type'] ?? null) { 'registered' => ' is-saved', 'read' => ' is-read', default => '' }.(isset($state['lost']) ? ' is-lost' : ''); @endphp
        <section class="card shadow-sm inbox-pane-mail{{ $mark }}" id="pane-{{ $uid }}" wire:key="pane-{{ $uid }}" data-uid="{{ $uid }}" tabindex="-1"
                 aria-labelledby="pane-title-{{ $uid }}" data-label="Δεξιά: το email {{ $n }} από {{ $total }}, {{ $subject }}"
                 x-show="pane === {{ $uid }}" x-init="paneAdded()" @unless ($loop->first) style="display: none" @endunless>
            <header class="card-header d-flex align-items-center gap-2 py-2 inbox-pane-head{{ $seasonLine }}">
                {{-- R5ze: the pair of the tab on its form («N από M ▸») --}}
                <span class="inbox-pane-n"><i class="bi bi-caret-left-fill" aria-hidden="true"></i>{{ $n }} από {{ $total }}</span>
                @if ($seasonLine !== '') <span class="season-pic season-pic-{{ $season }} flex-shrink-0" aria-hidden="true"></span> @endif
                <span class="small fw-semibold flex-grow-1 text-truncate">
                    @if (($state['type'] ?? null) === 'registered') Πρωτόκολλο {{ $state['label'] }}
                    @elseif ($state) Αναγνωσμένο
                    @else Το email @endif
                </span>
                <button type="button" class="btn btn-sm btn-link text-reset px-1 text-nowrap" x-on:click="go({{ $uid }})" data-action="to-form"
                        title="Στη φόρμα αυτού του email"><i class="bi bi-arrow-left-square me-1" aria-hidden="true"></i>στη φόρμα</button>
            </header>
            {{-- R5zq (owner, 2026-12-18): the subject out of the part that scrolls, under the bar: both always in view, so a
                 file open in the preview (docked below them, preview.js) is always seen as this e-mail's; two lines at most,
                 the whole subject on hover --}}
            <div class="inbox-pane-subject small">
                <h2 class="h6 mb-0 text-break inbox-pane-title" id="pane-title-{{ $uid }}" title="{{ $subject }}">{{ $subject }}</h2>
            </div>
            <div class="card-body inbox-pane-body small" tabindex="-1">
                @if ($state)
                    @if ($state['type'] === 'registered')
                        <x-notice type="{{ $state['warnings'] ? 'warning' : 'success' }}" class="mb-2 py-2">
                            Καταχωρίστηκε με αριθμό <strong>{{ $state['label'] }}</strong>
                            @unless (\App\Models\TrashedProtocol::where('protocol_id', $state['protocol_id'])->exists())
                                <a href="{{ url('/home/'.$state['protocol_id']) }}" target="_blank" class="ms-1">Άνοιγμα πρωτοκόλλου ↗</a>
                            @endunless
                        </x-notice>
                        @include('livewire.partials.inbox-saved-files', ['savedFiles' => $savedFilesOf($state), 'where' => 'pane'])
                    @else
                        <x-notice type="info" class="mb-2 py-2">Μεταφέρθηκε στα αναγνωσμένα, χωρίς πρωτόκολλο.</x-notice>
                        @include('livewire.partials.inbox-attachments', ['pane' => true])
                    @endif
                    {{-- R5l: done: the e-mail itself folded until «Εμφάνιση email» (here or in the card: one state) --}}
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill my-2" x-on:click="toggleMail({{ $uid }})"
                            :aria-expanded="(!! mailShown[{{ $uid }}]).toString()" aria-expanded="false" aria-controls="pane-mail-{{ $uid }}" data-action="pane-show-mail">
                        <span x-show="! mailShown[{{ $uid }}]">Εμφάνιση email ▾</span><span x-show="mailShown[{{ $uid }}]" x-cloak>Απόκρυψη ▴</span></button>
                    <div class="inbox-pane-content inbox-pane-folded" id="pane-mail-{{ $uid }}" x-show="mailShown[{{ $uid }}]" x-cloak>
                        @include('livewire.partials.inbox-mail-body', ['where' => 'pane'])
                    </div>
                @else
                    <div class="inbox-pane-content">
                        @include('livewire.partials.inbox-attachments', ['pane' => true])
                        @include('livewire.partials.inbox-mail-body', ['where' => 'pane'])
                    </div>
                @endif
            </div>
        </section>
    @endforeach
</div>
