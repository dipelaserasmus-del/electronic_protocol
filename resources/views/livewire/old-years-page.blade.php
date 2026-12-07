{{-- AR01a: «Παλαιά έτη (ΑΡΙΑΔΝΗ)» (App\Livewire\OldYearsPage): the protocol years, their packages in the archive folder;
     the page refreshes itself while a package is written or checked. --}}
@php $size = fn ($b) => \App\Services\Archive\YearPackages::size((int) $b); @endphp
<div class="old-years-page" @if ($busy) wire:poll.5s @endif>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Παλαιά έτη (ΑΡΙΑΔΝΗ)</h1>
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
                <strong class="d-block">Τίποτα δεν αφαιρείται εδώ</strong>
                Η δημιουργία ενός πακέτου μόνο <strong>διαβάζει</strong> τα δεδομένα: το έτος μένει στην εφαρμογή όπως ήταν. Το πακέτο
                ελέγχεται αρχείο προς αρχείο στον φάκελο του αρχείου πριν μπει στη θέση του. Ο φάκελος δεν είναι κρυπτογραφημένος:
                φυλάξτε τον όπως τα αντίγραφα ασφαλείας, με ένα δεύτερο αντίγραφο σε άλλον δίσκο.
            </x-notice>
        </div>
    </div>

    @if ($message)
        <x-notice :type="$messageType" id="archive-message">{{ $message }}</x-notice>
    @endif

    @unless ($schedulerAlive)
        <x-notice type="error" id="scheduler-down">
            <strong>Η υπηρεσία «scheduler» δεν λειτουργεί</strong>: τα πακέτα που ζητάτε μένουν <em>Σε αναμονή</em> μέχρι να ξεκινήσει.
            Ζητήστε από τον υπεύθυνο του διακομιστή να την ξεκινήσει (<code>docker compose up -d</code>).
        </x-notice>
    @endunless

    <p class="mb-2" id="archive-folder">
        <i class="bi bi-hdd me-1" aria-hidden="true"></i>Φάκελος του αρχείου: <code>{{ $folder['path'] }}</code>
        @if ($folder['ready'])
            <span class="text-success ms-1"><i class="bi bi-check-circle" aria-hidden="true"></i> διαθέσιμος</span>
            @if ($folder['free'] !== null)<span class="text-body-secondary">· ελεύθερα {{ $size($folder['free']) }}</span>@endif
        @else
            <span class="text-danger ms-1" id="archive-folder-problem"><i class="bi bi-x-circle" aria-hidden="true"></i> {{ $folder['problem'] }}</span>
        @endif
    </p>

    <div class="table-responsive">
        <table class="table table-sm align-middle" id="old-years-table">
            <thead class="table-light">
                <tr>
                    <th scope="col">Έτος</th>
                    <th scope="col" class="text-end">Πρωτόκολλα</th>
                    <th scope="col" class="text-end">Αρχεία</th>
                    <th scope="col" class="text-end">Μέγεθος</th>
                    <th scope="col">Πακέτο στο αρχείο</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($years as $y)
                    @php $last = $y['last']; $current = $y['current']; @endphp
                    <tr wire:key="year-{{ $y['year'] }}" class="old-year-row" data-year="{{ $y['year'] }}"
                        data-status="{{ $last?->status ?? 'none' }}">
                        <td class="fw-semibold">{{ $y['year'] }}
                            @unless ($y['closed'])<span class="badge text-bg-secondary ms-1">σε χρήση</span>@endunless
                        </td>
                        <td class="text-end">{{ number_format($y['protocols'], 0, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($y['files'], 0, ',', '.') }}</td>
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
                                    {{ number_format($current->protocols, 0, ',', '.') }} πρωτόκολλα,
                                    {{ number_format($current->files, 0, ',', '.') }} αρχεία ({{ $size($current->bytes) }})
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
                        <td class="text-end text-nowrap">
                            @if ($last && in_array($last->status, [\App\Models\YearPackage::QUEUED, \App\Models\YearPackage::RUNNING], true))
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" wire:click="cancel({{ $last->id }})">Ακύρωση</button>
                            @elseif ($y['closed'] && $y['protocols'] > 0 && $folder['ready'])
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill package-make" wire:click="requestPackage({{ $y['year'] }})"
                                        @disabled($busy)
                                        @if ($current) data-confirm="Να γραφτεί ξανά το πακέτο του {{ $y['year'] }}; Το τωρινό αντικαθίσταται μόλις το νέο ελεγχθεί." @endif>
                                    {{ $current ? 'Νέο πακέτο' : 'Δημιουργία πακέτου' }}
                                </button>
                            @endif
                            @if ($current && ! $current->busy())
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill package-check" wire:click="check({{ $current->id }})" @disabled($busy)>Έλεγχος</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-body-secondary">Δεν υπάρχουν πρωτόκολλα.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="small text-body-secondary">Πακέτο γράφεται μόνο για έτη που έχουν κλείσει (πριν από το έτος σε χρήση). Ένα έτος
        περίπου 72 GB θέλει ώρες· γράφεται στο παρασκήνιο, ένα κάθε φορά, και στο μεταξύ δεν γίνεται πλήρες αντίγραφο ασφαλείας
        (γίνεται αμέσως μετά). Η αφαίρεση ενός έτους από την εφαρμογή έρχεται σε επόμενο βήμα.</p>
</div>
