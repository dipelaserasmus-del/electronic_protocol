{{-- S06: the user's own page for two-step sign-in (user menu → «Έλεγχος δύο βημάτων…») --}}
@extends('layouts.modern')

@section('title', 'Έλεγχος δύο βημάτων')

@section('content')
    <div class="row justify-content-center py-3">
        <div class="col-lg-8 col-xl-6" id="two-factor-settings">
            <h1 class="h4 mb-3"><i class="bi bi-shield-lock me-2" aria-hidden="true"></i>Έλεγχος δύο βημάτων</h1>
            @if (session('status'))
                <div class="alert alert-success small" role="status" id="two-factor-status">{{ session('status') }}</div>
            @endif
            <p class="text-body-secondary">Μετά τον κωδικό πρόσβασης ζητείται και ένας 6ψήφιος κωδικός από εφαρμογή στο κινητό σας
                (Authy, Google ή Microsoft Authenticator). Έτσι κανείς δεν μπαίνει στον λογαριασμό σας μόνο με τον κωδικό σας.</p>
            @if ($user->hasTwoFactor())
                <div class="card mb-3"><div class="card-body">
                    <p class="mb-2"><i class="bi bi-shield-check text-success me-1" aria-hidden="true"></i><strong>Ενεργός</strong>
                        από {{ $user->two_factor_confirmed_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}.</p>
                    @if ($user->two_factor_required)
                        <p class="small text-body-secondary mb-0">Ο Διαχειριστής τον έχει ορίσει υποχρεωτικό για τον λογαριασμό σας. Αν αλλάξετε κινητό,
                            ζητήστε του να τον επαναφέρει: στην επόμενη είσοδο θα τον ρυθμίσετε με το νέο.</p>
                    @else
                        <form method="POST" action="{{ route('two-factor.disable') }}" id="two-factor-disable-form" class="row g-2 align-items-end" novalidate>
                            @csrf
                            <div class="col-sm-6">
                                <label for="code" class="form-label small">Για απενεργοποίηση, ο τρέχων κωδικός της εφαρμογής</label>
                                <input id="code" type="text" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code"
                                       class="form-control font-monospace @error('code') is-invalid @enderror" placeholder="123456">
                                @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-sm-6"><button type="submit" class="btn btn-outline-danger rounded-pill">Απενεργοποίηση</button></div>
                        </form>
                    @endif
                </div></div>
            @else
                <div class="card mb-3"><div class="card-body">
                    <p class="mb-3"><i class="bi bi-shield text-body-secondary me-1" aria-hidden="true"></i>Δεν είναι ενεργός για τον λογαριασμό σας.</p>
                    <a href="{{ route('two-factor.setup') }}" class="btn btn-primary rounded-pill" id="two-factor-enable">Ενεργοποίηση…</a>
                </div></div>
            @endif
        </div>
    </div>
@endsection
