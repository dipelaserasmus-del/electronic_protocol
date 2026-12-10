{{--
    W01 (owner, 2026-12-01): the first page and the sign-in form in one (was a picture with a «Είσοδος» link to a second
    page). The page's background is the banner's own paper, stretched over the whole window (public/images/brand/
    background.webp, ~3 KB); the banner (logo and lettering) right above the form; at the bottom, room for the
    application's information and the user manual (to come). Shown at / and /login (LoginController::showLoginForm).
    The form's fields, names and ids are those of the old login page: signing in works as before.
    Without the logo (Ρυθμίσεις → «Λογότυπο και banner της υπηρεσίας» off): the application's name instead of the banner.
    TH01 (owner, 2026-12-05): the application is named «Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ»; its ship is a watermark here.
--}}
@php
    use App\Support\Branding;
    $brandName = config('app.name', 'Ηλ. Πρωτόκολλο ΘΗΣΕΑΣ');
    $institution = \App\Models\Config::getConfigValueOf('ipiresiasName');
    $showLogo = Branding::showLogo();
@endphp
<!DOCTYPE html>
@php([$bannerW, $bannerH] = Branding::bannerSize())
<html lang="el" class="welcome-page" style="--welcome-bg: url('{{ Branding::asset('background.webp') }}')@if ($paper = Branding::own('banner')['paper'] ?? null); background-color: {{ $paper }}@endif">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Είσοδος · {{ $brandName }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    @if ($showLogo)
        {{-- the banner is the largest picture of the page: asked for before the styles are read --}}
        <link rel="preload" as="image" imagesrcset="{{ Branding::asset('banner-640.webp') }} 640w, {{ Branding::asset('banner-1200.webp') }} 1200w, {{ Branding::asset('banner-2000.webp') }} 2000w"
              imagesizes="(min-width: 1100px) 1000px, 94vw" fetchpriority="high">
    @endif
    @vite(['resources/modern/app.scss'])
</head>
<body>
<div class="welcome">
    <main class="welcome-main">
        @if ($showLogo)
            <h1 class="visually-hidden">{{ $brandName }}@if ($institution) · {{ $institution }}@endif</h1>
            <img class="welcome-banner" id="welcome-banner"
                 src="{{ Branding::asset('banner-1200.webp') }}"
                 srcset="{{ Branding::asset('banner-640.webp') }} 640w, {{ Branding::asset('banner-1200.webp') }} 1200w, {{ Branding::asset('banner-2000.webp') }} 2000w"
                 sizes="(min-width: 1100px) 1000px, 94vw" width="{{ $bannerW }}" height="{{ $bannerH }}" fetchpriority="high" decoding="async"
                 alt="{{ $institution ?: 'Λογότυπο της υπηρεσίας' }}">
        @else
            <div class="welcome-title" id="welcome-title">
                <h1 class="display-5 mb-1">{{ $brandName }}</h1>
                @if ($institution)<div class="fs-5">{{ $institution }}</div>@endif
            </div>
        @endif

        {{-- TH01: the application's emblem, the ship of Theseus, a watermark on the paper centred behind the form --}}
        <div class="welcome-card-wrap">
        <div class="welcome-ship" id="welcome-ship" aria-hidden="true"></div>
        <div class="card welcome-card" id="login-card">
            <div class="card-body p-4">
                <div class="text-center mb-3">
                    @if ($showLogo)<div class="welcome-app-name">{{ $brandName }}</div>@endif
                    <h2 class="h4 mb-0">Είσοδος</h2>
                </div>
                @if (session('status'))
                    <div class="alert alert-success small" role="status" id="login-card-status">{{ session('status') }}</div>
                @endif
                <form method="POST" action="{{ url('/login') }}" id="login-form" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label for="username" class="form-label">Όνομα χρήστη</label>
                        <input id="username" type="text" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus
                               class="form-control @error('username') is-invalid @enderror">
                        @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Κωδικός</label>
                        <input id="password" type="password" name="password" autocomplete="current-password" required
                               class="form-control @error('password') is-invalid @enderror">
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @if ((int) config('auth.remember_days') > 0) {{-- Z35 (P8): AUTH_REMEMBER_DAYS=0 turns it off --}}
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember" @checked(old('remember'))>
                        <label class="form-check-label" for="remember">Να με θυμάσαι</label>
                    </div>
                    @endif
                    <button type="submit" class="btn btn-primary w-100">Είσοδος</button>
                </form>
                <div class="text-center small mt-3">
                    <a href="{{ url('/password/resetForm') }}" id="login-forgot">Ξεχάσατε τον κωδικό;</a>
                    @if ($allowregister ?? false)
                        <span class="text-body-secondary mx-1">·</span><a href="{{ url('/register') }}" id="login-register">Εγγραφή</a>
                    @endif
                </div>
            </div>
        </div>
        </div>
    </main>

    {{-- W01: room kept for the application's information and the user manual. W02: «Πληροφορίες» is the about page (open
         to every visitor); the manual links to its HTML pages once they are built (manual:build), «σύντομα» until then --}}
    <footer class="welcome-footer" id="welcome-extras">
        <div class="welcome-extras">
            <a class="welcome-extra" id="welcome-about" href="{{ url('/about') }}">Πληροφορίες</a>
            @if ($manualUrl = \App\Support\Manual::url())
                <a class="welcome-extra" id="welcome-manual" href="{{ $manualUrl }}" target="_blank" rel="noopener">Εγχειρίδιο χρήσης</a>
            @else
                <span class="welcome-extra welcome-extra-soon" id="welcome-manual" aria-disabled="true" title="Σύντομα διαθέσιμο">
                    Εγχειρίδιο χρήσης <span class="badge rounded-pill">σύντομα</span>
                </span>
            @endif
        </div>
    </footer>
</div>
</body>
</html>
