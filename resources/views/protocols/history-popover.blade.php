{{-- X03: the protocol's history in the popover under «Τελευταία αλλαγή» (App\Http\Controllers\ProtocolHistoryController) --}}
@php use App\Services\Audit\AuditPresenter as P; @endphp
<div class="protocol-history-list">
    @forelse ($entries as $e)
        <div class="protocol-history-entry" data-history-entry data-action="{{ $e->action }}">
            <div class="d-flex flex-wrap align-items-baseline gap-1">
                <span class="text-nowrap fw-semibold">{{ $e->created_at->format('d/m/Y H:i') }}</span>
                <span class="badge text-bg-{{ P::COLOURS[$e->action] ?? 'secondary' }}">{{ P::action($e->action) }}</span>
                <span class="text-body-secondary">{{ $e->user_id && isset($names[$e->user_id]) ? $names[$e->user_id] : ($e->username ?? 'αυτόματα') }}</span>
            </div>
            @if ($e->entity_type !== 'protocol')
                <div class="text-break">{{ P::subject($e) }}</div>
            @endif
            @foreach (P::changes($e) as [$label, $old, $new])
                <div class="text-break"><span class="fw-semibold">{{ $label }}:</span>
                    @if ($e->action === 'updated' || $e->action === 'restored')<span class="text-body-secondary text-decoration-line-through">{{ $old }}</span> → @endif
                    {{ $e->action === 'deleted' || $e->action === 'purged' || $e->action === 'trashed' ? $old : $new }}</div>
            @endforeach
            @if (($notes = P::notes($e)) !== '')<div class="text-body-secondary">{{ $notes }}</div>@endif
        </div>
    @empty
        <div class="text-body-secondary">Δεν υπάρχουν εγγραφές στο Ιστορικό ενεργειών για αυτό το πρωτόκολλο.</div>
    @endforelse
    @if ($more > 0)
        <div class="text-body-secondary mt-1">… και {{ $more }} ακόμη {{ $more === 1 ? 'παλαιότερη' : 'παλαιότερες' }}.</div>
    @endif
    @if ($fullHistory)
        <div class="mt-2"><a href="{{ $fullHistory }}" data-history-all>Όλο το ιστορικό</a></div>
    @endif
</div>
