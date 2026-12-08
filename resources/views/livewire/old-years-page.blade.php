{{-- AR01a: «Παλαιά έτη (ΑΡΙΑΔΝΗ)» (App\Livewire\OldYearsPage): the protocol years, their packages in the archive folder;
     the page refreshes itself while a package is written or checked.
     AR01b: detaching a year in two steps (App\Services\Archive\YearDetach): each row shows its state and only its next
     action; the confirmation cards #lock-confirm, #remove-confirm, #resume-confirm. --}}
@use('App\Models\DetachedYear', 'DY')
@php
    $size = fn ($b) => \App\Services\Archive\YearPackages::size((int) $b);
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp
<div class="old-years-page" @if ($busy || $detaching) wire:poll.5s @elseif ($schedulerPaused) wire:poll.15s @endif>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Παλαιά έτη (ΑΡΙΑΔΝΗ)</h1>
        @if ($ariadne)
            <a href="{{ $ariadne }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill" id="ariadne-open">
                <i class="bi bi-archive me-1" aria-hidden="true"></i>Άνοιγμα της ΑΡΙΑΔΝΗΣ</a>
        @endif
    </div>

    <div class="row row-cols-1 row-cols-lg-2 gx-2" id="archive-notes">
        <div class="col d-flex">
            <x-notice type="info" id="archive-about" class="flex-fill">
                <strong class="d-block">Τι είναι</strong>
                Τα έτη που δεν χρησιμοποιούνται πια καθημερινά φυλάσσονται στο <strong>αρχείο</strong>, σε έναν φάκελο σε άλλον δίσκο,
                και διαβάζονται από την εφαρμογή <strong>ΑΡΙΑΔΝΗ</strong> (μόνο ανάγνωση). Κάθε έτος γίνεται ένα <strong>πακέτο</strong>:
                ένας φάκελος με όλα τα πρωτόκολλα, τα συνημμένα, το ιστορικό και σελίδες που ανοίγουν <strong>χωρίς καμία
                εφαρμογή</strong>, με διπλό κλικ στο <code>index.html</code>, για αναζήτηση και εκτύπωση.
            </x-notice>
        </div>
        <div class="col d-flex">
            <x-notice type="warning" id="archive-safety" class="flex-fill">
                <strong class="d-block">Απόσπαση ενός έτους σε δύο βήματα</strong>
                <strong>1. Κλείδωμα &amp; απόκρυψη</strong>: με ελεγμένο πακέτο και ελεγμένο πλήρες αντίγραφο ασφαλείας του τελευταίου
                24ώρου, το έτος δεν αλλάζει πια, ελέγχεται ολόκληρο με το πακέτο και κρύβεται από την εφαρμογή· τίποτα δεν
                διαγράφεται και η «Επαναφορά» το φέρνει πίσω. <strong>2. Οριστική αφαίρεση</strong>, μία ημέρα μετά: τα αρχεία και οι
                εγγραφές του φεύγουν από την εφαρμογή και από τα πλήρη αντίγραφα — <strong>μία κατεύθυνση</strong>. Ο φάκελος του αρχείου
                δεν είναι κρυπτογραφημένος: φυλάξτε τον όπως τα αντίγραφα ασφαλείας, με ένα δεύτερο αντίγραφο σε άλλον δίσκο.
            </x-notice>
        </div>
    </div>

    @if ($message)
        <x-notice :type="$messageType" id="archive-message">{{ $message }}</x-notice>
    @endif

    @unless ($schedulerAlive)
        <x-notice type="error" id="scheduler-down">
            <strong>Η υπηρεσία «scheduler» δεν λειτουργεί</strong>: τα πακέτα και τα βήματα απόσπασης που ζητάτε μένουν <em>Σε αναμονή</em>
            μέχρι να ξεκινήσει. Ζητήστε από τον υπεύθυνο του διακομιστή να την ξεκινήσει (<code>docker compose up -d</code>).
        </x-notice>
    @endunless
    {{-- Z25: the scheduler runs, but its jobs wait for the database to be brought up to date (SchemaGate) --}}
    @if ($schedulerAlive && $schedulerPaused)
        <x-notice type="error" id="scheduler-paused">
            <strong>Οι προγραμματισμένες εργασίες έχουν σταματήσει προσωρινά</strong>:
            @if ($schedulerPaused === 'migrations')
                η εφαρμογή ενημερώθηκε, αλλά η βάση δεδομένων όχι ακόμη.
            @else
                η βάση δεδομένων δεν απαντά.
            @endif
            Τα πακέτα και τα βήματα απόσπασης που ζητάτε μένουν <em>Σε αναμονή</em> και ξεκινούν μόνα τους μόλις ο υπεύθυνος του διακομιστή ολοκληρώσει την ενημέρωση
            (<code>php artisan migrate --force</code>).
        </x-notice>
    @endif

    <p class="mb-2" id="archive-folder">
        <i class="bi bi-hdd me-1" aria-hidden="true"></i>Φάκελος του αρχείου: <code>{{ $folder['path'] }}</code>
        @if ($folder['ready'])
            <span class="text-success ms-1"><i class="bi bi-check-circle" aria-hidden="true"></i> διαθέσιμος</span>
            @if ($folder['free'] !== null)<span class="text-body-secondary">· ελεύθερα {{ $size($folder['free']) }}</span>@endif
        @else
            <span class="text-danger ms-1" id="archive-folder-problem"><i class="bi bi-x-circle" aria-hidden="true"></i> {{ $folder['problem'] }}</span>
        @endif
    </p>

    {{-- AR01b, step 1: the gates, two confirmations, the year typed, the password --}}
    @if ($locking !== null)
        @php $allOk = collect($gates)->every(fn ($g) => $g['problem'] === null); $url = \App\Support\Ariadne::url($locking); @endphp
        <div class="card border-warning shadow-sm mb-3" id="lock-confirm" wire:key="lock-{{ $locking }}">
            <div class="card-body">
                <h2 class="h6"><i class="bi bi-lock me-1" aria-hidden="true"></i>Κλείδωμα &amp; απόκρυψη του {{ $locking }}</h2>
                <ul class="small mb-2">
                    <li>Από τη στιγμή της αίτησης <strong>δεν καταχωρίζεται, δεν μετακινείται και δεν αλλάζει τίποτα</strong> στο {{ $locking }}.</li>
                    <li>Στο παρασκήνιο το πακέτο διαβάζεται ξανά αρχείο προς αρχείο και κάθε εγγραφή του έτους συγκρίνεται με αυτό· μετά το
                        έτος <strong>κρύβεται</strong> από τις λίστες, την αναζήτηση και τις σελίδες της εφαρμογής (φαίνεται στην ΑΡΙΑΔΝΗ).</li>
                    <li><strong>Τίποτα δεν διαγράφεται</strong> σε αυτό το βήμα: τα αρχεία και οι εγγραφές μένουν, και στα αντίγραφα ασφαλείας.
                        «Επαναφορά» το φέρνει πίσω όπως ήταν. Η οριστική αφαίρεση γίνεται, αν τη ζητήσετε, τουλάχιστον μία ημέρα μετά.</li>
                </ul>
                <ul class="list-unstyled small mb-3" id="lock-gates">
                    @foreach ($gates as $g)
                        <li class="lock-gate" data-gate="{{ $g['key'] }}" data-ok="{{ $g['problem'] === null ? '1' : '0' }}">
                            @if ($g['problem'] === null)
                                <span class="text-success"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ $g['label'] }}</span>
                            @else
                                <span class="text-danger"><i class="bi bi-x-circle-fill" aria-hidden="true"></i> {{ $g['label'] }}</span>
                                <div class="ms-4 text-danger">{{ $g['problem'] }}
                                    @if ($g['link'])<a href="{{ $g['link'] }}" class="ms-1">διόρθωση</a>@endif</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="form-check small">
                    <input class="form-check-input" type="checkbox" id="lock-ariadne" wire:model="ariadneShows">
                    <label class="form-check-label" for="lock-ariadne">Η ΑΡΙΑΔΝΗ δείχνει το έτος {{ $locking }}
                        @if ($url)(<a href="{{ $url }}" target="_blank" rel="noopener">άνοιγμα</a>)@else<span class="text-body-secondary">(η διεύθυνση της ΑΡΙΑΔΝΗΣ δεν έχει οριστεί: Ρυθμίσεις)</span>@endif</label>
                </div>
                <div class="form-check small mb-2">
                    <input class="form-check-input" type="checkbox" id="lock-second-copy" wire:model="secondCopy">
                    <label class="form-check-label" for="lock-second-copy">Το αρχείο έχει δεύτερο αντίγραφο (ευθύνη των διαχειριστών)
                        @if ($ariadne)(<a href="{{ $ariadne }}/status" target="_blank" rel="noopener">Κατάσταση στην ΑΡΙΑΔΝΗ</a>)@endif</label>
                </div>
                @error('confirm')<div class="text-danger small mb-2" id="lock-problem">{{ $message }}</div>@enderror
                <div class="row g-2 align-items-start">
                    <div class="col-sm-4">
                        <label class="form-label small mb-1" for="lock-year">Πληκτρολογήστε το έτος: <strong>{{ $locking }}</strong></label>
                        <input type="text" id="lock-year" class="form-control" wire:model="typedYear" autocomplete="off" inputmode="numeric">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small mb-1" for="lock-password">Ο κωδικός σας</label>
                        <input type="password" id="lock-password" class="form-control @error('password') is-invalid @enderror" wire:model="password" autocomplete="current-password">
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4 d-flex gap-2 align-items-end" style="padding-top: 1.6rem">
                        <button type="button" class="btn btn-warning rounded-pill" id="lock-go" wire:click="lock({{ $locking }})" @disabled(! $allOk)>Κλείδωμα</button>
                        <button type="button" class="btn btn-outline-secondary rounded-pill" wire:click="closeCard">Άκυρο</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- AR01b, step 2: what leaves, one way, the year typed, the password, «κατανοώ» --}}
    @if ($removing !== null)
        @php $c = (array) ($cardRow['detached']?->package_counts ?? []); @endphp
        <div class="card border-danger shadow-sm mb-3" id="remove-confirm" wire:key="remove-{{ $removing }}">
            <div class="card-body">
                <h2 class="h6 text-danger"><i class="bi bi-trash3 me-1" aria-hidden="true"></i>Οριστική αφαίρεση του {{ $removing }} — μία κατεύθυνση</h2>
                <ul class="small mb-3">
                    <li>Φεύγουν από την εφαρμογή: <strong>{{ $n($c['protocols'] ?? $cardRow['protocols'] ?? 0) }} πρωτόκολλα</strong>,
                        {{ $n(($c['attachments'] ?? 0) + ($c['missing_files'] ?? 0)) }} συνημμένα με {{ $n($c['files'] ?? $cardRow['files'] ?? 0) }} αρχεία
                        ({{ $size($c['bytes'] ?? $cardRow['bytes'] ?? 0) }}), {{ $n($c['deleted_protocols'] ?? 0) }} διαγραμμένα πρωτόκολλα του κάδου.</li>
                    <li>Το <strong>ιστορικό ενεργειών</strong> του έτους ({{ $n($c['history'] ?? 0) }} εγγραφές) φεύγει μαζί του· υπάρχει στο πακέτο (ΑΡΙΑΔΝΗ).</li>
                    <li>Τα <strong>πλήρη αντίγραφα ασφαλείας</strong> αφήνουν τα αρχεία του (ελευθερώνεται χώρος)· ένα παλαιότερο αντίγραφο
                        που επαναφέρεται δεν το ξαναφέρνει. Τα ετήσια αρχεία (<code>year-{{ $removing }}.zip</code>) μένουν· τα διαγράφετε εσείς, αν θέλετε.</li>
                    <li>Πρώτα ελέγχονται ξανά το πακέτο και κάθε εγγραφή· αν κάτι διαφέρει, <strong>δεν διαγράφεται τίποτα</strong>. Μόλις ξεκινήσει
                        η διαγραφή, <strong>δεν αναιρείται</strong>: το έτος μένει μόνο στο αρχείο ΑΡΙΑΔΝΗ.</li>
                </ul>
                <div class="form-check small mb-2">
                    <input class="form-check-input" type="checkbox" id="remove-understood" wire:model="understood">
                    <label class="form-check-label" for="remove-understood">Κατανοώ ότι είναι οριστικό· το έτος δεν θα ξαναμπεί στην εφαρμογή
                        και τα αρχεία του θα φύγουν και από τα πλήρη αντίγραφα</label>
                </div>
                @error('confirm')<div class="text-danger small mb-2" id="remove-problem">{{ $message }}</div>@enderror
                <div class="row g-2 align-items-start">
                    <div class="col-sm-4">
                        <label class="form-label small mb-1" for="remove-year">Πληκτρολογήστε το έτος: <strong>{{ $removing }}</strong></label>
                        <input type="text" id="remove-year" class="form-control" wire:model="typedYear" autocomplete="off" inputmode="numeric">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small mb-1" for="remove-password">Ο κωδικός σας</label>
                        <input type="password" id="remove-password" class="form-control @error('password') is-invalid @enderror" wire:model="password" autocomplete="current-password">
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4 d-flex gap-2 align-items-end" style="padding-top: 1.6rem">
                        <button type="button" class="btn btn-danger rounded-pill" id="remove-go" wire:click="remove({{ $removing }})">Οριστική αφαίρεση</button>
                        <button type="button" class="btn btn-outline-secondary rounded-pill" wire:click="closeCard">Άκυρο</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- AR01b: a removal that stopped goes on --}}
    @if ($resuming !== null)
        <div class="card border-danger shadow-sm mb-3" id="resume-confirm" wire:key="resume-{{ $resuming }}">
            <div class="card-body">
                <h2 class="h6 text-danger">Συνέχεια της αφαίρεσης του {{ $resuming }}</h2>
                <p class="small mb-1 text-break" style="white-space: pre-line">{{ $cardRow['detached']?->error }}</p>
                <p class="small">Ό,τι διαγράφηκε ήδη δεν επανέρχεται. Διορθώστε πρώτα την αιτία (π.χ. επαναφέρετε το αρχείο που διαφέρει από το
                    πακέτο, συνδέστε τον φάκελο του αρχείου)· αλλιώς η αφαίρεση θα σταματήσει ξανά στο ίδιο σημείο.</p>
                @error('confirm')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                <div class="row g-2 align-items-start">
                    <div class="col-sm-4">
                        <label class="form-label small mb-1" for="resume-password">Ο κωδικός σας</label>
                        <input type="password" id="resume-password" class="form-control @error('password') is-invalid @enderror" wire:model="password" autocomplete="current-password">
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4 d-flex gap-2 align-items-end" style="padding-top: 1.6rem">
                        <button type="button" class="btn btn-danger rounded-pill" id="resume-go" wire:click="resume({{ $resuming }})">Συνέχεια</button>
                        <button type="button" class="btn btn-outline-secondary rounded-pill" wire:click="closeCard">Άκυρο</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="table-responsive">
        <table class="table table-sm align-middle" id="old-years-table">
            <thead class="table-light">
                <tr>
                    <th scope="col">Έτος</th>
                    <th scope="col" class="text-end">Πρωτόκολλα</th>
                    <th scope="col" class="text-end">Αρχεία</th>
                    <th scope="col" class="text-end">Μέγεθος</th>
                    <th scope="col">Πακέτο στο αρχείο</th>
                    <th scope="col">Απόσπαση</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($years as $y)
                    @php
                        $last = $y['last']; $current = $y['current']; $d = $y['detached'];
                        $state = $d?->state ?? DY::OPEN;
                        $checking = in_array($state, [DY::REMOVE_REQUESTED, DY::REMOVE_CHECKING], true);
                        $oneWay = $state === DY::REMOVING;
                        $url = \App\Support\Ariadne::url($y['year']);
                    @endphp
                    <tr wire:key="year-{{ $y['year'] }}" class="old-year-row" data-year="{{ $y['year'] }}"
                        data-status="{{ $last?->status ?? 'none' }}" data-detach="{{ $oneWay && $d->blocked ? 'blocked' : $state }}">
                        <td class="fw-semibold">{{ $y['year'] }}
                            @unless ($y['closed'])<span class="badge text-bg-secondary ms-1">σε χρήση</span>@endunless
                        </td>
                        <td class="text-end">{{ $n($y['protocols']) }}</td>
                        <td class="text-end">{{ $n($y['files']) }}</td>
                        <td class="text-end small text-nowrap">{{ $y['bytes'] ? $size($y['bytes']) : '' }}</td>
                        <td class="small package-state">
                            @if ($last && $last->status === \App\Models\YearPackage::QUEUED)
                                <span class="badge text-bg-info">Σε αναμονή</span>
                            @elseif ($last && $last->status === \App\Models\YearPackage::RUNNING)
                                <span class="badge text-bg-primary">Γράφεται</span>
                                <span class="text-body-secondary package-progress">{{ $last->progress }}</span>
                            @elseif ($last && $last->status === \App\Models\YearPackage::FAILED)
                                <span class="badge text-bg-danger">Απέτυχε</span>
                                <div class="text-danger text-break package-error" style="white-space: pre-line">{{ $last->error }}</div>
                            @endif
                            @if ($current)
                                <div class="package-ok">
                                    <span class="badge text-bg-success">Πακέτο ✓</span>
                                    {{ $current->finished_at->format('d/m/Y H:i') }} ·
                                    {{ $n($current->protocols) }} πρωτόκολλα,
                                    {{ $n($current->files) }} αρχεία ({{ $size($current->bytes) }})
                                    @if ($current->missing_files)
                                        <span class="text-warning-emphasis">· {{ $current->missing_files }} αρχεία έλειπαν ήδη από την εφαρμογή</span>
                                    @endif
                                    <div class="text-body-secondary"><code>{{ $current->path() }}</code></div>
                                    @if (in_array($current->check_status, [\App\Models\YearPackage::QUEUED, \App\Models\YearPackage::RUNNING], true))
                                        <span class="badge text-bg-info">Έλεγχος…</span>
                                    @elseif ($current->check_status === \App\Models\YearPackage::FAILED)
                                        <span class="badge text-bg-danger">Ο έλεγχος βρήκε προβλήματα</span>
                                        <div class="text-danger text-break package-check-error" style="white-space: pre-line">{{ $current->check_error }}</div>
                                    @elseif ($current->checked_at)
                                        <span class="text-success package-checked">ελέγχθηκε {{ $current->checked_at->format('d/m/Y H:i') }}</span>
                                    @endif
                                </div>
                            @elseif (! $last)
                                <span class="text-body-secondary">—</span>
                            @endif
                        </td>
                        <td class="small detach-state">
                            @if ($state === DY::OPEN)
                                <span class="text-body-secondary">Στην εφαρμογή</span>
                            @elseif (in_array($state, [DY::LOCK_REQUESTED, DY::LOCKING], true))
                                <span class="badge text-bg-info">Κλειδώνεται…</span>
                                <span class="text-body-secondary detach-progress">{{ $d->progress }}</span>
                                <div class="text-body-secondary">Το έτος δεν αλλάζει πια· φαίνεται ακόμη στην εφαρμογή.</div>
                            @elseif ($state === DY::LOCKED)
                                <span class="badge text-bg-warning">Κλειδωμένο</span>
                                @if ($d->locked_at) από {{ $d->locked_at->format('d/m/Y H:i') }}@endif
                                <div class="text-body-secondary">Κρυμμένο από την εφαρμογή· τα αρχεία και οι εγγραφές του μένουν.</div>
                            @elseif ($checking)
                                <span class="badge text-bg-danger">Αφαίρεση: έλεγχος…</span>
                                <span class="text-body-secondary detach-progress">{{ $d->progress }}</span>
                                <div class="text-body-secondary">Τίποτα δεν έχει διαγραφεί ακόμη.</div>
                            @elseif ($oneWay && $d->blocked)
                                <span class="badge text-bg-danger">Σταμάτησε</span>
                            @elseif ($oneWay)
                                <span class="badge text-bg-danger">Αφαιρείται…</span>
                                <span class="text-body-secondary detach-progress">{{ $d->progress }}</span>
                                <div class="fw-semibold">Δεν αναιρείται.</div>
                            @elseif ($state === DY::REMOVED)
                                @php $rc = (array) $d->removed_counts; @endphp
                                <span class="badge text-bg-success">Αποσπάστηκε ✓</span>
                                {{ $d->removed_at?->format('d/m/Y H:i') }}
                                <div class="text-body-secondary detach-removed">{{ $n($rc['protocols'] ?? ($d->package_counts['protocols'] ?? 0)) }} πρωτόκολλα,
                                    {{ $n($rc['files'] ?? 0) }} αρχεία ({{ $size($rc['bytes'] ?? 0) }}) αφαιρέθηκαν.
                                    @if ($d->released_at)
                                        Χώρος αντιγράφων: ελευθερώθηκαν {{ $size($d->released_bytes) }}.
                                    @else
                                        <span class="text-warning-emphasis">Χώρος αντιγράφων: εκκρεμεί{{ $d->release_error ? ': '.$d->release_error : '' }}.</span>
                                    @endif
                                </div>
                            @endif
                            @if ($d?->error)
                                <div class="text-danger text-break detach-error" style="white-space: pre-line">{{ $d->error }}</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-flex flex-wrap justify-content-end gap-1">
                            @if ($state === DY::OPEN)
                                @if ($last && in_array($last->status, [\App\Models\YearPackage::QUEUED, \App\Models\YearPackage::RUNNING], true))
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" wire:click="cancel({{ $last->id }})">Ακύρωση</button>
                                @elseif ($y['closed'] && $y['protocols'] > 0 && $folder['ready'])
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill package-make" wire:click="requestPackage({{ $y['year'] }})"
                                            @disabled($busy || $detaching)
                                            @if ($current) data-confirm="Να γραφτεί ξανά το πακέτο του {{ $y['year'] }}; Το τωρινό αντικαθίσταται μόλις το νέο ελεγχθεί." @endif>
                                        {{ $current ? 'Νέο πακέτο' : 'Δημιουργία πακέτου' }}
                                    </button>
                                @endif
                                @if ($current && ! $current->busy())
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill package-check" wire:click="check({{ $current->id }})" @disabled($busy)>Έλεγχος</button>
                                @endif
                                @if ($current && $current->check_status === \App\Models\YearPackage::OK)
                                    @if ($y['year'] <= $newest)
                                        <button type="button" class="btn btn-sm btn-warning rounded-pill detach-lock" wire:click="askLock({{ $y['year'] }})"
                                                @disabled($busy || $detaching)>Κλείδωμα &amp; απόκρυψη…</button>
                                    @else
                                        <span class="small text-body-secondary detach-too-recent">Δεν αποσπάται: το τρέχον έτος και τα τρία πριν από αυτό
                                            (νεότερο που αποσπάται: {{ $newest }})</span>
                                    @endif
                                @endif
                            @elseif (in_array($state, [DY::LOCK_REQUESTED, DY::LOCKING], true))
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill detach-cancel" wire:click="unlock({{ $y['year'] }})"
                                        data-confirm="Να ακυρωθεί το κλείδωμα του {{ $y['year'] }}; Το έτος μένει στην εφαρμογή όπως ήταν.">Ακύρωση</button>
                            @elseif ($state === DY::LOCKED)
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill detach-unlock" wire:click="unlock({{ $y['year'] }})"
                                        data-confirm="Να επιστρέψει το {{ $y['year'] }} στην εφαρμογή; Φαίνεται και αλλάζει ξανά όπως πριν.">Επαναφορά</button>
                                @if ($d->error)
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill detach-remove" disabled title="{{ $d->error }}">Οριστική αφαίρεση…</button>
                                @elseif ($d->remove_after && now()->lessThan($d->remove_after))
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill detach-remove" disabled>Οριστική αφαίρεση…</button>
                                    <span class="small text-body-secondary detach-remove-after">από {{ $d->remove_after->format('d/m/Y H:i') }}</span>
                                @else
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill detach-remove" wire:click="askRemove({{ $y['year'] }})"
                                            @disabled($busy || $detaching)>Οριστική αφαίρεση…</button>
                                @endif
                            @elseif ($checking)
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill detach-unlock" wire:click="unlock({{ $y['year'] }})"
                                        data-confirm="Να σταματήσει η αφαίρεση και να επιστρέψει το {{ $y['year'] }} στην εφαρμογή;">Επαναφορά</button>
                            @elseif ($oneWay && $d->blocked)
                                <button type="button" class="btn btn-sm btn-danger rounded-pill detach-resume" wire:click="askResume({{ $y['year'] }})">Συνέχεια…</button>
                            @endif
                            @if (in_array($state, [DY::LOCKED, DY::REMOVED], true) && $url)
                                <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary rounded-pill detach-ariadne">
                                    <i class="bi bi-archive me-1" aria-hidden="true"></i>Άνοιγμα στην ΑΡΙΑΔΝΗ</a>
                            @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-body-secondary">Δεν υπάρχουν πρωτόκολλα.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="small text-body-secondary">Πακέτο γράφεται μόνο για έτη που έχουν κλείσει (πριν από το έτος σε χρήση). Ένα έτος
        περίπου 72 GB θέλει ώρες· γράφεται στο παρασκήνιο, ένα κάθε φορά, και στο μεταξύ δεν γίνεται πλήρες αντίγραφο ασφαλείας
        (γίνεται αμέσως μετά). Αποσπάται μόνο ένα έτος με πακέτο, όχι το τρέχον και τα τρία πριν από αυτό (νεότερο που αποσπάται:
        {{ $newest }}), ένα κάθε φορά· οι έλεγχοι και η διαγραφή γίνονται στο παρασκήνιο, και μένουν στο ιστορικό ενεργειών και
        στα e-mail των διαχειριστών.</p>
</div>
