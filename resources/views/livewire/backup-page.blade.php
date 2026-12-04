{{-- R6q: the full backups (App\Services\Backups\FullBackups): asked for here, made by the scheduler; the page refreshes
     itself while one waits, runs or is checked. R6p: the daily backups under them (App\Services\Backups\DailyBackups).
     The database-only copies (R6c) are gone. --}}
@php $size = fn ($b) => \App\Support\FileBadge::size((int) $b); @endphp
<div class="backup-page" @if ($fullBusy) wire:poll.5s @endif>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Αντίγραφα ασφαλείας</h1>
        <x-page-preferences backups />   {{-- R3l: the page's own choices (⚙); R6p: the backup e-mails to me --}}
    </div>

    {{-- R6q: the full backups --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mt-3 mb-2">
        <h2 class="h5 mb-0 me-auto"><i class="bi bi-safe me-1" aria-hidden="true"></i>Πλήρη αντίγραφα</h2>
        <x-pill-actions class="flex-grow-0">
            <x-pill variant="primary" wire:click="requestFull" wire:loading.attr="disabled" wire:target="requestFull" id="full-run" :disabled="$fullBusy">
                <i class="bi bi-play-circle me-1" aria-hidden="true"></i>Πλήρες αντίγραφο τώρα
            </x-pill>
        </x-pill-actions>
    </div>
    <x-notice type="info" id="full-about">
        Ένα πλήρες αντίγραφο περιέχει <strong>ολόκληρη τη βάση δεδομένων και όλα τα αρχεία</strong> (συνημμένα, κάδος,
        σφραγίδα, λογότυπο): από αυτό ξαναστήνεται η εφαρμογή όπως ήταν εκείνη τη στιγμή. Κάθε αρχείο φυλάσσεται
        <strong>μία φορά</strong>, όσα αντίγραφα κι αν το περιέχουν· ένα νέο αντίγραφο προσθέτει μόνο τη βάση και τα νέα αρχεία
        (το πρώτο αντιγράφει όλα τα αρχεία και αργεί). Γίνεται στο παρασκήνιο· η σελίδα δείχνει την πρόοδο.
        Φάκελος: <code class="text-break">{{ $fullRoot }}</code>@unless ($dailyChosen) (της εφαρμογής, στον ίδιο δίσκο: ορίστε
        φάκελο εκτός διακομιστή στις <a href="{{ url('/settings?section=backups') }}">Ρυθμίσεις → Αντίγραφα ασφαλείας</a>)@endunless.
    </x-notice>
    {{-- owner, 2026-12-04: a backup made while people work --}}
    <x-notice type="info" id="full-working-hours">
        Ένα αντίγραφο περιέχει ό,τι είχε καταχωριστεί <strong>τη στιγμή που αντιγράφεται η βάση δεδομένων</strong>. Αν γίνει
        ενώ εργάζονται χρήστες, όσα πρωτόκολλα και συνημμένα καταχωριστούν ή αλλάξουν μετά από εκείνη τη στιγμή δεν
        περιλαμβάνονται (θα είναι στο επόμενο αντίγραφο). Για ένα αντίγραφο από το οποίο σκοπεύετε να κάνετε επαναφορά
        (π.χ. πριν από μια ενημέρωση), προτιμήστε ώρα που δεν εργάζεται κανείς.
    </x-notice>
    <x-notice type="warning" id="full-env">
        <strong>Το αρχείο .env δεν περιλαμβάνεται</strong> στα αντίγραφα: έχει τους κωδικούς της βάσης δεδομένων και του e-mail και
        το κλειδί της εφαρμογής (APP_KEY), χωρίς το οποίο δεν λειτουργεί η σύνδεση με κωδικό από εφαρμογή κινητού μετά από
        επαναφορά σε νέο διακομιστή. Ζητήστε από τον υπεύθυνο του διακομιστή να κρατά ένα αντίγραφό του χωριστά, σε ασφαλές
        μέρος (<code>./ops.sh backup</code> το περιέχει).
    </x-notice>
    <div class="card shadow-sm mb-4">
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0" id="full-table">
            <thead class="table-light">
                <tr>
                    <th scope="col">Δημιουργήθηκε</th>
                    <th scope="col">Αποτέλεσμα</th>
                    <th scope="col" class="text-end">Πρωτόκολλα</th>
                    <th scope="col" class="text-end">Αρχεία</th>
                    <th scope="col" class="text-end">Βάση</th>
                    <th scope="col">Έλεγχος</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($full as $b)
                    <tr wire:key="f-{{ $b->id }}" class="full-row" data-id="{{ $b->id }}" data-status="{{ $b->status }}">
                        <td class="text-nowrap">
                            {{ ($b->finished_at ?? $b->requested_at)->format('d/m/Y H:i') }}
                            <div class="small text-body-secondary">
                                @if ($b->kind === 'manual') χειροκίνητο @elseif ($b->kind === 'scheduled') προγραμματισμένο @else πριν από επαναφορά @endif
                                @if ($b->app_commit) · έκδοση <span title="{{ $b->app_commit }}">{{ substr($b->app_commit, 0, 7) }}</span>@endif
                            </div>
                        </td>
                        <td>
                            @if ($b->status === \App\Models\FullBackup::OK)
                                <span class="badge text-bg-success">Ολοκληρώθηκε</span>
                                @unless ($b->databasePath())<div class="small text-danger">δεν βρίσκεται στον φάκελο</div>@endunless
                            @elseif ($b->status === \App\Models\FullBackup::QUEUED)
                                <span class="badge text-bg-secondary">Σε αναμονή</span>
                                <div class="small text-body-secondary">ξεκινά μέσα σε ένα λεπτό</div>
                            @elseif ($b->status === \App\Models\FullBackup::RUNNING)
                                <span class="badge text-bg-info"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Σε εξέλιξη</span>
                                @if ($b->progress)<div class="small text-body-secondary">{{ $b->progress }}</div>@endif
                            @else
                                <span class="badge text-bg-danger">Σφάλμα</span>
                                <div class="small text-danger text-break full-error">{{ $b->error }}</div>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if ($b->status === \App\Models\FullBackup::OK)
                                {{ $b->protocols }}
                                @if ($b->years)<div class="small text-body-secondary">έτη {{ $b->years }}</div>@endif
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if ($b->status === \App\Models\FullBackup::OK)
                                {{ $b->files }} <span class="small text-body-secondary">({{ $size($b->files_bytes) }})</span>
                                <div class="small text-body-secondary" title="Αρχεία που αντιγράφηκαν σε αυτό· τα υπόλοιπα υπήρχαν ήδη από προηγούμενο">νέα {{ $b->new_files }} ({{ $size($b->new_bytes) }})</div>
                            @endif
                        </td>
                        <td class="text-end text-nowrap small">{{ $b->database_bytes ? $size($b->database_bytes) : '' }}</td>
                        <td class="small">
                            @if ($b->verify_status === \App\Models\FullBackup::OK)
                                <span class="text-success"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>εντάξει {{ $b->verified_at->format('d/m H:i') }}</span>
                            @elseif ($b->verify_status === \App\Models\FullBackup::FAILED)
                                <span class="text-danger full-verify-error text-break" style="white-space: pre-line">{{ $b->verify_error }}</span>
                            @elseif (in_array($b->verify_status, [\App\Models\FullBackup::QUEUED, \App\Models\FullBackup::RUNNING], true))
                                <span class="text-body-secondary">{{ $b->progress ?? 'σε αναμονή…' }}</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if ($b->status === \App\Models\FullBackup::OK && ! $b->busy())
                                @if ($b->databasePath())
                                    <a class="btn btn-sm btn-outline-primary rounded-pill" href="{{ url('/downloadFullBackup/'.$b->id) }}" title="Μόνο η βάση δεδομένων (vasi.sql.gz)">Λήψη βάσης</a>
                                @endif
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" wire:click="verifyFull({{ $b->id }})"
                                        title="Ξαναδιαβάζει κάθε αρχείο και το συγκρίνει με το αποτύπωμά του">Έλεγχος</button>
                            @endif
                            @if (! $b->busy())
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" wire:click="deleteFull({{ $b->id }})"
                                        data-confirm="Να διαγραφεί το πλήρες αντίγραφο της {{ ($b->finished_at ?? $b->requested_at)->format('d/m/Y H:i') }}; Τα αρχεία που χρειάζονται άλλα αντίγραφα μένουν.">Διαγραφή</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-body-secondary py-4">Δεν υπάρχει πλήρες αντίγραφο ακόμη.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
        @php $lastOk = $full->firstWhere('status', \App\Models\FullBackup::OK); @endphp
        @if ($lastOk && $lastOk->store_bytes)
            <div class="card-footer small text-body-secondary" id="full-space">Χώρος όλων των πλήρων αντιγράφων στον φάκελο: {{ $size($lastOk->store_bytes) }} (μετά το τελευταίο).</div>
        @endif
    </div>

    {{-- R6p: the daily backups --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mt-3 mb-2">
        <h2 class="h5 mb-0 me-auto"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Ημερήσια αντίγραφα</h2>
        <x-pill-actions class="flex-grow-0">
            <x-pill variant="primary" wire:click="runDaily" wire:loading.attr="disabled" wire:target="runDaily" id="daily-run">
                <span wire:loading.remove wire:target="runDaily"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>Αντίγραφο τώρα</span>
                <span wire:loading wire:target="runDaily">Δημιουργία…</span>
            </x-pill>
        </x-pill-actions>
    </div>
    <x-notice :type="$dailyOn ? 'info' : 'warning'" id="daily-state">
        @if ($dailyOn)
            Ενεργό: κάθε μέρα στις <strong>{{ \App\Services\Backups\DailyBackups::time() }}</strong> (επόμενο {{ $dailyNext->format('d/m/Y H:i') }}),
            με τα πρωτόκολλα της ημέρας σε αρχείο CSV και τα συνημμένα τους.
            Φάκελος: <code class="text-break">{{ $dailyDir }}</code>@unless ($dailyChosen) (της εφαρμογής: κατεβάστε τα και κρατήστε τα και σε άλλο μέσο)@endunless.
        @else
            Το ημερήσιο αντίγραφο είναι <strong>ανενεργό</strong>. Ενεργοποιείται στις
            <a href="{{ url('/settings?section=backups') }}">Ρυθμίσεις → Αντίγραφα ασφαλείας</a>· «Αντίγραφο τώρα» λειτουργεί πάντα.
        @endif
        @if ($dailyOn) <a href="{{ url('/settings?section=backups') }}" class="ms-1">Ρυθμίσεις</a> @endif
    </x-notice>
    <div class="card shadow-sm mb-4">
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0" id="daily-table">
            <thead class="table-light">
                <tr>
                    <th scope="col">Ημέρα</th>
                    <th scope="col">Αποτέλεσμα</th>
                    <th scope="col" class="text-end" title="νέα / με αλλαγές / διαγραμμένα">Πρωτόκολλα</th>
                    <th scope="col" class="text-end">Συνημμένα</th>
                    <th scope="col">Αρχείο</th>
                    <th scope="col" class="text-end">Μέγεθος</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daily as $r)
                    @php $path = $r->archivePath(); @endphp
                    <tr wire:key="d-{{ $r->id }}" class="daily-row" data-id="{{ $r->id }}" data-status="{{ $r->status }}">
                        <td class="text-nowrap">
                            {{ $r->day->format('d/m/Y') }}
                            <div class="small text-body-secondary">
                                @if ($r->window_from && $r->window_from->lessThan($r->day))
                                    αλλαγές από {{ $r->window_from->format('d/m H:i') }} έως {{ $r->window_to->format('H:i') }}
                                @else
                                    έως {{ $r->window_to->format('H:i') }}
                                @endif
                                @if ($r->kind === 'catch-up') · <span title="Ο διακομιστής ήταν κλειστός την ώρα του· έγινε {{ $r->started_at->format('d/m H:i') }}">καθυστερημένο</span>
                                @elseif ($r->kind === 'manual') · χειροκίνητο @endif
                            </div>
                        </td>
                        <td>
                            @if ($r->status === \App\Models\DailyBackup::OK)
                                <span class="badge text-bg-success">Ολοκληρώθηκε</span>
                                @if ($r->fell_back)<span class="badge text-bg-warning" title="{{ $r->error }}">στον φάκελο της εφαρμογής</span>@endif
                            @elseif ($r->status === \App\Models\DailyBackup::RUNNING)
                                <span class="badge text-bg-secondary">Σε εξέλιξη</span>
                            @else
                                <span class="badge text-bg-danger">Σφάλμα</span>
                                <div class="small text-danger text-break daily-error">{{ $r->error }}</div>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            {{ $r->protocols_new }} / {{ $r->protocols_changed }} / {{ $r->protocols_deleted }}
                        </td>
                        <td class="text-end text-nowrap">
                            {{ $r->attachments }}
                            @if ($r->attachments_bytes)<div class="small text-body-secondary">{{ $size($r->attachments_bytes) }}</div>@endif
                            @if ($r->missing_files)<div class="small text-danger" title="Αναφέρονται στο CSV">{{ $r->missing_files }} λείπουν</div>@endif
                        </td>
                        <td class="text-break small">
                            @if ($r->archive)
                                {{ $r->archive }}
                                @if ($r->with_database)<span class="badge text-bg-light border">+ βάση</span>@endif
                                @unless ($path)<div class="text-danger">δεν βρίσκεται στον φάκελο</div>@endunless
                            @elseif ($r->status === \App\Models\DailyBackup::OK)
                                <span class="text-body-secondary">διαγράφηκε</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap small">{{ $r->size ? $size($r->size) : '' }}</td>
                        <td class="text-end text-nowrap">
                            @if ($path)
                                <a class="btn btn-sm btn-outline-primary rounded-pill" href="{{ url('/downloadDailyBackup/'.$r->id) }}">Λήψη</a>
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" wire:click="deleteDaily({{ $r->id }})"
                                        data-confirm="Να διαγραφεί το {{ $r->archive }};">Διαγραφή</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-body-secondary py-4">Δεν υπάρχει ημερήσιο αντίγραφο ακόμη.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>
</div>
