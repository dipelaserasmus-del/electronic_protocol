{{-- X03: the protocol's history under «Τελευταία αλλαγή» (App\Http\Controllers\ProtocolHistoryController). X04 (owner,
     2026-12-11): a small light timeline, tooltip-like: a dot coloured by the action, one heading line, at most DETAIL lines
     of what changed (each cut with «…», whole in its title), the rest counted; the whole of it is on the «Ιστορικό» button --}}
@php
    use App\Services\Audit\AuditPresenter as P;
    $detail = 2;
@endphp
<div class="protocol-history-list">
    @forelse ($entries as $e)
        @php
            $lines = [];
            if ($e->entity_type !== 'protocol') {
                $lines[] = ['', P::subject($e), null];
            }
            foreach (P::changes($e, short: false) as [$label, $old, $new]) {   // review of X04: whole, for the title; CSS cuts the line
                $shown = in_array($e->action, ['deleted', 'purged', 'trashed'], true) ? $old : $new;
                $lines[] = [$label, $shown, in_array($e->action, ['updated', 'restored'], true) ? $old : null];
            }
            if (($notes = P::notes($e)) !== '') {
                $lines[] = ['', $notes, null];
            }
            $who = $e->user_id && isset($names[$e->user_id]) ? $names[$e->user_id] : ($e->username ?? 'αυτόματα');
        @endphp
        <div class="protocol-history-entry" data-history-entry data-action="{{ $e->action }}"
             style="--dot: var(--bs-{{ ['light' => 'secondary'][P::COLOURS[$e->action] ?? ''] ?? (P::COLOURS[$e->action] ?? 'secondary') }})">
            <div class="protocol-history-head" title="{{ $e->created_at->format('d/m/Y H:i') }} {{ P::action($e->action) }} · {{ $who }}">
                <b>{{ $e->created_at->format('d/m/Y H:i') }}</b> {{ P::action($e->action) }} · {{ $who }}</div>
            @foreach (array_slice($lines, 0, $detail) as [$label, $value, $old])
                <div class="protocol-history-line" title="{{ $label !== '' ? $label.': ' : '' }}{{ $old !== null ? $old.' → ' : '' }}{{ $value }}">
                    @if ($label !== '')<span class="protocol-history-label">{{ $label }}:</span>@endif
                    @if ($old !== null)<s>{{ $old }}</s> → @endif{{ $value }}</div>
            @endforeach
            @if (count($lines) > $detail)
                <div class="protocol-history-line">+ {{ count($lines) - $detail }} ακόμη</div>
            @endif
        </div>
    @empty
        <div class="protocol-history-line">Δεν υπάρχουν εγγραφές στο Ιστορικό ενεργειών για αυτό το πρωτόκολλο.</div>
    @endforelse
    @if ($more > 0)
        <div class="protocol-history-line protocol-history-more">… και {{ $more }} ακόμη {{ $more === 1 ? 'παλαιότερη' : 'παλαιότερες' }}.</div>
    @endif
</div>
