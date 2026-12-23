{{-- FR08: choosing whom an e-mail is forwarded to (App\Livewire\ForwardBox). The dialog of «Εισερχόμενα» and of a protocol --}}
@php $n = count($to->people); $who = $n.' '.($n === 1 ? 'παραλήπτη' : 'παραλήπτες'); @endphp
<div x-data="{ modal() { return bootstrap.Modal.getOrCreateInstance(this.$refs.dialog) }, at: 0, busy: false,
        items() { return [...this.$refs.dialog.querySelectorAll('.forward-found [role=option]')] },
        move(by) { const n = this.items().length; if (n) this.at = (this.at + by + n) % n },
        take() { this.items()[this.at]?.click(); this.at = 0 } }"
     x-on:forward-shown.window="modal().show()" x-on:forward-hidden.window="busy = false; modal().hide()" x-on:forward-busy.window="busy = true">
    <div class="modal fade" id="forward-dialog" tabindex="-1" aria-labelledby="forward-title" aria-hidden="true" x-ref="dialog" wire:ignore.self
         x-on:shown-bs-modal.dot="$refs.find?.focus()" x-on:hidden-bs-modal.dot="busy = false">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form class="modal-content" wire:submit="send" novalidate>
                <div class="modal-header py-2">
                    <h2 class="modal-title h5" id="forward-title"><i class="bi bi-forward me-1" aria-hidden="true"></i>{{ $mode === 'register' ? 'Καταχώριση και προώθηση' : 'Προώθηση e-mail' }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Κλείσιμο"></button>
                </div>
                <div class="modal-body">
                    @if ($before->isNotEmpty())
                        <x-notice type="warning" id="forward-before" class="mb-3">
                            <strong>Έχει ήδη προωθηθεί:</strong>
                            @foreach ($before->take(3) as $f)
                                <div>{{ $f->created_at->format('d/m/Y H:i') }}, {{ $f->user_name }}, σε {{ $f->total }} {{ $f->total === 1 ? 'παραλήπτη' : 'παραλήπτες' }}{{ $f->groups ? ': '.implode(', ', $f->groups) : ($f->total <= 3 ? ': '.$f->recipients->map(fn ($r) => $r->name ?: $r->address)->implode(', ') : '') }}</div>
                            @endforeach
                        </x-notice>
                    @endif
                    @if ($similar)
                        <x-notice type="warning" id="forward-similar" class="mb-3">Υπάρχει ήδη πρωτόκολλο που μοιάζει με αυτό το email: <strong>{{ implode(', ', $similar) }}</strong>. Αν συνεχίσετε, θα καταχωριστεί νέο.</x-notice>
                    @endif
                    @if ($nobody)
                        <x-notice type="info" class="mb-3">Δεν υπάρχουν ακόμη επαφές. Μπορείτε να γράψετε διευθύνσεις e-mail.@if ($isAdmin) <a href="{{ url('/contacts') }}" target="_blank">Επαφές ↗</a>@endif</x-notice>
                    @endif

                    <label for="forward-find" class="form-label fw-semibold mb-1">Προς</label>
                    @if ($to->groups || $to->contacts || $to->pick['typed'])
                        <div class="d-flex flex-wrap gap-1 mb-2" id="forward-chosen">
                            @foreach ($to->groups as $id => $g)
                                <span class="btn-group btn-group-sm" wire:key="g-{{ $id }}">
                                    <button type="button" class="btn btn-primary forward-group" wire:click="showMembers({{ $id }})" aria-expanded="{{ $members === $id ? 'true' : 'false' }}" title="Τα μέλη της ομάδας">
                                        <i class="bi bi-people-fill me-1" aria-hidden="true"></i>{{ $g['name'] }} ({{ $g['count'] }})@if ($g['out']) <small>χωρίς {{ $g['out'] }}</small>@endif <i class="bi bi-chevron-{{ $members === $id ? 'up' : 'down' }}" aria-hidden="true"></i></button>
                                    <button type="button" class="btn btn-primary" wire:click="drop('groups', {{ $id }})" aria-label="Αφαίρεση: {{ $g['name'] }}">×</button>
                                </span>
                            @endforeach
                            @foreach ($to->contacts as $id => $c)
                                <span class="btn-group btn-group-sm" wire:key="c-{{ $id }}">
                                    <span class="btn btn-outline-primary pe-none" title="{{ $c['address'] }}">{{ $c['name'] }}</span>
                                    <button type="button" class="btn btn-outline-primary" wire:click="drop('contacts', {{ $id }})" aria-label="Αφαίρεση: {{ $c['name'] }}">×</button>
                                </span>
                            @endforeach
                            @foreach ($to->pick['typed'] as $a)
                                <span class="btn-group btn-group-sm" wire:key="t-{{ $a }}">
                                    <span class="btn btn-outline-secondary pe-none">{{ $a }}</span>
                                    <button type="button" class="btn btn-outline-secondary" wire:click="drop('typed', @js($a))" aria-label="Αφαίρεση: {{ $a }}">×</button>
                                </span>
                            @endforeach
                        </div>
                    @endif
                    @if ($groupMembers->isNotEmpty())
                        <fieldset class="border rounded p-2 mb-2 small" id="forward-members" style="max-height: 12rem; overflow: auto">
                            <legend class="small text-body-secondary mb-1">Βγάλτε όποιον δεν πρέπει να το πάρει. Η ομάδα δεν αλλάζει.</legend>
                            <div class="row g-0">
                                @foreach ($groupMembers as $c)
                                    <div class="col-md-6 form-check mb-0" wire:key="m-{{ $members }}-{{ $c->id }}">
                                        <input class="form-check-input" type="checkbox" id="fm-{{ $c->id }}" wire:click="member({{ $c->id }})" @checked(! in_array($c->id, $to->pick['without'], true))>
                                        <label class="form-check-label" for="fm-{{ $c->id }}">{{ $c->name }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    <input id="forward-find" x-ref="find" type="text" class="form-control" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="forward-found" aria-expanded="{{ trim($find) !== '' ? 'true' : 'false' }}"
                           placeholder="Ομάδα, όνομα ή διεύθυνση e-mail" wire:model.live.debounce.200ms="find" x-on:input="at = 0"
                           x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="take()">
                    @if (trim($find) !== '')
                        <ul class="list-group shadow-sm forward-found" id="forward-found" role="listbox" style="max-height: 16rem; overflow: auto">
                            @php $i = 0; @endphp
                            @foreach ($found['groups'] as $g)
                                <li class="list-group-item list-group-item-action py-1" role="option" wire:key="fg-{{ $g->id }}" wire:click="addGroup({{ $g->id }})" x-on:click="$refs.find.focus()"
                                    :class="{ active: at === {{ $i }} }" :aria-selected="at === {{ $i++ }}"><i class="bi bi-people-fill me-1" aria-hidden="true"></i><strong>{{ $g->name }}</strong> ({{ $g->contacts_count }})</li>
                            @endforeach
                            @foreach ($found['contacts'] as $c)
                                <li class="list-group-item list-group-item-action py-1" role="option" wire:key="fc-{{ $c->id }}" wire:click="addContact({{ $c->id }})" x-on:click="$refs.find.focus()"
                                    :class="{ active: at === {{ $i }} }" :aria-selected="at === {{ $i++ }}">{{ $c->name }} <small class="opacity-75">{{ $c->address() }}</small></li>
                            @endforeach
                            @if ($typedAddress)
                                <li class="list-group-item list-group-item-action py-1" role="option" wire:click="addTyped" x-on:click="$refs.find.focus()"
                                    :class="{ active: at === {{ $i }} }" :aria-selected="at === {{ $i }}">Προσθήκη: <strong>{{ $typedAddress }}</strong> <small class="opacity-75">(δεν είναι στις επαφές)</small></li>
                            @elseif ($i === 0)
                                <li class="list-group-item py-1 text-body-secondary">Δεν βρέθηκε. Μπορείτε να γράψετε ολόκληρη διεύθυνση e-mail.</li>
                            @endif
                        </ul>
                    @endif
                    <div class="d-flex flex-wrap gap-1 mt-2" id="forward-offered">
                        @foreach ($offered['groups']->whereNotIn('id', $to->pick['groups']) as $g)
                            <button type="button" class="btn btn-sm btn-light border rounded-pill" wire:key="og-{{ $g->id }}" wire:click="addGroup({{ $g->id }})">+ {{ $g->name }} ({{ $g->contacts_count }})</button>
                        @endforeach
                        @foreach ($offered['contacts']->whereNotIn('id', $to->pick['contacts']) as $c)
                            <button type="button" class="btn btn-sm btn-light border rounded-pill fw-normal" wire:key="oc-{{ $c->id }}" wire:click="addContact({{ $c->id }})" title="{{ $c->address() }}">+ {{ $c->name }}</button>
                        @endforeach
                    </div>
                    @if (count($to->contacts) + count($to->groups) > 1 || $to->pick['without'])
                        <div class="mt-1">
                            @if ($newGroup === null)
                                <button type="button" class="btn btn-link btn-sm px-0" id="forward-new-group" wire:click="$set('newGroup', '')">Αποθήκευση της επιλογής ως νέα ομάδα…</button>
                            @else
                                <div class="input-group input-group-sm">
                                    <input class="form-control" id="forward-group-name" wire:model="newGroup" maxlength="191" placeholder="Όνομα της νέας ομάδας" aria-label="Όνομα της νέας ομάδας" x-on:keydown.enter.prevent="$wire.saveAsGroup()">
                                    <button type="button" class="btn btn-outline-primary" wire:click="saveAsGroup">Αποθήκευση</button>
                                    <button type="button" class="btn btn-outline-secondary" wire:click="$set('newGroup', null)">Άκυρο</button>
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($assignable)
                        <div class="border rounded p-2 mt-3" id="forward-assign">
                            <div class="fw-semibold small">Είναι χρήστες της εφαρμογής. Να τους ανατεθεί και το πρωτόκολλο;</div>
                            @foreach ($assignable as $id => $name)
                                <div class="d-flex flex-wrap align-items-center gap-2 mt-1" wire:key="a-{{ $id }}">
                                    <label for="fa-{{ $id }}" class="flex-grow-1">{{ $name }}</label>
                                    <select id="fa-{{ $id }}" class="form-select form-select-sm w-auto" wire:model="assign.{{ $id }}">
                                        <option value="">Όχι, μόνο το e-mail</option><option value="d">Διεκπεραίωση</option><option value="e">Ενημέρωση</option>
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <label for="forward-subject" class="form-label fw-semibold mb-1 mt-3">Θέμα</label>
                    <input id="forward-subject" class="form-control" wire:model="subject" maxlength="500" autocomplete="off">
                    @if ($mode === 'register')<div class="form-text">Μπροστά μπαίνουν ο αριθμός και η ημερομηνία του πρωτοκόλλου.</div>@endif
                    <label for="forward-note" class="form-label fw-semibold mb-1 mt-2">Μήνυμα πάνω από το e-mail <span class="fw-normal text-body-secondary">(προαιρετικό)</span></label>
                    <textarea id="forward-note" class="form-control" rows="2" wire:model="note" maxlength="5000"></textarea>
                    @if ($mode === 'only')
                        <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="forward-read" wire:model="read"><label class="form-check-label" for="forward-read">Και στα αναγνωσμένα (φεύγει από τα Εισερχόμενα, χωρίς πρωτόκολλο)</label></div>
                    @elseif ($receiptChoice)
                        <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="forward-receipt" wire:model="receipt"><label class="form-check-label" for="forward-receipt">Και απόδειξη παραλαβής στον αποστολέα</label></div>
                    @endif
                    <div class="small text-body-secondary mt-2">Στέλνεται από το e-mail της υπηρεσίας, με τα συνημμένα του. Οι παραλήπτες δεν βλέπουν ο ένας τον άλλον· οι απαντήσεις έρχονται στην υπηρεσία.</div>
                </div>
                <div class="modal-footer py-2">
                    <div class="alert alert-info py-2 w-100 mb-1" role="status" id="forward-busy" x-show="busy" x-cloak><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Καταχωρίζεται… αποθηκεύονται και τα συνημμένα. Μην κλείσετε τη σελίδα.</div>
                    @if ($problem)<div class="alert alert-danger py-2 w-100 mb-1" role="alert" id="forward-problem">{{ $problem }}</div>@endif
                    <div class="me-auto small" id="forward-summary" aria-live="polite">@if ($n)<strong>{{ $to->inWords() }}</strong>, σε {{ $who }}@else Επιλέξτε παραλήπτες @endif</div>
                    <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Άκυρο</button>
                    <button type="submit" class="btn btn-primary rounded-pill" id="forward-send" @disabled($n === 0) wire:loading.attr="disabled" x-bind:inert="busy" x-bind:class="busy && 'opacity-50'">
                        <span class="spinner-border spinner-border-sm me-1" aria-hidden="true" wire:loading wire:target="send"></span>{{ $mode === 'register' ? 'Καταχώριση και προώθηση' : 'Προώθηση' }}@if ($n) σε {{ $who }}@endif</button>
                </div>
            </form>
        </div>
    </div>
</div>
