{{-- FR04 (owner, 2026-12-22): turned off while e-mails wait to be forwarded: the administrator decides (SettingsPage::turnForwardingOff) --}}
<x-notice type="warning" id="forwards-left">
    <strong>{{ $forwardsLeft['forwards'] === 1 ? 'Περιμένει να σταλεί μία προώθηση' : 'Περιμένουν να σταλούν '.$forwardsLeft['forwards'].' προωθήσεις' }}</strong>,
    σε {{ $forwardsLeft['recipients'] }} {{ $forwardsLeft['recipients'] === 1 ? 'παραλήπτη' : 'παραλήπτες' }}. Τι να γίνει;
    <div class="d-flex flex-wrap gap-2 mt-2">
        <button type="button" class="btn btn-sm btn-primary" id="forwards-left-send" wire:click="turnForwardingOff(false)" wire:loading.attr="disabled">Να σταλούν, και κλείσιμο</button>
        <button type="button" class="btn btn-sm btn-outline-danger" id="forwards-left-cancel" wire:click="turnForwardingOff(true)" wire:loading.attr="disabled">Να μη σταλούν, και κλείσιμο</button>
    </div>
</x-notice>
