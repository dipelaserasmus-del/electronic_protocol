{{-- R5zj: how the background download of the inbox is doing (Ρυθμίσεις → Εισερχόμενα) --}}
<div id="inbox-sync-status" wire:poll.30s>
    <h3 class="h5 mb-2"><i class="bi bi-cloud-arrow-down me-1" aria-hidden="true"></i>Κατάσταση λήψης στο παρασκήνιο</h3>
    @if (! $on)
        <p class="small text-body-secondary mb-0" id="inbox-sync-off">Κλειστή: τα Εισερχόμενα ζητούν κάθε σελίδα από τον διακομιστή email.</p>
    @else
        @if (! $scheduler)
            <x-notice type="warning" id="inbox-sync-scheduler">Η υπηρεσία προγραμματισμένων εργασιών (scheduler) δεν λειτουργεί: δεν γίνεται λήψη.
                Ενημερώστε τον υπεύθυνο του διακομιστή.</x-notice>
        @endif
        @if ($state['kind'] === 'folder')
            <x-notice type="warning" id="inbox-sync-failing">Ο φάκελος «{{ $folder }}» δεν βρέθηκε στον λογαριασμό email (από {{ $failingSince }}).</x-notice>
        @elseif ($state['kind'] === 'login')
            <x-notice type="warning" id="inbox-sync-failing">Ο διακομιστής email δεν δέχεται τη σύνδεση του λογαριασμού (από {{ $failingSince }}).</x-notice>
        @elseif ($failingSince)
            <x-notice type="warning" id="inbox-sync-failing">Ο διακομιστής email δεν απαντά από {{ $failingSince }}. Νέα προσπάθεια: {{ $nextAt ?? 'σε λίγο' }}.</x-notice>
        @endif
        @if ($state['full'])
            <x-notice type="warning" id="inbox-sync-full">Η λήψη σταμάτησε: ο δίσκος του διακομιστή δεν έχει αρκετό χώρο ή δεν δέχεται νέα αρχεία.</x-notice>
        @endif
        <ul class="small mb-2" id="inbox-sync-facts">
            <li>Τελευταία επιτυχημένη λήψη: {{ $okAt ?? 'καμία ακόμη' }}</li>
            @if ($snapshot)
                <li>Email στον φάκελο «{{ $folder }}»: {{ count($snapshot['all']) }}{{ $missing > 0 ? ' ('.$missing.' δεν έχουν κατέβει ακόμη)' : ', έχουν κατέβει όλα' }}</li>
            @endif
            @if ($skipped > 0)
                <li>Email που δεν μπόρεσαν να διαβαστούν και παραλείπονται για δύο ώρες: {{ $skipped }}</li>
            @endif
        </ul>
        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" id="inbox-sync-now" wire:click="checkNow" wire:loading.attr="disabled" wire:target="checkNow">
            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Έλεγχος τώρα
        </button>
    @endif
</div>
