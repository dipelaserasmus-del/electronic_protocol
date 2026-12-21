{{-- R6q: the full backups (App\Services\Backups\FullBackups): asked for here, made by the scheduler; the page refreshes
     itself while one waits, runs or is checked. R6p: the daily backups under them (App\Services\Backups\DailyBackups).
     The database-only copies (R6c) are gone. --}}
@php $size = fn ($b) => \App\Support\FileBadge::size((int) $b); @endphp
{{-- R6t: also while the scheduler is not running (Z25: or holds its jobs back), so the warning goes away by itself once it is started --}}
<div class="backup-page" @if ($fullBusy) wire:poll.5s @elseif (! $schedulerAlive || $schedulerPaused) wire:poll.15s @endif>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Αντίγραφα ασφαλείας</h1>
        <x-page-preferences backups />   {{-- R3l: the page's own choices (⚙); R6p: the backup e-mails to me --}}
    </div>

    {{-- R6q: the full backups --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mt-3 mb-2">
        <h2 class="h5 mb-0 me-auto"><i class="bi bi-safe me-1" aria-hidden="true"></i>Πλήρη αντίγραφα</h2>
        <x-pill-actions class="flex-grow-0">
            <x-pill variant="primary" wire:click="requestFull" wire:loading.attr="disabled" wire:target="requestFull" id="full-run" :disabled="$fullBlocked"
                    :wire:confirm="$detachedLines ? 'Νέο πλήρες αντίγραφο. '.implode(' ', $detachedLines) : null">
                <i class="bi bi-play-circle me-1" aria-hidden="true"></i>Πλήρες αντίγραφο τώρα
            </x-pill>
        </x-pill-actions>
    </div>
    @if ($detachedLines)
        {{-- AR01c: the years detached to ΑΡΙΑΔΝΗ are not in the backups (removed) or still are (locked) --}}
        <x-notice type="info" id="detached-years">
            @foreach ($detachedLines as $line)
                <div>{{ $line }}</div>
            @endforeach
            <div>Τα παλαιά αντίγραφα κρατούν ακόμη στη βάση τους τις εγγραφές του μητρώου αυτών των ετών (λίγα MB, χωρίς τα αρχεία)·
                κάθε επαναφορά τις αφαιρεί ξανά. <a href="{{ url('/old-years') }}">Παλαιά έτη (ΑΡΙΑΔΝΗ)</a></div>
        </x-notice>
    @endif
    {{-- R6t (owner, 2026-12-04: a backup «Σε αναμονή» for an hour): nothing makes what is asked for without the scheduler --}}
    @unless ($schedulerAlive)
        <x-notice type="error" id="scheduler-down">
            <strong>Η υπηρεσία «scheduler» δεν λειτουργεί</strong>
            ({{ $schedulerLast ? 'τελευταία φορά '.$schedulerLast->format('d/m/Y H:i') : 'δεν έχει λειτουργήσει ποτέ' }}).
            Αυτή φτιάχνει τα πλήρη αντίγραφα και τους ελέγχους τους, το προγραμματισμένο και το ημερήσιο αντίγραφο: όσα ζητάτε
            μένουν <em>Σε αναμονή</em> μέχρι να ξεκινήσει. Ζητήστε από τον υπεύθυνο του διακομιστή να την ξεκινήσει
            (<code>docker compose up -d</code> στον φάκελο της εφαρμογής). Ένα αντίγραφο σε αναμονή μπορείτε να το ακυρώσετε.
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
            Τα πλήρη αντίγραφα, οι έλεγχοί τους, το προγραμματισμένο και το ημερήσιο αντίγραφο μένουν <em>Σε αναμονή</em> και ξεκινούν μόνα τους μόλις ο υπεύθυνος του διακομιστή ολοκληρώσει την ενημέρωση
            (<code>php artisan migrate --force</code>).
        </x-notice>
    @endif
    {{-- owner, 2026-12-04 (R6w): the three notes always shown, side by side on a wide screen, one under the other on a
         narrow one --}}
    <div class="row row-cols-1 row-cols-lg-3 gx-2" id="full-notes">
        <div class="col d-flex">
            <x-notice type="info" id="full-about" class="flex-fill">
                <strong class="d-block">Τι περιέχει</strong>
                Ένα πλήρες αντίγραφο περιέχει <strong>ολόκληρη τη βάση δεδομένων και όλα τα αρχεία</strong> (συνημμένα, κάδος,
                σφραγίδα, λογότυπο): από αυτό ξαναστήνεται η εφαρμογή όπως ήταν εκείνη τη στιγμή. Κάθε αρχείο φυλάσσεται
                <strong>μία φορά</strong>, όσα αντίγραφα κι αν το περιέχουν· ένα νέο αντίγραφο προσθέτει μόνο τη βάση και τα νέα αρχεία
                (το πρώτο αντιγράφει όλα τα αρχεία και αργεί). Γίνεται στο παρασκήνιο· η σελίδα δείχνει την πρόοδο.
                Φάκελος: <code class="text-break">{{ $fullRoot }}</code>@unless ($dailyChosen) (της εφαρμογής, στον ίδιο δίσκο: ορίστε
                φάκελο εκτός διακομιστή στις <a href="{{ url('/settings?section=backups') }}">Ρυθμίσεις → Αντίγραφα ασφαλείας</a>)@endunless.
            </x-notice>
        </div>
        {{-- owner, 2026-12-04: a backup made while people work --}}
        <div class="col d-flex">
            <x-notice type="info" id="full-working-hours" class="flex-fill">
                <strong class="d-block">Η στιγμή του αντιγράφου</strong>
                Ένα αντίγραφο περιέχει ό,τι είχε καταχωριστεί <strong>τη στιγμή που αντιγράφεται η βάση δεδομένων</strong>. Αν γίνει
                ενώ εργάζονται χρήστες, όσα πρωτόκολλα και συνημμένα καταχωριστούν ή αλλάξουν μετά από εκείνη τη στιγμή δεν
                περιλαμβάνονται (θα είναι στο επόμενο αντίγραφο). Για ένα αντίγραφο από το οποίο σκοπεύετε να κάνετε επαναφορά
                (π.χ. πριν από μια ενημέρωση), προτιμήστε ώρα που δεν εργάζεται κανείς.
            </x-notice>
        </div>
        <div class="col d-flex">
            <x-notice type="warning" id="full-env" class="flex-fill">
                <strong class="d-block">Χωρίς το αρχείο .env</strong>
                Το αρχείο .env δεν περιλαμβάνεται στα αντίγραφα: έχει τους κωδικούς της βάσης δεδομένων και του e-mail και
                το κλειδί της εφαρμογής (APP_KEY), χωρίς το οποίο δεν λειτουργεί η σύνδεση με κωδικό από εφαρμογή κινητού μετά από
                επαναφορά σε νέο διακομιστή. Ζητήστε από τον υπεύθυνο του διακομιστή να κρατά ένα αντίγραφό του χωριστά, σε ασφαλές
                μέρος (<code>./ops.sh backup</code> το περιέχει).
            </x-notice>
        </div>
    </div>
    {{-- R6u: encryption, and the fingerprint of the key in .env (to compare with the one written down) --}}
    @if ($encryptOn)
        <x-notice :type="$keyNow ? 'info' : 'error'" id="full-encryption">
            <i class="bi bi-lock me-1" aria-hidden="true"></i>
            @if ($keyNow)
                Τα νέα πλήρη αντίγραφα <strong>κρυπτογραφούνται</strong>. Αποτύπωμα του κλειδιού:
                <code class="key-fingerprint">{{ \App\Services\Backups\BackupKey::display($keyNow->fingerprint) }}</code>
                (πρέπει να είναι ίδιο με αυτό που έχετε γράψει ή τυπώσει μαζί με το κλειδί). Χωρίς το κλειδί τα κρυπτογραφημένα
                αντίγραφα δεν διαβάζονται, ούτε για επαναφορά.
            @else
                Η κρυπτογράφηση είναι ενεργή, αλλά: {{ $keyProblem }} Τα πλήρη αντίγραφα αποτυγχάνουν μέχρι να διορθωθεί.
            @endif
        </x-notice>
    @endif
    {{-- R6r: the scheduled full backups, and the report of the tiers: a ✓ per period with a good backup --}}
    <x-notice :type="$scheduledOn ? 'info' : 'secondary'" id="full-schedule">
        @if ($scheduledOn)
            Προγραμματισμένο πλήρες αντίγραφο: κάθε μέρα στις <strong>{{ $scheduledTime }}</strong>. Κρατιούνται τα ημερήσια, εβδομαδιαία,
            μηνιαία και ετήσια που ορίζουν οι <a href="{{ url('/settings?section=backups') }}">Ρυθμίσεις</a>· τα χειροκίνητα μένουν μέχρι να τα διαγράψετε.
        @else
            Το προγραμματισμένο πλήρες αντίγραφο είναι <strong>ανενεργό</strong>. Ενεργοποιείται στις
            <a href="{{ url('/settings?section=backups') }}">Ρυθμίσεις → Αντίγραφα ασφαλείας</a>.
        @endif
    </x-notice>
    @if ($report)
        <div class="card shadow-sm mb-3" id="tier-report">
            <div class="card-header small fw-semibold">Αναφορά: αντίγραφα που κρατιούνται, ανά διάστημα (νεότερο πρώτο)</div>
            <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 tier-report">
                <tbody>
                    @foreach ($report as $tier => $cells)
                        <tr data-tier="{{ $tier }}">
                            <th scope="row" class="text-nowrap small">{{ \App\Services\Backups\ScheduledFullBackups::LABELS[$tier] }}</th>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach ($cells as $c)
                                        <span class="tier-cell badge rounded-pill border text-nowrap fw-normal
                                            {{ ['ok' => 'text-bg-success', 'damaged' => 'text-bg-warning', 'missing' => 'text-bg-danger', 'pending' => 'text-bg-light', 'before' => 'text-bg-light text-body-tertiary'][$c['state']] }}"
                                              data-state="{{ $c['state'] }}" title="{{ $c['title'] }}">
                                            @if ($c['state'] === 'ok')<i class="bi bi-check-lg" aria-hidden="true"></i>
                                            @elseif ($c['state'] === 'damaged')<i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                                            @elseif ($c['state'] === 'missing')<i class="bi bi-x-lg" aria-hidden="true"></i>
                                            @elseif ($c['state'] === 'pending')<i class="bi bi-hourglass" aria-hidden="true"></i>
                                            @else<i class="bi bi-dash" aria-hidden="true"></i>@endif
                                            {{ $c['label'] }}
                                            <span class="visually-hidden">{{ $c['title'] }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    {{-- R6v: the monthly test restores --}}
                    @if ($testReport)
                        <tr data-tier="restore-test">
                            <th scope="row" class="text-nowrap small">Δοκιμαστική επαναφορά</th>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach ($testReport as $c)
                                        <span class="tier-cell badge rounded-pill border text-nowrap fw-normal
                                            {{ ['ok' => 'text-bg-success', 'failed' => 'text-bg-danger', 'missing' => 'text-bg-danger', 'pending' => 'text-bg-light', 'before' => 'text-bg-light text-body-tertiary'][$c['state']] }}"
                                              data-state="{{ $c['state'] }}" title="{{ $c['title'] }}">
                                            @if ($c['state'] === 'ok')<i class="bi bi-check-lg" aria-hidden="true"></i>
                                            @elseif ($c['state'] === 'failed' || $c['state'] === 'missing')<i class="bi bi-x-lg" aria-hidden="true"></i>
                                            @elseif ($c['state'] === 'pending')<i class="bi bi-hourglass" aria-hidden="true"></i>
                                            @else<i class="bi bi-dash" aria-hidden="true"></i>@endif
                                            {{ $c['label'] }}
                                            <span class="visually-hidden">{{ $c['title'] }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endif
                    @if ($yearsOn || $years->isNotEmpty())
                        <tr data-tier="year-archive">
                            <th scope="row" class="text-nowrap small">Αρχείο έτους</th>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    @forelse ($years->unique('year') as $y)
                                        <span class="tier-cell badge rounded-pill border fw-normal {{ $y->status === \App\Models\YearArchive::OK ? 'text-bg-success' : 'text-bg-danger' }}"
                                              data-state="{{ $y->status === \App\Models\YearArchive::OK ? 'ok' : 'missing' }}"
                                              title="{{ $y->status === \App\Models\YearArchive::OK ? 'Δημιουργήθηκε '.$y->created_at->format('d/m/Y H:i') : $y->error }}">
                                            <i class="bi {{ $y->status === \App\Models\YearArchive::OK ? 'bi-check-lg' : 'bi-x-lg' }}" aria-hidden="true"></i> {{ $y->year }}
                                        </span>
                                    @empty
                                        <span class="small text-body-secondary">κανένα ακόμη (γίνεται όταν κλείσει ένα έτος)</span>
                                    @endforelse
                                </div>
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
            </div>
            <div class="card-footer small text-body-secondary">
                <span class="badge text-bg-success"><i class="bi bi-check-lg"></i></span> κρατιέται αντίγραφο ·
                <span class="badge text-bg-danger"><i class="bi bi-x-lg"></i></span> δεν έγινε ·
                <span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle"></i></span> ο έλεγχος βρήκε προβλήματα ·
                <span class="badge text-bg-light border"><i class="bi bi-hourglass"></i></span> δεν ήρθε η ώρα του ·
                <span class="badge text-bg-light border"><i class="bi bi-dash"></i></span> πριν ενεργοποιηθεί
            </div>
        </div>
    @endif
    {{-- R6s: the restore being confirmed --}}
    @if ($restoring)
        <div class="card border-danger shadow-sm mb-3" id="restore-confirm">
            <div class="card-body">
                <h3 class="h6 text-danger"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Επαναφορά του αντιγράφου της
                    {{ ($restoring->finished_at ?? $restoring->requested_at)->format('d/m/Y H:i') }}</h3>
                <ul class="small mb-3">
                    <li>Η βάση δεδομένων και τα αρχεία γίνονται <strong>όπως ήταν τη στιγμή του αντιγράφου</strong>: ό,τι καταχωρίστηκε ή άλλαξε
                        μετά <strong>χάνεται από την εφαρμογή</strong> (κρατιέται σε ένα αντίγραφο «πριν από επαναφορά» που γίνεται πρώτα).</li>
                    <li>Η εφαρμογή <strong>κλείνει για όλους</strong> για λίγα λεπτά (ανάλογα με τα αρχεία) και όλοι συνδέονται ξανά μετά,
                        με τους χρήστες και τους κωδικούς της στιγμής του αντιγράφου.</li>
                    <li>Τα αντίγραφα ασφαλείας και οι ρυθμίσεις τους μένουν όπως είναι τώρα. Αν κάτι αποτύχει, η εφαρμογή γυρίζει όπως ήταν.</li>
                    @if ($detached['removed'])
                        <li id="restore-detached">Τα αποσπασμένα έτη δεν επανέρχονται ({{ implode(', ', $detached['removed']) }}: στο αρχείο ΑΡΙΑΔΝΗ).</li>
                    @endif
                </ul>
                <div class="row g-2 align-items-start">
                    <div class="col-sm-5">
                        <label class="form-label small mb-1" for="restore-password">Ο κωδικός σας</label>
                        <input type="password" id="restore-password" class="form-control @error('restorePassword') is-invalid @enderror"
                               wire:model="restorePassword" autocomplete="current-password">
                        @error('restorePassword')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small mb-1" for="restore-date">Γράψτε την ημερομηνία του αντιγράφου: <strong>{{ \App\Services\Backups\FullRestores::dateOf($restoring) }}</strong></label>
                        <input type="text" id="restore-date" class="form-control @error('restoreDate') is-invalid @enderror"
                               wire:model="restoreDate" autocomplete="off" inputmode="numeric">
                        @error('restoreDate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-3 d-flex gap-2 align-items-end" style="padding-top: 1.6rem">
                        <button type="button" class="btn btn-danger rounded-pill" id="restore-go" wire:click="requestRestore">Επαναφορά</button>
                        <button type="button" class="btn btn-outline-secondary rounded-pill" wire:click="closeRestore">Άκυρο</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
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
                    {{-- Z57: not on the disk (deleted by hand) or on a disk that is not available: marked, no ✓ of a tier, only «Διαγραφή» --}}
                    @php $gone = $absent['full'][$b->id] ?? null; @endphp
                    <tr wire:key="f-{{ $b->id }}" @class(['full-row', 'is-absent' => $gone]) data-id="{{ $b->id }}" data-status="{{ $b->status }}" @if ($gone) data-absent="{{ $gone }}" @endif>
                        <td class="text-nowrap">
                            {{ ($b->finished_at ?? $b->requested_at)->format('d/m/Y H:i') }}
                            <div class="small text-body-secondary">
                                @if ($b->kind === 'manual') χειροκίνητο @elseif ($b->kind === 'scheduled') προγραμματισμένο @elseif ($b->kind === 'catch-up') καθυστερημένο @else πριν από επαναφορά @endif
                                @if ($b->app_commit) · έκδοση <span title="{{ $b->app_commit }}">{{ substr($b->app_commit, 0, 7) }}</span>@endif
                            </div>
                        </td>
                        <td>
                            @if ($b->status === \App\Models\FullBackup::OK)
                                <span class="badge text-bg-success">Ολοκληρώθηκε</span>
                                @if ($gone)
                                    <span class="badge text-bg-warning backup-absent"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ \App\Services\Backups\BackupPresence::LABELS[$gone] }}</span>
                                @endif
                                @foreach ($tiers[$b->id] ?? [] as $tier)
                                    <span class="badge text-bg-light border fw-normal full-tier">{{ mb_strtolower(\App\Services\Backups\ScheduledFullBackups::LABELS[$tier]) }}</span>
                                @endforeach
                                @foreach ($detached['removed_at'] as $year => $removedAt)
                                    {{-- AR01c: made before the year was removed: its files were let go of --}}
                                    @if (($b->finished_at ?? $b->requested_at)->lessThan($removedAt))
                                        <span class="badge text-bg-light border fw-normal full-without-year" title="Τα αρχεία του {{ $year }} είναι στο αρχείο ΑΡΙΑΔΝΗ">χωρίς {{ $year }}</span>
                                    @endif
                                @endforeach
                                @if ($b->key_fingerprint)
                                    {{-- R6u --}}
                                    <span class="badge text-bg-light border fw-normal full-encrypted" title="Κλειδί {{ \App\Services\Backups\BackupKey::display($b->key_fingerprint) }}"><i class="bi bi-lock" aria-hidden="true"></i> κρυπτογραφημένο</span>
                                    @unless ($keyKnown($b->key_fingerprint))<div class="small text-danger full-key-missing">λείπει το κλειδί {{ \App\Services\Backups\BackupKey::display($b->key_fingerprint) }} από το .env</div>@endunless
                                @endif
                                @if (! $gone && ! $b->databasePath())<div class="small text-danger">δεν βρίσκεται στον φάκελο</div>@endif
                            @elseif ($b->status === \App\Models\FullBackup::QUEUED)
                                <span class="badge text-bg-secondary">Σε αναμονή</span>
                                @if ($schedulerAlive && $schedulerPaused)
                                    <div class="small text-danger full-waiting">δεν ξεκινά ακόμη: εκκρεμεί η ενημέρωση της βάσης δεδομένων</div>
                                @elseif ($schedulerAlive)
                                    <div class="small text-body-secondary">ξεκινά μέσα σε ένα λεπτό</div>
                                @else
                                    <div class="small text-danger full-waiting">δεν ξεκινά: η υπηρεσία «scheduler» δεν λειτουργεί</div>
                                @endif
                            @elseif ($b->status === \App\Models\FullBackup::RUNNING)
                                <span class="badge text-bg-info"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Σε εξέλιξη</span>
                                @if ($b->progress)<div class="small text-body-secondary">{{ $b->progress }}</div>@endif
                            @elseif ($b->status === \App\Models\FullBackup::CANCELLED)
                                <span class="badge text-bg-light border">Ακυρώθηκε</span>
                                @if ($b->canceller)<div class="small text-body-secondary full-cancelled-by">από {{ $b->canceller->name }}</div>@endif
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
                            @if ($b->status === \App\Models\FullBackup::OK && ! $b->busy() && ! $gone)
                                @if ($b->databasePath() && $keyKnown($b->key_fingerprint))
                                    <a class="btn btn-sm btn-outline-primary rounded-pill" href="{{ url('/downloadFullBackup/'.$b->id) }}" title="Μόνο η βάση δεδομένων (database.sql.gz)">Λήψη βάσης</a>
                                @endif
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" wire:click="verifyFull({{ $b->id }})"
                                        title="Ξαναδιαβάζει κάθε αρχείο και το συγκρίνει με το αποτύπωμά του">Έλεγχος</button>
                                @if ($b->databasePath() && $keyKnown($b->key_fingerprint) && $b->verify_status !== \App\Models\FullBackup::FAILED && ! $restoreBusy)
                                    {{-- R6s --}}
                                    <button type="button" class="btn btn-sm btn-outline-warning rounded-pill full-restore" wire:click="askRestore({{ $b->id }})"
                                            title="Η εφαρμογή γίνεται όπως ήταν τη στιγμή αυτού του αντιγράφου">Επαναφορά</button>
                                @endif
                                @if (! $exportBusy && \App\Services\Backups\FullExports::unavailable($b) === null)
                                    {{-- P06: written out by the scheduler as ordinary folders (database.sql.gz, files/ under the real names) --}}
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill full-export" wire:click="requestExport({{ $b->id }})"
                                            title="Η βάση δεδομένων και τα αρχεία με τα πραγματικά τους ονόματα, σε κανονικούς φακέλους"
                                            data-confirm="Να γραφτεί το αντίγραφο της {{ ($b->finished_at ?? $b->requested_at)->format('d/m/Y') }} ως κανονικοί φάκελοι στο {{ \App\Services\Backups\FullExports::folderOf((string) $b->directory) }}/{{ $b->name }}; Θα χρειαστούν περίπου {{ $size((int) $b->database_bytes + (int) $b->files_bytes) }}.{{ $b->key_fingerprint ? ' Η εξαγωγή ΔΕΝ θα είναι κρυπτογραφημένη: όποιος έχει τον φάκελο διαβάζει τα αρχεία.' : '' }}">Εξαγωγή σε φακέλους</button>
                                @endif
                            @endif
                            @if ($b->busy())
                                {{-- R6t: a backup or a check waiting or running --}}
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill full-cancel" wire:click="cancelFull({{ $b->id }})"
                                        @disabled($b->cancel_requested_at !== null)
                                        data-confirm="{{ in_array($b->status, [\App\Models\FullBackup::QUEUED, \App\Models\FullBackup::RUNNING], true) ? 'Να ακυρωθεί το πλήρες αντίγραφο; Ό,τι έχει γραφτεί ως τώρα διαγράφεται.' : 'Να ακυρωθεί ο έλεγχος;' }}">Ακύρωση</button>
                            @elseif ($gone !== \App\Services\Backups\BackupPresence::UNREACHABLE)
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
    </div>

    {{-- P06: the full backups written out as ordinary folders («Εξαγωγή σε φακέλους») --}}
    @if ($exports->isNotEmpty())
        <h3 class="h6 mt-3"><i class="bi bi-folder2-open me-1" aria-hidden="true"></i>Εξαγωγές σε φακέλους</h3>
        {{-- P06 review: into <the backup's own folder>/exports (FullExports::request), which is not the folder chosen now
             when the backups folder was changed since: the row's own folder is the exact one --}}
        <p class="small text-body-secondary mb-2" id="exports-note">Οι φάκελοι γράφονται στον φάκελο <code>exports</code> δίπλα στο αντίγραφο
            (για τα αντίγραφα του τωρινού φακέλου: <code>{{ \App\Services\Backups\FullExports::folderOf($fullRoot) }}</code>· ο ακριβής
            φάκελος φαίνεται σε κάθε γραμμή) και μπορούν να αντιγραφούν οπουδήποτε (π.χ. σε δίσκο USB). Το ίδιο γίνεται και χωρίς την εφαρμογή: δείτε το README.txt
            μέσα σε κάθε αντίγραφο και το convert-to-folders στον φάκελο <code>{{ $fullRoot }}</code>.</p>
        <div class="card shadow-sm mb-4">
            <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="exports-table">
                <thead class="table-light">
                    <tr><th scope="col">Ζητήθηκε</th><th scope="col">Αντίγραφο</th><th scope="col">Αποτέλεσμα</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($exports as $e)
                        <tr wire:key="e-{{ $e->id }}" class="export-row" data-id="{{ $e->id }}" data-status="{{ $e->status }}">
                            <td class="small text-nowrap">{{ $e->requested_at->format('d/m/Y H:i') }}
                                @if ($e->requester)<div class="text-body-secondary">{{ $e->requester->name }}</div>@endif</td>
                            <td class="small text-break">{{ $e->backup_name }}</td>
                            <td class="small">
                                @switch ($e->status)
                                    @case (\App\Models\FullExport::QUEUED)
                                        <span class="badge text-bg-secondary">Σε αναμονή</span>
                                        @if ($schedulerAlive)
                                            <span class="text-body-secondary">ξεκινά μέσα σε ένα λεπτό</span>
                                        @else
                                            <span class="text-danger export-waiting">δεν ξεκινά: η υπηρεσία «scheduler» δεν λειτουργεί</span>
                                        @endif
                                        @break
                                    @case (\App\Models\FullExport::RUNNING)
                                        <span class="badge text-bg-info"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Σε εξέλιξη</span>
                                        {{ $e->progress }}
                                        @break
                                    @case (\App\Models\FullExport::OK)
                                        <span class="badge text-bg-success">Ολοκληρώθηκε</span>
                                        <span class="text-body-secondary">{{ $e->files }} αρχεία ({{ $size($e->bytes) }})</span>
                                        <div class="text-break export-folder"><code>{{ $e->folder }}</code></div>
                                        @if ($e->renamed > 0)
                                            <div class="text-body-secondary export-renamed">{{ $e->renamed }} {{ $e->renamed === 1 ? 'αρχείο γράφτηκε' : 'αρχεία γράφτηκαν' }} με άλλο όνομα (το ίδιο όνομα με άλλα κεφαλαία· δείτε το README.txt)</div>
                                        @endif
                                        @break
                                    @case (\App\Models\FullExport::CANCELLED)
                                        <span class="badge text-bg-light border">Ακυρώθηκε</span>
                                        @if ($e->error)<div class="text-body-secondary text-break export-cancelled">{{ $e->error }}</div>@endif
                                        @break
                                    @default
                                        <span class="badge text-bg-danger">Σφάλμα</span>
                                        <div class="text-danger text-break export-error">{{ $e->error }}</div>
                                @endswitch
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($e->busy())
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill export-cancel" wire:click="cancelExport({{ $e->id }})"
                                            @disabled($e->cancel_requested_at !== null)
                                            data-confirm="Να ακυρωθεί η εξαγωγή; Ό,τι έχει γραφτεί ως τώρα διαγράφεται.">Ακύρωση</button>
                                @else
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill export-delete" wire:click="deleteExport({{ $e->id }})"
                                            data-confirm="Να διαγραφεί ο φάκελος της εξαγωγής; Το πλήρες αντίγραφο μένει.">Διαγραφή</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>
    @endif

    {{-- R6s: the restores --}}
    @if ($restores->isNotEmpty())
        <h3 class="h6 mt-3"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Επαναφορές</h3>
        <div class="card shadow-sm mb-4">
            <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="restores-table">
                <thead class="table-light">
                    <tr><th scope="col">Ζητήθηκε</th><th scope="col">Αντίγραφο</th><th scope="col">Αποτέλεσμα</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($restores as $r)
                        <tr wire:key="r-{{ $r->id }}" class="restore-row" data-status="{{ $r->status }}">
                            <td class="small text-nowrap">{{ $r->requested_at->format('d/m/Y H:i') }}
                                @if ($r->requester)<div class="text-body-secondary">{{ $r->requester->name }}</div>@endif</td>
                            <td class="small text-break">{{ $r->backup_name }}</td>
                            <td class="small">
                                @switch ($r->status)
                                    @case (\App\Models\FullRestore::QUEUED)<span class="badge text-bg-secondary">Σε αναμονή</span> <span class="text-body-secondary">ξεκινά μέσα σε ένα λεπτό</span>@break
                                    @case (\App\Models\FullRestore::RUNNING)<span class="badge text-bg-info">Σε εξέλιξη</span> {{ $r->progress }}@break
                                    @case (\App\Models\FullRestore::OK)<span class="badge text-bg-success">Ολοκληρώθηκε</span>@break
                                    @case (\App\Models\FullRestore::ROLLED_BACK)<span class="badge text-bg-warning">Επέστρεψε όπως ήταν</span><div class="text-danger text-break">{{ $r->error }}</div>@break
                                    @case (\App\Models\FullRestore::CANCELLED)<span class="badge text-bg-light border">Ακυρώθηκε</span>@break
                                    @default<span class="badge text-bg-danger">Σφάλμα</span><div class="text-danger text-break">{{ $r->error }}</div>
                                @endswitch
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($r->status === \App\Models\FullRestore::QUEUED)
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill restore-cancel" wire:click="cancelRestore({{ $r->id }})"
                                            data-confirm="Να ακυρωθεί η επαναφορά;">Ακύρωση</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>
    @endif

    {{-- R6v: the test restores --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mt-3 mb-2">
        <h3 class="h6 mb-0 me-auto"><i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>Δοκιμαστικές επαναφορές</h3>
        <x-pill-actions class="flex-grow-0">
            <x-pill variant="secondary" wire:click="requestTest" wire:loading.attr="disabled" wire:target="requestTest" id="test-run" :disabled="$testBlocked || ! $testable">
                <i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>Δοκιμαστική επαναφορά τώρα
            </x-pill>
        </x-pill-actions>
    </div>
    <x-notice :type="$testOn ? 'info' : 'secondary'" id="test-schedule">
        Η δοκιμή φορτώνει το νεότερο πλήρες αντίγραφο σε μια <strong>χωριστή βάση δοκιμής</strong> και το ελέγχει (κάθε αρχείο,
        η ενημέρωση στην τρέχουσα έκδοση, πρωτόκολλα, συνημμένα, χρήστες)· η εφαρμογή <strong>δεν αλλάζει</strong> και οι χρήστες
        δεν επηρεάζονται.
        @unless ($testable)
            <strong id="test-none">{{ \App\Livewire\BackupPage::NOTHING_TO_TEST }}</strong>
        @endunless
        @if ($testOn)
            Γίνεται την <strong>πρώτη Κυριακή κάθε μήνα στις {{ $testTime }}</strong>, με e-mail στους Διαχειριστές
            {{ \App\Services\Backups\RestoreTests::NOTICE_DAYS }} μέρες πριν: ο διακομιστής πρέπει να είναι ανοιχτός (αν δεν είναι, γίνεται
            την ίδια ώρα την επόμενη μέρα που θα είναι). <span id="test-next">{{ $testNext }}</span>
        @else
            Η μηνιαία δοκιμή είναι <strong>ανενεργή</strong>· ενεργοποιείται στις
            <a href="{{ url('/settings?section=backups') }}">Ρυθμίσεις → Αντίγραφα ασφαλείας</a>.
        @endif
    </x-notice>
    @if ($tests->isNotEmpty())
        <div class="card shadow-sm mb-4">
            <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="tests-table">
                <thead class="table-light">
                    <tr><th scope="col">Ζητήθηκε</th><th scope="col">Αντίγραφο</th><th scope="col">Αποτέλεσμα</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($tests as $t)
                        @php $res = $t->results ?? []; @endphp
                        <tr wire:key="t-{{ $t->id }}" class="test-row" data-status="{{ $t->status }}">
                            <td class="small text-nowrap">{{ $t->requested_at->format('d/m/Y H:i') }}
                                <div class="text-body-secondary">{{ $t->requester?->name ?? ($t->kind === 'catch-up' ? 'μηνιαία (αναπλήρωση)' : 'μηνιαία') }}</div></td>
                            <td class="small text-break">{{ $t->backup_name }}</td>
                            <td class="small">
                                @switch ($t->status)
                                    @case (\App\Models\RestoreTest::QUEUED)<span class="badge text-bg-secondary">Σε αναμονή</span> <span class="text-body-secondary">ξεκινά μέσα σε ένα λεπτό</span>@break
                                    @case (\App\Models\RestoreTest::RUNNING)<span class="badge text-bg-info">Σε εξέλιξη</span> {{ $t->progress }}@break
                                    @case (\App\Models\RestoreTest::OK)<span class="badge text-bg-success"><i class="bi bi-check-lg" aria-hidden="true"></i> Εντάξει</span>
                                        <span class="text-body-secondary test-figures">{{ $res['counts']['protocols'] ?? 0 }} πρωτόκολλα · {{ $res['counts']['attachments'] ?? 0 }} συνημμένα ·
                                            {{ $res['counts']['users'] ?? 0 }} χρήστες · {{ $res['files'] ?? 0 }} αρχεία · {{ gmdate($t->seconds() >= 3600 ? 'G:i:s' : 'i:s', (int) $t->seconds()) }}</span>@break
                                    @case (\App\Models\RestoreTest::CANCELLED)<span class="badge text-bg-light border">Ακυρώθηκε</span>@break
                                    @default<span class="badge text-bg-danger">Απέτυχε</span><div class="text-danger text-break test-error" style="white-space: pre-line">{{ $t->error }}</div>
                                @endswitch
                                @if ($t->status === \App\Models\RestoreTest::OK && ($res['counts_compared'] ?? true) === false)
                                    <div class="text-body-secondary test-not-compared">Οι αριθμοί δεν συγκρίθηκαν με του αντιγράφου: άλλαζαν όσο
                                        γινόταν (εργάζονταν χρήστες). Τα αρχεία και η βάση ελέγχθηκαν κανονικά.</div>
                                @endif
                                @if (isset($res['purge_check']))
                                    {{-- AR01c --}}
                                    <div class="test-detached">Του αποσπασμένου έτους (στην ΑΡΙΑΔΝΗ): {{ $res['detached_attachments'] ?? 0 }} συνημμένα, {{ $res['released_files'] ?? 0 }} αρχεία εκτός αντιγράφων·
                                        αφαίρεση στη βάση δοκιμής {{ $res['purge_check'] === 'ok' ? '✓' : '✗' }}</div>
                                @endif
                                @if (($res['attachments_without_file'] ?? 0) > 0)
                                    <div class="text-warning-emphasis">{{ $res['attachments_without_file'] }} συνημμένα χωρίς αρχείο ήδη στην εφαρμογή τη στιγμή του αντιγράφου</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($t->busy() && ! $t->cancel_requested_at)
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill test-cancel" wire:click="cancelTest({{ $t->id }})"
                                            data-confirm="Να ακυρωθεί η δοκιμαστική επαναφορά;">Ακύρωση</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </div>
    @endif

    {{-- R6r: the year archives --}}
    @if ($yearsOn || $years->isNotEmpty())
        <h3 class="h6 mt-3"><i class="bi bi-archive me-1" aria-hidden="true"></i>Αρχεία ετών</h3>
        <div class="card shadow-sm mb-4">
            <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="years-table">
                <thead class="table-light">
                    <tr><th scope="col">Έτος</th><th scope="col">Δημιουργήθηκε</th><th scope="col" class="text-end">Πρωτόκολλα</th>
                        <th scope="col" class="text-end">Αρχεία</th><th scope="col" class="text-end">Μέγεθος</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th></tr>
                </thead>
                <tbody>
                    @forelse ($years as $y)
                        @php $gone = $absent['years'][$y->id] ?? null; @endphp
                        <tr wire:key="y-{{ $y->id }}" @class(['year-row', 'is-absent' => $gone]) data-year="{{ $y->year }}" data-status="{{ $y->status }}" @if ($gone) data-absent="{{ $gone }}" @endif>
                            <td class="fw-semibold">{{ $y->year }}
                                @if ($y->key_fingerprint)<i class="bi bi-lock ms-1 year-encrypted" title="Κρυπτογραφημένο· κλειδί {{ \App\Services\Backups\BackupKey::display($y->key_fingerprint) }}" aria-label="κρυπτογραφημένο"></i>@endif
                            </td>
                            <td class="small text-nowrap">
                                {{ $y->created_at->format('d/m/Y H:i') }}
                                @if ($y->status !== \App\Models\YearArchive::OK)
                                    <span class="badge text-bg-danger">Σφάλμα</span><div class="text-danger text-break">{{ $y->error }}</div>
                                @elseif (! $y->file)<div class="text-body-secondary">το αρχείο διαγράφηκε</div>
                                @elseif ($gone)<div><span class="badge text-bg-warning backup-absent"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ \App\Services\Backups\BackupPresence::LABELS[$gone] }}</span></div>@endif
                            </td>
                            <td class="text-end">{{ $y->protocols }}</td>
                            <td class="text-end">{{ $y->files }}</td>
                            <td class="text-end small text-nowrap">{{ $y->size ? $size($y->size) : '' }}</td>
                            <td class="text-end text-nowrap">
                                @if ($y->file && ! $gone)
                                    @if ($keyKnown($y->key_fingerprint))
                                        <a class="btn btn-sm btn-outline-primary rounded-pill" href="{{ url('/downloadYearArchive/'.$y->id) }}">Λήψη</a>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" wire:click="deleteYear({{ $y->id }})"
                                            data-confirm="Να διαγραφεί το αρχείο του έτους {{ $y->year }}; Δεν θα δημιουργηθεί ξανά· κρατήστε πρώτα ένα αντίγραφό του αλλού.">Διαγραφή</button>
                                @elseif ($gone === \App\Services\Backups\BackupPresence::MISSING)
                                    {{-- Z57: already gone from the disk: «Διαγραφή» only forgets its file (the year is not made again) --}}
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" wire:click="deleteYear({{ $y->id }})"
                                            data-confirm="Το αρχείο του έτους {{ $y->year }} δεν βρέθηκε στον δίσκο. Να διαγραφεί και από τη λίστα; Δεν θα δημιουργηθεί ξανά.">Διαγραφή</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-body-secondary py-3">Δεν υπάρχει αρχείο έτους ακόμη: γίνεται όταν κλείσει ένα έτος πρωτοκόλλου.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>
    @endif

    {{-- R6r: how much the backups take; P21 (owner, 2026-12-16, revising 2026-12-04): and the drives' free space, measured
         on the server by ./ops.sh disk-report (App\Services\Disks\HostDisks), with the forecast always worded as an estimate --}}
    <div class="card shadow-sm mb-4" id="backup-space">
        <div class="card-body py-2 small">
            <strong>Χώρος των αντιγράφων:</strong>
            πλήρη {{ $size($space['full']) }} · αρχεία ετών {{ $size($space['years']) }} · ημερήσια {{ $size($space['daily']) }} ·
            <strong>σύνολο {{ $size($space['total']) }}</strong>.
        </div>
        <div class="card-body border-top py-2 small" id="disk-space">
            <div class="d-flex flex-wrap align-items-baseline gap-2 mb-1">
                <strong><i class="bi bi-device-hdd me-1" aria-hidden="true"></i>Ελεύθερος χώρος των δίσκων</strong>
                @if ($disks['state'] === 'ok')
                    <span class="text-body-secondary" id="disk-measured">μέτρηση {{ $disks['measured_at']->format('d/m/Y H:i') }}
                        @if ($disks['stale']) <span class="badge text-bg-warning">παλιά: η μέτρηση του διακομιστή δεν τρέχει</span> @endif</span>
                @endif
                <a href="{{ url('/settings?section=backups') }}" class="ms-auto">Όρια</a>
            </div>
            @if ($disks['state'] === 'missing')
                <p class="mb-0 text-body-secondary" id="disk-missing">Δεν υπάρχει ακόμη μέτρηση. Ο υπεύθυνος του διακομιστή την ενεργοποιεί μία φορά
                    με την εντολή <code>./ops.sh disk-report --install</code>· ως τότε, ο ελεύθερος χώρος ελέγχεται από εκείνον.</p>
            @elseif ($disks['state'] === 'broken')
                <p class="mb-0 text-danger" id="disk-broken">Η μέτρηση του διακομιστή δεν διαβάζεται. Ο υπεύθυνος του διακομιστή την ξαναγράφει
                    με την εντολή <code>./ops.sh disk-report</code>.</p>
            @else
                <div class="table-responsive">
                <table class="table table-sm align-middle mb-1" id="disk-table">
                    <thead><tr>
                        <th scope="col">Δίσκος</th><th scope="col">Περιέχει</th>
                        <th scope="col" class="text-end">Ελεύθερα</th><th scope="col" style="min-width: 9rem">Χρήση</th>
                        <th scope="col">Εκτίμηση: γεμίζει σε</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($disks['drives'] as $d)
                        @php $bar = ['ok' => 'bg-success', 'warning' => 'bg-warning', 'danger' => 'bg-danger'][$d['level']]; @endphp
                        <tr data-drive="{{ $d['name'] }}" class="{{ $d['holds'] === [] ? 'text-body-secondary' : '' }}">
                            <td class="text-nowrap fw-semibold">{{ $d['name'] }}</td>
                            <td>{{ $d['labels'] !== '' ? $d['labels'] : '—' }}</td>
                            <td class="text-end text-nowrap">{{ $size($d['free']) }} από {{ $size($d['size']) }}
                                <span class="text-body-secondary">({{ \App\Services\Disks\HostDisks::percent($d['percent']) }})</span></td>
                            <td>
                                <div class="progress" role="progressbar" style="height: .6rem" aria-label="Χρήση του {{ $d['name'] }}"
                                     aria-valuenow="{{ (int) round(100 - $d['percent']) }}" aria-valuemin="0" aria-valuemax="100">
                                    <div class="progress-bar {{ $bar }}" style="width: {{ max(1, (int) round(100 - $d['percent'])) }}%"></div>
                                </div>
                                @if ($d['level'] !== 'ok')
                                    <div class="{{ $d['level'] === 'danger' ? 'text-danger' : 'text-warning-emphasis' }} disk-level">{{ \App\Services\Disks\HostDisks::levelMessage($d) }}</div>
                                @endif
                            </td>
                            <td class="disk-forecast">{{ $d['holds'] === [] ? '—' : $d['forecast'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
                <p class="mb-0 text-body-secondary" id="disk-estimate-note"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Η εκτίμηση βγαίνει από
                    τον ρυθμό των τελευταίων εβδομάδων (του δίσκου και της βάσης, των συνημμένων και των αντιγράφων): μην βασίζεστε μόνο σε αυτήν.
                    Ένα έτος που εισάγεται ή μια μεγάλη διαγραφή την αλλάζουν απότομα.</p>
            @endif
        </div>
    </div>

    {{-- R6p: the daily backups --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mt-3 mb-2">
        <h2 class="h5 mb-0 me-auto"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Έντυπα ημερήσια αντίγραφα</h2>
        <x-pill-actions class="flex-grow-0">
            <x-pill variant="primary" wire:click="runDaily" wire:loading.attr="disabled" wire:target="runDaily" id="daily-run">
                <span wire:loading.remove wire:target="runDaily"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>Αντίγραφο τώρα</span>
                <span wire:loading wire:target="runDaily">Δημιουργία…</span>
            </x-pill>
        </x-pill-actions>
    </div>
    @include('partials.daily-backup-reference-only')   {{-- R6w; R7d: also in the settings --}}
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
                    {{-- owner, 2026-12-04: «3 / 1 / 0» needs explaining: a tooltip on the heading and on each row's numbers --}}
                    <th scope="col" class="text-end">
                        <span tabindex="0" role="button" class="daily-protocols-help" x-data
                              x-init="bootstrap.Tooltip.getOrCreateInstance($el, { placement: 'top' })"
                              data-bs-title="Πρωτόκολλα στο αντίγραφο: νέα / με αλλαγές / διαγραμμένα, από το προηγούμενο αντίγραφο"
                              aria-label="Πρωτόκολλα: νέα / με αλλαγές / διαγραμμένα">Πρωτόκολλα <i class="bi bi-info-circle small" aria-hidden="true"></i></span>
                    </th>
                    <th scope="col" class="text-end">Συνημμένα</th>
                    <th scope="col">Αρχείο</th>
                    <th scope="col" class="text-end">Μέγεθος</th>
                    <th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daily as $r)
                    @php $gone = $absent['daily'][$r->id] ?? null; $path = $r->archive && $r->directory && ! $gone; @endphp
                    <tr wire:key="d-{{ $r->id }}" @class(['daily-row', 'is-absent' => $gone]) data-id="{{ $r->id }}" data-status="{{ $r->status }}" @if ($gone) data-absent="{{ $gone }}" @endif>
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
                            @php $counts = $r->protocols_new.' νέα, '.$r->protocols_changed.' με αλλαγές, '.$r->protocols_deleted.' διαγραμμένα'; @endphp
                            <span tabindex="0" class="daily-protocols" x-data x-init="bootstrap.Tooltip.getOrCreateInstance($el, { placement: 'top' })"
                                  data-bs-title="{{ $counts }}" aria-label="{{ $counts }}">{{ $r->protocols_new }} / {{ $r->protocols_changed }} / {{ $r->protocols_deleted }}</span>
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
                                @if ($gone)<div><span class="badge text-bg-warning backup-absent"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ \App\Services\Backups\BackupPresence::LABELS[$gone] }}</span></div>
                                @elseif (! $path)<div class="text-danger">δεν βρίσκεται στον φάκελο</div>@endif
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
                            @elseif ($gone === \App\Services\Backups\BackupPresence::MISSING)
                                {{-- Z57: already gone from the disk: «Διαγραφή» only forgets it (the row stays, as the day's record) --}}
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" wire:click="deleteDaily({{ $r->id }})"
                                        data-confirm="Το {{ $r->archive }} δεν βρέθηκε στον δίσκο. Να διαγραφεί και από τη λίστα;">Διαγραφή</button>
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
