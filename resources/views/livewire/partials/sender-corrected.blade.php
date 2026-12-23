{{--
    FR03, FR11 (owner, 2026-12-23): under Αρχή έκδοσης, when the e-mail's sender is on «Ονομασίες αποστολέων» under another name (or its e-mail
    has no name): it was corrected, and a click puts back what the e-mail had; then a click corrects it again. Nothing once the user writes something else.
    $sent: the sender as the e-mail has it; $now: the field's value; $field: its wire:model.
--}}
@php
    $names = app(\App\Services\Senders\SenderNames::class);
    $proper = $sent !== '' && $names->otherwise($sent) !== null ? $names->sender($sent) : null;
    $is = trim((string) $now);
    $other = match (true) { $proper === null => null, $is === $proper => $sent, $is === $sent => $proper, default => null };
@endphp
@if ($other !== null)
    <div class="form-text mt-0 text-break sender-corrected">{{ $other === $sent ? 'Αυτόματα διορθωμένο. Επαναφορά;' : 'Όπως ήρθε στο e-mail. Διόρθωση;' }}
        <button type="button" class="btn btn-link btn-sm p-0 align-baseline text-start text-break" wire:click="$set('{{ $field }}', @js($other))"
                title="{{ $other }}">{{ $names::nameOf($other) ?: $other }}</button></div>
@endif
