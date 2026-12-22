{{-- FR04: what waits to be forwarded (App\Services\Forwarding\Outbox) --}}
<div id="forwards-status" wire:poll.30s.visible>
    @if ($on || $left['forwards'] > 0)
        <p class="mb-2">Προωθήσεις που περιμένουν: <strong id="forwards-waiting">{{ $left['forwards'] }}</strong>@if ($left['forwards']), σε {{ $left['recipients'] }} {{ $left['recipients'] === 1 ? 'παραλήπτη' : 'παραλήπτες' }}@endif.
            @if ($on)<a href="{{ url('/forwards') }}">Όλες οι προωθήσεις</a>@endif</p>
        @if ($left['forwards'] > 0)
            <button type="button" class="btn btn-sm btn-outline-danger" id="forwards-cancel-all" wire:click="cancelAll" wire:confirm="Να μη σταλεί καμία από τις προωθήσεις που περιμένουν;">Ακύρωση όλων</button>
        @endif
    @endif
</div>
