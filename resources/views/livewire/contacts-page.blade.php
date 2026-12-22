{{-- FR02: «Διαχείριση → Επαφές» (App\Livewire\ContactsPage; App\Services\Contacts\Directory, ContactFiles) --}}
<div class="contacts-page">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Επαφές</h1>
        <button type="button" class="btn btn-sm btn-primary" id="contact-new" wire:click="add"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Νέα επαφή</button>
        <button type="button" class="btn btn-sm btn-outline-primary" id="group-new" wire:click="addGroup"><i class="bi bi-people me-1" aria-hidden="true"></i>Νέα ομάδα</button>
        <button type="button" class="btn btn-sm btn-outline-primary" id="contacts-many" wire:click="openMany"><i class="bi bi-list-ul me-1" aria-hidden="true"></i>Εισαγωγή πολλών</button>
        @if ($all->isNotEmpty())
            <div class="dropdown">
                <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" id="contacts-export" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1" aria-hidden="true"></i>Λήψη</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button type="button" class="dropdown-item" id="contacts-csv" wire:click="download">CSV (Excel, και για εισαγωγή ξανά)</button></li>
                    <li><button type="button" class="dropdown-item" id="contacts-ldif" wire:click="downloadLdif">LDIF (για το Thunderbird)</button></li>
                </ul>
            </div>
        @endif
    </div>
    <p class="text-body-secondary small mb-3">Σχολεία, τμήματα, πρόσωπα και υπηρεσίες, σε ομάδες. Από εδώ δεν στέλνεται τίποτα.</p>

    @if ($manyOpen)
        <div class="card card-body shadow-sm mb-3" id="contacts-many-form" x-data="sendersFile">
            <h2 class="h6">Εισαγωγή πολλών επαφών</h2>
            @if ($fromSenders)
                <p class="small mb-2">Οι αποστολείς της λίστας <em>Ονομασίες αποστολέων</em> που έχουν e-mail.</p>
            @else
                <p class="small text-body-secondary mb-2">Ανοίξτε το αρχείο που βγάζει το Thunderbird (<strong>LDIF</strong>: φέρνει και τις λίστες του ως ομάδες, ή CSV), ή αντιγράψτε
                    από το Excel έως έξι στήλες: <strong>ονομασία</strong>, <strong>e-mail</strong>, άλλες ονομασίες, είδος, κωδικός, ομάδες. Πολλά στο ίδιο κελί: με <code>|</code> ανάμεσα.
                    Επαφή που υπάρχει ήδη (ίδιο e-mail) συμπληρώνεται· τίποτα δεν αφαιρείται.</p>
                <label for="contacts-many-text" class="form-label small fw-semibold mb-1">Επαφές, μία σε κάθε γραμμή</label>
                <textarea id="contacts-many-text" class="form-control font-monospace small @if ($manyErrors) is-invalid @endif" rows="7" wire:model="many"
                          placeholder="1ο Δημοτικό Σχολείο Αγίου Νικολάου;school1@example.gr;1ο ΔΣ;Σχολική μονάδα;9010001;Όλα τα δημοτικά"></textarea>
            @endif
            <div class="row g-2 mt-1">
              <div class="col-sm-4">
                <label for="contacts-many-kind" class="form-label small fw-semibold mb-1">Είδος των νέων <span class="fw-normal text-body-secondary">(όσων δεν το γράφει η γραμμή)</span></label>
                <select id="contacts-many-kind" class="form-select form-select-sm" wire:model="manyKind">@foreach (\App\Models\Contact::KINDS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
              </div>
              <div class="col-sm-8">
                <label for="contacts-many-group" class="form-label small fw-semibold mb-1">Όλες και στην ομάδα <span class="fw-normal text-body-secondary">(προαιρετικό· αν δεν υπάρχει, δημιουργείται)</span></label>
                <input id="contacts-many-group" class="form-control form-control-sm" list="contact-groups" wire:model.blur="manyGroup" maxlength="191" autocomplete="off">
                <datalist id="contact-groups">@foreach ($groups as $g)<option value="{{ $g->name }}"></option>@endforeach</datalist>
              </div>
            </div>
            @if ($manyErrors)
                <x-notice type="error" id="contacts-many-errors" class="mt-2 mb-0">{{ implode(' ', $manyErrors) }}</x-notice>
            @endif
            <div class="text-danger small mt-2" x-show="problem" x-text="problem" x-cloak></div>
            @if ($plan !== null)
                @php $doing = $plan['newCount'] + $plan['changedCount'] + $plan['groupsCount']; @endphp
                <div class="border rounded-3 p-2 mt-3 small" id="contacts-plan" role="status">
                    <strong class="d-block">Τι θα γίνει (δεν έχει αποθηκευτεί τίποτα ακόμη)</strong>
                    <ul class="mb-0">
                        <li>Νέες επαφές: <strong>{{ $plan['newCount'] }}</strong>@if ($plan['new']) <span class="text-body-secondary">— {{ implode(', ', array_slice($plan['new'], 0, 5)) }}{{ $plan['newCount'] > 5 ? ' …' : '' }}</span>@endif</li>
                        <li>Θα συμπληρωθούν: <strong>{{ $plan['changedCount'] }}</strong>@if ($plan['changed']) <span class="text-body-secondary">— {{ implode(', ', array_slice($plan['changed'], 0, 5)) }}{{ $plan['changedCount'] > 5 ? ' …' : '' }}</span>@endif</li>
                        <li>Χωρίς αλλαγή: {{ $plan['same'] }}</li>
                        @if ($plan['groupsCount'])<li>Νέες ομάδες: <strong>{{ $plan['groupsCount'] }}</strong> <span class="text-body-secondary">— {{ implode(', ', $plan['groups']) }}{{ $plan['groupsCount'] > 20 ? ' …' : '' }}</span></li>@endif
                    </ul>
                    @foreach (['problems' => ['error', 'Δεν θα μπουν'], 'notes' => ['warning', 'Προσέξτε']] as $list => [$type, $title])
                        @if ($plan[$list])
                            <x-notice :type="$type" :id="'contacts-plan-'.$list" class="mt-2 mb-0"><strong>{{ $title }}: {{ $plan[$list.'Count'] }}</strong>
                                <ul class="mb-0">@foreach ($plan[$list] as $line)<li>{{ $line }}</li>@endforeach @if ($plan[$list.'Count'] > 20)<li>… και άλλα {{ $plan[$list.'Count'] - 20 }}.</li>@endif</ul></x-notice>
                        @endif
                    @endforeach
                </div>
            @endif
            <div class="d-flex flex-wrap gap-2 mt-3">
                @if ($plan !== null && $doing > 0)
                    <button type="button" class="btn btn-primary btn-sm" id="contacts-import" wire:click="import" wire:loading.attr="disabled">Εισαγωγή</button>
                @endif
                @unless ($fromSenders)
                    <button type="button" class="btn {{ $plan === null ? 'btn-primary' : 'btn-outline-primary' }} btn-sm" id="contacts-check" wire:click="check" wire:loading.attr="disabled">Έλεγχος</button>
                    <label class="btn btn-outline-secondary btn-sm mb-0" tabindex="0" role="button" x-on:keydown.enter.prevent="$refs.file.click()" x-on:keydown.space.prevent="$refs.file.click()">
                        <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>Άνοιγμα αρχείου
                        <input type="file" class="d-none" id="contacts-many-file" x-ref="file" accept=".csv,.txt,.ldif,.ldi,text/csv" x-on:change="read($el)"></label>
                    @if ($senders)
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="contacts-from-senders" wire:click="checkSenders"><i class="bi bi-person-vcard me-1" aria-hidden="true"></i>Από τις Ονομασίες αποστολέων</button>
                    @endif
                @endunless
                <button type="button" class="btn btn-link btn-sm" wire:click="cancel">Άκυρο</button>
            </div>
        </div>
    @endif

    @if ($contact !== null)
        <form wire:submit="save" class="card card-body shadow-sm mb-3" id="contact-form" novalidate>
            <h2 class="h6">{{ $contact['id'] === null ? 'Νέα επαφή' : 'Αλλαγή επαφής' }}</h2>
            <div class="row g-2">
                <div class="col-md-6">
                    <label for="contact-name" class="form-label small fw-semibold mb-1">Ονομασία</label>
                    <input id="contact-name" class="form-control @error('contact.name') is-invalid @enderror" wire:model="contact.name" maxlength="191" autocomplete="off" placeholder="π.χ. 1ο Δημοτικό Σχολείο Αγίου Νικολάου">
                    @error('contact.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label for="contact-kind" class="form-label small fw-semibold mb-1">Είδος</label>
                    <select id="contact-kind" class="form-select" wire:model="contact.kind">@foreach (\App\Models\Contact::KINDS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="contact-code" class="form-label small fw-semibold mb-1">Κωδικός μονάδας</label>
                    <input id="contact-code" class="form-control @error('contact.code') is-invalid @enderror" wire:model="contact.code" maxlength="32" autocomplete="off" placeholder="προαιρετικό">
                    @error('contact.code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label for="contact-addresses" class="form-label small fw-semibold mb-1">E-mail, ένα σε κάθε γραμμή</label>
                    <textarea id="contact-addresses" rows="3" class="form-control @error('contact.addresses') is-invalid @enderror" wire:model="contact.addresses"></textarea>
                    @error('contact.addresses')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Το <strong>πρώτο</strong> είναι αυτό στο οποίο θα στέλνονται τα e-mail. Τα υπόλοιπα μόνο για να αναγνωρίζεται.</div>
                </div>
                <div class="col-md-6">
                    <label for="contact-aliases" class="form-label small fw-semibold mb-1">Άλλες ονομασίες, μία σε κάθε γραμμή</label>
                    <textarea id="contact-aliases" rows="3" class="form-control @error('contact.aliases') is-invalid @enderror" wire:model="contact.aliases"></textarea>
                    @error('contact.aliases')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Σύντομες ή παλιές ονομασίες, για να τη βρίσκετε, π.χ. 1ο ΔΣ.</div>
                </div>
                <div class="col-md-6">
                    <label for="contact-user" class="form-label small fw-semibold mb-1">Χρήστης της εφαρμογής</label>
                    <select id="contact-user" class="form-select @error('contact.user_id') is-invalid @enderror" wire:model="contact.user_id">
                        <option value="">— κανένας —</option>
                        @foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                        @if ($contact['user_id'] !== '' && ! $users->contains('id', (int) $contact['user_id']))<option value="{{ $contact['user_id'] }}">(ανενεργός χρήστης)</option>@endif
                    </select>
                    @error('contact.user_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Αν είναι συνάδελφος με λογαριασμό εδώ.</div>
                </div>
                <div class="col-md-6">
                    <span class="form-label small fw-semibold mb-1 d-block" id="contact-groups-label">Ομάδες</span>
                    <div class="border rounded-2 p-2 contacts-pick" role="group" aria-labelledby="contact-groups-label" style="max-height: 9rem">
                        @forelse ($groups as $g)
                            <div class="form-check"><input type="checkbox" class="form-check-input" id="contact-group-{{ $g->id }}" value="{{ $g->id }}" wire:model="contact.groups">
                                <label class="form-check-label small" for="contact-group-{{ $g->id }}">{{ $g->name }}</label></div>
                        @empty
                            <span class="small text-body-secondary">Καμία ομάδα ακόμη.</span>
                        @endforelse
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary btn-sm" id="contact-save" wire:loading.attr="disabled">Αποθήκευση</button>
                <button type="button" class="btn btn-link btn-sm" wire:click="cancel">Άκυρο</button>
            </div>
        </form>
    @endif

    @if ($group !== null)
        <form wire:submit="saveGroup" class="card card-body shadow-sm mb-3" id="group-form" wire:key="group-form-{{ $group['id'] ?? 'new' }}" novalidate
              x-data="{ find: '', only: false, plain: (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/ς/g, 'σ') }">
            <h2 class="h6">{{ $group['id'] === null ? 'Νέα ομάδα' : 'Αλλαγή ομάδας' }}</h2>
            <label for="group-name" class="form-label small fw-semibold mb-1">Όνομα</label>
            <input id="group-name" class="form-control @error('group.name') is-invalid @enderror" wire:model="group.name" maxlength="191" autocomplete="off" placeholder="π.χ. Όλα τα δημοτικά">
            @error('group.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2 mb-1">
                <span class="small fw-semibold" id="group-members-label">Επαφές: <span id="group-count" x-text="$wire.group ? $wire.group.members.length : 0">{{ count($group['members']) }}</span></span>
                <input type="search" class="form-control form-control-sm senders-search" id="group-find" x-model="find" placeholder="Εύρεση" aria-label="Εύρεση επαφής">
                <div class="form-check mb-0"><input type="checkbox" class="form-check-input" id="group-only" x-model="only"><label class="form-check-label small" for="group-only">Μόνο όσες είναι στην ομάδα</label></div>
            </div>
            <div class="border rounded-2 p-2 contacts-pick" role="group" aria-labelledby="group-members-label" id="group-members">
                @forelse ($all as $c)
                    <div class="form-check" data-find="{{ implode(' ', [$c->name, ...$c->addresses, ...$c->aliases]) }}" wire:key="member-{{ $c->id }}"
                         x-show="(find === '' || plain($el.dataset.find).includes(plain(find))) && (! only || $wire.group?.members.includes('{{ $c->id }}'))">
                        <input type="checkbox" class="form-check-input" id="member-{{ $c->id }}" value="{{ $c->id }}" wire:model="group.members">
                        <label class="form-check-label small" for="member-{{ $c->id }}">{{ $c->name }} <span class="text-body-secondary">{{ $c->address() }}</span></label>
                    </div>
                @empty
                    <span class="small text-body-secondary">Καμία επαφή ακόμη: προσθέστε πρώτα επαφές.</span>
                @endforelse
            </div>
            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary btn-sm" id="group-save" wire:loading.attr="disabled">Αποθήκευση</button>
                <button type="button" class="btn btn-link btn-sm" wire:click="cancel">Άκυρο</button>
            </div>
        </form>
    @endif

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><button type="button" class="nav-link @if ($tab !== 'groups') active @endif" id="tab-contacts" wire:click="show('contacts')" @if ($tab !== 'groups') aria-current="page" @endif>Επαφές ({{ $all->count() }})</button></li>
        <li class="nav-item"><button type="button" class="nav-link @if ($tab === 'groups') active @endif" id="tab-groups" wire:click="show('groups')" @if ($tab === 'groups') aria-current="page" @endif>Ομάδες ({{ $groups->count() }})</button></li>
    </ul>

    @if ($tab === 'groups')
        @if ($groups->isEmpty())
            <p id="groups-none">Καμία ομάδα ακόμη. Μια ομάδα είναι π.χ. <em>Όλα τα δημοτικά</em> ή <em>Τμήμα Προσωπικού</em>. Μια επαφή μπορεί να είναι σε πολλές.</p>
        @else
            <div class="card shadow-sm"><div class="table-responsive">
                <table class="table table-sm align-middle mb-0" id="groups-table">
                    <thead class="table-light"><tr><th scope="col">Ομάδα</th><th scope="col">Επαφές</th><th scope="col" class="text-end">Ενέργειες</th></tr></thead>
                    <tbody>
                        @foreach ($groups as $g)
                            <tr wire:key="group-{{ $g->id }}" data-group="{{ $g->id }}">
                                <td class="fw-semibold">{{ $g->name }}</td>
                                <td>{{ $g->contacts_count }}</td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary group-edit" wire:click="editGroup({{ $g->id }})" aria-label="Αλλαγή: {{ $g->name }}">Αλλαγή</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger group-delete" wire:click="deleteGroup({{ $g->id }})" aria-label="Διαγραφή: {{ $g->name }}"
                                            wire:confirm="Διαγραφή της ομάδας «{{ $g->name }}»; Οι επαφές της μένουν.">Διαγραφή</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div></div>
        @endif
    @elseif ($all->isEmpty())
        <p id="contacts-none">Καμία επαφή ακόμη. Προσθέστε μία με <em>Νέα επαφή</em>, ή όλες μαζί με <em>Εισαγωγή πολλών</em>, από το Thunderbird ή το Excel.</p>
    @else
        <div class="d-flex flex-wrap gap-2 mb-2">
            <input type="search" class="form-control form-control-sm senders-search" id="contacts-search" wire:model.live.debounce.300ms="search" placeholder="Εύρεση" aria-label="Εύρεση στις επαφές">
            <select class="form-select form-select-sm w-auto" id="contacts-in-group" wire:model.live="inGroup" aria-label="Ομάδα">
                <option value="">Όλες οι ομάδες</option>
                <option value="none">Σε καμία ομάδα</option>
                @foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach
            </select>
            <span class="small text-body-secondary align-self-center" id="contacts-found">{{ $found }} από {{ $all->count() }}</span>
        </div>
        @if ($rows->isEmpty())
            <p>Καμία επαφή δεν ταιριάζει.</p>
        @else
            <div class="card shadow-sm"><div class="table-responsive">
                <table class="table table-sm align-middle mb-0" id="contacts-table">
                    <thead class="table-light"><tr><th scope="col">Ονομασία</th><th scope="col">E-mail</th><th scope="col">Ομάδες</th><th scope="col" class="text-end">Ενέργειες</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $c)
                            <tr wire:key="contact-{{ $c->id }}" data-contact="{{ $c->id }}">
                                <td><span class="fw-semibold">{{ $c->name }}</span>
                                    <div class="small text-body-secondary">{{ implode(' · ', array_filter([\App\Models\Contact::KINDS[$c->kind] ?? '', $c->code, $c->user ? 'Χρήστης: '.$c->user->name : null, implode(', ', $c->aliases)])) }}</div></td>
                                <td class="small text-break">@foreach ($c->addresses as $a)<div @class(['text-body-secondary' => ! $loop->first])>{{ $a }}</div>@endforeach</td>
                                <td class="small">@foreach ($c->groups as $g)<span class="badge text-bg-light border me-1">{{ $g->name }}</span>@endforeach</td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary contact-edit" wire:click="edit({{ $c->id }})" aria-label="Αλλαγή: {{ $c->name }}">Αλλαγή</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger contact-delete" wire:click="delete({{ $c->id }})" aria-label="Διαγραφή: {{ $c->name }}"
                                            wire:confirm="Διαγραφή της επαφής «{{ $c->name }}»; Φεύγει και από τις ομάδες της. Τα πρωτόκολλα δεν αλλάζουν.">Διαγραφή</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div></div>
            @if ($found > $rows->count())
                <p class="small text-body-secondary mt-2" id="contacts-more">Φαίνονται οι πρώτες {{ $rows->count() }}. Για τις υπόλοιπες γράψτε στην «Εύρεση» ή διαλέξτε ομάδα.</p>
            @endif
        @endif
    @endif
</div>
