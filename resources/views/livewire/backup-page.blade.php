{{-- R6c: copies of the database. Rules: App\Services\DatabaseBackup (B10).
     R6p: the daily backups above them (App\Services\Backups\DailyBackups), a row per run with its figures. --}}
@php $size = fn ($b) => \App\Support\FileBadge::size((int) $b); @endphp
<div class="backup-page">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Αντίγραφα ασφαλείας</h1>
        <x-page-preferences backups />   {{-- R3l: the page's own choices (⚙); R6p: the backup e-mails to me --}}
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
            με τα πρωτόκολλα της ημέρας σε αρχείο CSV και τα συνημμένα τους@if ($dailyDatabase), και ολόκληρη τη βάση δεδομένων@endif.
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

    {{-- R6c: the database copies --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h2 class="h5 mb-0 me-auto"><i class="bi bi-database me-1" aria-hidden="true"></i>Αντίγραφα της βάσης δεδομένων</h2>
        <x-pill-actions class="flex-grow-0">
            <x-pill variant="primary" wire:click="create" wire:loading.attr="disabled" wire:target="create" id="backup-create">
                <span wire:loading.remove wire:target="create"><i class="bi bi-database-down me-1" aria-hidden="true"></i>Νέο αντίγραφο</span>
                <span wire:loading wire:target="create">Δημιουργία…</span>
            </x-pill>
        </x-pill-actions>
    </div>
    <x-notice type="info">
        Το αντίγραφο περιέχει τη <strong>βάση δεδομένων</strong> (πρωτόκολλα, χρήστες, ρυθμίσεις), όχι τα συνημμένα αρχεία.
        Φυλάσσεται στον διακομιστή (<code class="text-break">{{ $dir }}</code>): κατεβάστε το και κρατήστε το και σε άλλο μέσο.
    </x-notice>
    <div class="card shadow-sm">
        <table class="table table-sm align-middle mb-0" id="backups-table">
            <thead class="table-light">
                <tr><th scope="col">Αρχείο</th><th scope="col">Δημιουργήθηκε</th><th scope="col" class="text-end">Μέγεθος</th><th scope="col" class="text-end"><span class="visually-hidden">Ενέργειες</span></th></tr>
            </thead>
            <tbody>
                @forelse ($files as $f)
                    <tr wire:key="b-{{ $f['name'] }}" class="backup-row" data-name="{{ $f['name'] }}">
                        <td class="text-break"><a href="{{ url('/downloadBackup/'.$f['name']) }}">{{ $f['name'] }}</a></td>
                        <td class="small text-nowrap">{{ \Carbon\Carbon::createFromTimestamp($f['time'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                        <td class="small text-end text-nowrap">{{ $size($f['size']) }}</td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary rounded-pill" href="{{ url('/downloadBackup/'.$f['name']) }}">Λήψη</a>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" wire:click="delete('{{ $f['name'] }}')"
                                    data-confirm="Να διαγραφεί το {{ $f['name'] }};">Διαγραφή</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-body-secondary py-4">Δεν υπάρχει αντίγραφο ακόμη.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
