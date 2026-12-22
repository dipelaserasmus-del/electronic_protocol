{{-- FR03: Ρυθμίσεις → «Ονομασίες αποστολέων» (App\Livewire\SendersPage; App\Services\Senders\SenderNames) --}}
<div class="senders-page">
    <p class="text-body-secondary small mb-2">
        Όταν έρχεται e-mail από αποστολέα της λίστας, στην <strong>Αρχή έκδοσης</strong> συμπληρώνεται η ονομασία του από εδώ, όποιο
        όνομα κι αν έχει το e-mail. Η αναζήτηση με την ονομασία βρίσκει και τα παλιά πρωτόκολλα, που έχουν άλλη ονομασία· τα ίδια δεν αλλάζουν.
        Οι υπόλοιποι αποστολείς μένουν όπως είναι.
    </p>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <button type="button" class="btn btn-sm btn-primary" id="sender-new" wire:click="add"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Νέος αποστολέας</button>
        <button type="button" class="btn btn-sm btn-outline-primary" id="senders-many" wire:click="openMany"><i class="bi bi-list-ul me-1" aria-hidden="true"></i>Πολλοί μαζί</button>
        @if ($total)
            <button type="button" class="btn btn-sm btn-outline-secondary" id="senders-csv" wire:click="download"><i class="bi bi-download me-1" aria-hidden="true"></i>Λήψη CSV</button>
            <input type="search" class="form-control form-control-sm ms-sm-auto senders-search" id="senders-search" wire:model.live.debounce.300ms="search" placeholder="Εύρεση στη λίστα" aria-label="Εύρεση στη λίστα">
        @endif
    </div>

    @if ($manyOpen)
        <form wire:submit="addMany" class="card card-body shadow-sm mb-3" id="senders-many-form" x-data="sendersFile">
            <h2 class="h6">Πολλοί αποστολείς μαζί</h2>
            <p class="small text-body-secondary mb-2">Αντιγράψτε από το Excel τρεις στήλες (<strong>ονομασία</strong>, <strong>e-mail</strong>,
                <strong>άλλες ονομασίες</strong>) και επικολλήστε τις εδώ, ή ανοίξτε ένα CSV. Πολλά στο ίδιο κελί: με <code>|</code> ανάμεσα.
                Αποστολέας που υπάρχει ήδη συμπληρώνεται· τίποτα δεν αφαιρείται.</p>
            <label for="senders-many-text" class="form-label small fw-semibold mb-1">Αποστολείς, ένας σε κάθε γραμμή</label>
            <textarea id="senders-many-text" class="form-control font-monospace small @if ($manyErrors) is-invalid @endif" rows="8" wire:model="many"
                      placeholder="1ο Δημοτικό Σχολείο Αγίου Νικολάου;school1@example.gr;1o DHMOTIKO SCHOLEIO AGIOU"></textarea>
            @if ($manyErrors)
                <x-notice type="error" id="senders-many-errors" class="mt-2 mb-0">
                    Δεν αποθηκεύτηκε τίποτα. Διορθώστε:
                    <ul class="mb-0">
                        @foreach (array_slice($manyErrors, 0, 20) as $error)<li>{{ $error }}</li>@endforeach
                        @if (count($manyErrors) > 20)<li>… και άλλα {{ count($manyErrors) - 20 }}.</li>@endif
                    </ul>
                </x-notice>
            @endif
            <div class="text-danger small mt-2" x-show="problem" x-text="problem" x-cloak></div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button type="submit" class="btn btn-primary btn-sm" id="senders-many-save" wire:loading.attr="disabled">Προσθήκη στη λίστα</button>
                <label class="btn btn-outline-secondary btn-sm mb-0" tabindex="0" role="button" x-on:keydown.enter.prevent="$refs.file.click()" x-on:keydown.space.prevent="$refs.file.click()">
                    <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>Άνοιγμα CSV
                    <input type="file" class="d-none" id="senders-many-file" x-ref="file" accept=".csv,.txt,text/csv" x-on:change="read($el)"></label>
                <button type="button" class="btn btn-link btn-sm" wire:click="cancel">Άκυρο</button>
            </div>
        </form>
    @endif

    @if ($sender !== null)
        <form wire:submit="save" class="card card-body shadow-sm mb-3" id="sender-form" novalidate>
            <h2 class="h6">{{ $sender['id'] === null ? 'Νέος αποστολέας' : 'Αλλαγή αποστολέα' }}</h2>
            <div class="mb-2">
                <label for="sender-name" class="form-label small fw-semibold mb-1">Ονομασία</label>
                <input id="sender-name" class="form-control @error('sender.name') is-invalid @enderror" wire:model="sender.name" maxlength="191" autocomplete="off"
                       placeholder="π.χ. 1ο Δημοτικό Σχολείο Αγίου Νικολάου">
                @error('sender.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="row g-2">
                <div class="col-md-6">
                    <label for="sender-addresses" class="form-label small fw-semibold mb-1">E-mail, ένα σε κάθε γραμμή</label>
                    <textarea id="sender-addresses" rows="3" class="form-control @error('sender.addresses') is-invalid @enderror" wire:model="sender.addresses"></textarea>
                    @error('sender.addresses')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Με το e-mail του αναγνωρίζεται πάντα, όποιο όνομα κι αν έχει βάλει.</div>
                </div>
                <div class="col-md-6">
                    <label for="sender-aliases" class="form-label small fw-semibold mb-1">Άλλες ονομασίες, μία σε κάθε γραμμή</label>
                    <textarea id="sender-aliases" rows="3" class="form-control @error('sender.aliases') is-invalid @enderror" wire:model="sender.aliases"></textarea>
                    @error('sender.aliases')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Όπως ακριβώς φαίνονται, π.χ. 1o DHMOTIKO SCHOLEIO AGIOU. Για όσα δεν έχουν το e-mail του.</div>
                </div>
            </div>
            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary btn-sm" id="sender-save" wire:loading.attr="disabled">Αποθήκευση</button>
                <button type="button" class="btn btn-link btn-sm" wire:click="cancel">Άκυρο</button>
            </div>
        </form>
    @endif

    @if (! $total)
        <p id="senders-none" class="mb-0">Κανένας αποστολέας στη λίστα ακόμη: όλοι μένουν όπως είναι.</p>
    @elseif ($rows->isEmpty())
        <p class="mb-0">Κανένας αποστολέας της λίστας δεν ταιριάζει.</p>
    @else
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" id="senders-table">
                    <thead class="table-light"><tr><th scope="col">Ονομασία ({{ $total }})</th><th scope="col">E-mail</th><th scope="col">Άλλες ονομασίες</th><th scope="col" class="text-end">Ενέργειες</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php $s = $row['known_sender']; @endphp
                            <tr wire:key="sender-{{ $s->id }}" data-sender="{{ $s->id }}">
                                <td class="fw-semibold">{{ $s->name }}</td>
                                <td class="small text-break">@foreach ($s->addresses as $a)<div>{{ $a }}</div>@endforeach</td>
                                <td class="small text-break">
                                    @foreach ($s->aliases as $a)
                                        <div>{{ $a }}
                                            @if ($also = $row['unsure'][$a] ?? null)
                                                <div class="text-warning-emphasis sender-unsure"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Ταιριάζει και σε: {{ implode(', ', array_slice($also, 0, 3)) }}{{ count($also) > 3 ? ' κ.ά.' : '' }}. Μόνη της δεν
                                                    αρκεί για νέα e-mail: χρειάζεται και το e-mail του αποστολέα.</div>
                                            @endif
                                        </div>
                                    @endforeach
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary sender-edit" wire:click="edit({{ $s->id }})" aria-label="Αλλαγή: {{ $s->name }}">Αλλαγή</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger sender-delete" wire:click="delete({{ $s->id }})" aria-label="Αφαίρεση: {{ $s->name }}"
                                            wire:confirm="Αφαίρεση του αποστολέα «{{ $s->name }}» από τη λίστα; Τα πρωτόκολλα δεν αλλάζουν.">Αφαίρεση</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
