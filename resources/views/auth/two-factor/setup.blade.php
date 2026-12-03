{{-- S06: setting up the code app: the key as a QR code and as text, confirmed with a first code --}}
@extends('layouts.modern')

@section('title', 'Ρύθμιση ελέγχου δύο βημάτων')

@section('content')
    <x-auth-card title="Ρύθμιση ελέγχου δύο βημάτων" id="two-factor-setup-card">
        @if ($required)
            <div class="alert alert-info small" role="status">Ο Διαχειριστής ζήτησε για τον λογαριασμό σας και έναν κωδικό από το κινητό σε κάθε είσοδο. Ρυθμίστε τον μία φορά τώρα.</div>
        @endif
        <ol class="small ps-3">
            <li>Εγκαταστήστε στο κινητό σας μια εφαρμογή κωδικών: Authy, Google Authenticator ή Microsoft Authenticator.</li>
            <li>Στην εφαρμογή επιλέξτε «προσθήκη λογαριασμού» και σκανάρετε τον κωδικό QR.</li>
            <li>Γράψτε παρακάτω τον 6ψήφιο κωδικό που δείχνει η εφαρμογή.</li>
        </ol>
        <div class="text-center mb-2" id="two-factor-qr" aria-label="Κωδικός QR για την εφαρμογή">{!! $qr !!}</div>
        <p class="small text-body-secondary text-center mb-1">Δεν σκανάρεται; Γράψτε στην εφαρμογή αυτό το κλειδί (λογαριασμός: {{ $username }}):</p>
        <p class="text-center font-monospace user-select-all mb-3" id="two-factor-key">{{ $key }}</p>
        <form method="POST" action="{{ route('two-factor.confirm') }}" id="two-factor-setup-form" novalidate>
            @csrf
            <div class="mb-3">
                <label for="code" class="form-label">Κωδικός από την εφαρμογή</label>
                <input id="code" type="text" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required
                       class="form-control form-control-lg text-center font-monospace @error('code') is-invalid @enderror" placeholder="123456">
                @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <button type="submit" class="btn btn-primary w-100">Ενεργοποίηση</button>
        </form>
        <x-slot:footer>
            @if ($required)
                <form method="POST" action="{{ url('/logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-link btn-sm p-0">Έξοδος</button>
                </form>
            @else
                <a href="{{ route('two-factor.settings') }}">Ακύρωση</a>
            @endif
        </x-slot:footer>
    </x-auth-card>
@endsection
