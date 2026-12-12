{{-- R5zl: what waits and what needs a person (App\Services\Mail\ReceiptRetries) --}}
<div id="receipt-retries-status" wire:poll.30s.visible>
    @if ($on || $rows->isNotEmpty())
        <h3 class="h5 mb-2"><i class="bi bi-envelope-exclamation me-1" aria-hidden="true"></i>Αποδείξεις που δεν στάλθηκαν ακόμη ({{ $rows->count() }})</h3>
        @unless ($scheduler)
            <x-notice type="warning" id="receipt-retries-scheduler">Η υπηρεσία προγραμματισμένων εργασιών (scheduler) δεν λειτουργεί: οι αποδείξεις δεν στέλνονται. Ενημερώστε τον υπεύθυνο του διακομιστή.</x-notice>
        @endunless
        @if ($blocked)
            <x-notice type="warning" id="receipt-retries-blocked">Ο διακομιστής αλληλογραφίας αρνείται τα email της εφαρμογής (όριο αποστολών ή σύνδεση του λογαριασμού). Για να μη θεωρηθεί
                κατάχρηση, καμία απόδειξη δεν στέλνεται πριν από τις {{ $blocked }}. Ελέγξτε τον λογαριασμό.</x-notice>
        @elseif ($since)
            <x-notice type="info" id="receipt-retries-silent">Ο διακομιστής αλληλογραφίας δεν δέχεται email από {{ $since }}. Οι αποδείξεις θα σταλούν μόλις απαντήσει.</x-notice>
        @endif
        @if ($rows->isEmpty())
            <p class="small text-body-secondary mb-0">Καμία.</p>
        @else
            <ul class="list-group small" id="receipt-retries">
                @foreach ($rows as $r)
                    @php $look = in_array($r->status, \App\Models\ReceiptRetry::ATTENTION, true); @endphp
                    <li class="list-group-item d-flex flex-wrap align-items-center gap-2 @if ($look) list-group-item-warning @endif" wire:key="receipt-{{ $r->id }}" data-status="{{ $r->status }}">
                        <div class="flex-grow-1">
                            <a href="{{ url('/home/'.$r->protocol_id) }}" target="_blank">{{ $r->label }}</a> → {{ $r->to_address }}
                            <div class="text-body-secondary">{{ $r->user_name }}, {{ $r->created_at->format('d/m/Y H:i') }}@if ($look && $r->error) · <strong>{{ $r->error }}</strong>@endif</div>
                        </div>
                        @if ($look)
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" wire:click="retry({{ $r->id }})" wire:loading.attr="disabled">Αποστολή ξανά</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" wire:click="close({{ $r->id }})" wire:loading.attr="disabled" title="Να μη σταλεί και να φύγει από τη λίστα">Εντάξει</button>
                        @elseif ($r->status === 'pending')
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" wire:click="close({{ $r->id }})" wire:loading.attr="disabled">Να μη σταλεί</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
</div>
