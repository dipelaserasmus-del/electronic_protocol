{{-- S06: the 6-digit code after the password (TwoFactorGate sends here a user who owes it) --}}
@extends('layouts.modern')

@section('title', 'Έλεγχος δύο βημάτων')

@section('content')
    <x-auth-card title="Έλεγχος δύο βημάτων" id="two-factor-card">
        @if ($unreadable)
            <div class="alert alert-warning small" role="alert" id="two-factor-unreadable">Ο έλεγχος δύο βημάτων του λογαριασμού σας πρέπει να ρυθμιστεί ξανά
                (άλλαξε το κλειδί του διακομιστή). Ζητήστε από τον Διαχειριστή να τον επαναφέρει.</div>
        @endif
        <p class="small text-body-secondary">Ανοίξτε την εφαρμογή κωδικών στο κινητό σας (Authy, Google ή Microsoft Authenticator) και γράψτε τον 6ψήφιο κωδικό που δείχνει τώρα.</p>
        <form method="POST" action="{{ route('two-factor.verify') }}" id="two-factor-form" novalidate>
            @csrf
            <div class="mb-3">
                <label for="code" class="form-label">Κωδικός από την εφαρμογή</label>
                <input id="code" type="text" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required autofocus
                       class="form-control form-control-lg text-center font-monospace @error('code') is-invalid @enderror" placeholder="123456">
                @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="remember_device" id="remember_device" value="1">
                <label class="form-check-label" for="remember_device">Να μη ζητηθεί ξανά σε αυτόν τον υπολογιστή για {{ $days }} ημέρες</label>
            </div>
            <button type="submit" class="btn btn-primary w-100">Είσοδος</button>
        </form>
        <x-slot:footer>
            Χάσατε το κινητό σας; Ζητήστε από τον Διαχειριστή να επαναφέρει τον έλεγχο δύο βημάτων.
            <form method="POST" action="{{ url('/logout') }}" class="mt-2">
                @csrf
                <button type="submit" class="btn btn-link btn-sm p-0" id="two-factor-logout">Έξοδος</button>
            </form>
        </x-slot:footer>
    </x-auth-card>
@endsection
