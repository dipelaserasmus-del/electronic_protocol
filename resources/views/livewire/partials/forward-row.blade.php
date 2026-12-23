{{-- FR04: one forward of «Προωθήσεις»: $f, $c (recipients by status), $open, $people --}}
@php
    $w = $c['waiting'] ?? 0;
    $sent = $c['sent'] ?? 0;
    $not = ($c['refused'] ?? 0) + ($c['failed'] ?? 0);
    $check = $c['check'] ?? 0;
    $cancelled = $c['cancelled'] ?? 0;
    $look = $not + $check > 0 && $f->seen_at === null;
    $undo = $w > 0 && $sent === 0 && $f->send_after?->isFuture();
@endphp
<li class="list-group-item @if ($look) list-group-item-warning @endif" wire:key="forward-{{ $f->id }}" data-forward="{{ $f->id }}">
    <div class="d-flex flex-wrap align-items-start gap-2">
        <div class="flex-grow-1" style="min-width: 16rem">
            <strong>{{ $f->subject !== '' ? $f->subject : '(χωρίς θέμα)' }}</strong>
            @if ($f->protocol_id)<a href="{{ url('/home/'.$f->protocol_id) }}" class="ms-1 small">Πρωτ. {{ $f->label }}</a>@endif
            <div class="small text-body-secondary">{{ $f->created_at->format('d/m/Y H:i') }} · {{ $f->user_name }}@if ($f->original_from) · από {{ $f->original_from }}@endif</div>
            <div class="small">
                @if ($f->groups){{ implode(', ', $f->groups) }} · @endif{{ $f->total }} {{ $f->total === 1 ? 'παραλήπτης' : 'παραλήπτες' }}:
                @if ($sent)<span class="text-success-emphasis">στάλθηκε σε {{ $sent }}</span>@endif
                @if ($w)<span>{{ $sent ? ' · ' : '' }}{{ $undo ? 'θα σταλεί σε λίγο' : 'περιμένουν' }} ({{ $w }})</span>@endif
                @if ($not)<strong class="text-danger-emphasis">{{ $sent || $w ? ' · ' : '' }}δεν στάλθηκε σε {{ $not }}</strong>@endif
                @if ($check)<strong class="text-danger-emphasis">{{ $sent || $w || $not ? ' · ' : '' }}δεν είναι βέβαιο αν στάλθηκε σε {{ $check }}</strong>@endif
                @if ($cancelled)<span class="text-body-secondary">{{ $sent || $w || $not || $check ? ' · ' : '' }}ακυρώθηκε για {{ $cancelled }}</span>@endif
            </div>
            @if ($f->copy === \App\Models\Forward::COPY_FAILED)
                <div class="small text-warning-emphasis">Στάλθηκε, αλλά δεν μπήκε αντίγραφο στα απεσταλμένα: {{ $f->copy_error }}</div>
            @endif
        </div>
        <div class="d-flex flex-wrap gap-1">
            <button type="button" class="btn btn-sm btn-outline-secondary forward-people" wire:click="toggle({{ $f->id }})" aria-expanded="{{ $open === $f->id ? 'true' : 'false' }}">Παραλήπτες</button>
            @if ($w)
                <button type="button" class="btn btn-sm btn-outline-danger forward-cancel" wire:click="cancel({{ $f->id }})" wire:loading.attr="disabled">{{ $undo ? 'Αναίρεση' : ($sent ? 'Ακύρωση των υπόλοιπων' : 'Ακύρωση') }}</button>
            @elseif ($look)
                <button type="button" class="btn btn-sm btn-outline-primary forward-retry" wire:click="retry({{ $f->id }})" wire:loading.attr="disabled"
                        wire:confirm="Να σταλεί ξανά σε {{ $not + $check }} {{ $not + $check === 1 ? 'παραλήπτη' : 'παραλήπτες' }};{{ $check ? ' Για '.$check.' δεν είναι βέβαιο αν το πήραν ήδη: μπορεί να το πάρουν δεύτερη φορά.' : '' }}">Αποστολή ξανά</button>
                <button type="button" class="btn btn-sm btn-outline-secondary forward-seen" wire:click="seen({{ $f->id }})" wire:loading.attr="disabled" title="Να μείνει έτσι">Εντάξει</button>
            @endif
        </div>
    </div>
    @if ($open === $f->id)
        <ul class="list-unstyled small border-top mt-2 pt-2 mb-0 forward-recipients" style="max-height: 20rem; overflow: auto">
            @foreach ($people as $p)
                <li class="mb-1" data-status="{{ $p->status }}">{{ $p->name }} <span class="text-body-secondary">{{ $p->address }}</span> —
                    <span class="{{ in_array($p->status, \App\Models\ForwardRecipient::ATTENTION, true) ? 'text-danger-emphasis fw-semibold' : 'text-body-secondary' }}">{{ \App\Models\ForwardRecipient::LABELS[$p->status] ?? $p->status }}</span>@if ($p->error && $p->status !== 'sent') <span class="text-body-secondary">({{ $p->error }})</span>@endif</li>
            @endforeach
        </ul>
    @endif
</li>
