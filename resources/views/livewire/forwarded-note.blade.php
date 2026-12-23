{{-- FR08: App\Livewire\ForwardedNote --}}
<div class="forwarded-note small" @if ($waits) wire:poll.10s.visible @endif>
    @foreach ($forwards as $f)
        @php $c = $counts[$f->id] ?? []; $not = ($c['refused'] ?? 0) + ($c['failed'] ?? 0) + ($c['check'] ?? 0); $w = $c['waiting'] ?? 0; $sent = $c['sent'] ?? 0; @endphp
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1" wire:key="fn-{{ $f->id }}" data-forward="{{ $f->id }}">
            <span><i class="bi bi-forward-fill me-1" aria-hidden="true"></i>{{ $w && ! $sent ? 'Προωθείται' : 'Προωθήθηκε' }}
                <strong>σε {{ $f->total }} {{ $f->total === 1 ? 'παραλήπτη' : 'παραλήπτες' }}{{ $f->groups ? ' · '.implode(', ', $f->groups) : '' }}</strong>,
                {{ $f->created_at->format('d/m/Y H:i') }}, {{ $f->user_name }}:
                @if ($w){{ $sent ? "στάλθηκε σε $sent, περιμένουν $w" : 'θα σταλεί σε λίγο' }}@elseif ($sent)στάλθηκε{{ $not || isset($c['cancelled']) ? " σε $sent" : '' }}@endif
                @if ($not)<strong class="text-danger-emphasis">{{ $w || $sent ? '· ' : '' }}δεν στάλθηκε ή δεν είναι βέβαιο σε {{ $not }}</strong>@endif</span>
            @if ($manages && $w)<button type="button" class="btn btn-sm btn-outline-danger py-0 forwarded-undo" wire:click="cancel({{ $f->id }})" wire:loading.attr="disabled">{{ $sent ? 'Ακύρωση των υπόλοιπων' : 'Αναίρεση' }}</button>@endif
            @if ($manages)<a href="{{ url('/forwards') }}?open={{ $f->id }}">Παραλήπτες</a>@endif
        </div>
    @endforeach
</div>
