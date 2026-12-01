{{-- W03 (owner, 2026-12-01): the administrator's own logo and banner (App\Livewire\BrandingPage; App\Services\Branding\BrandImages) --}}
@php($B = \App\Services\Branding\BrandImages::class)
@php($bar = (string) \App\Models\Config::getConfigValueOf('titleColor'))   {{-- the top bar's own colour, as in layouts/modern --}}
<div class="branding-page">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 class="h4 mb-0 me-auto">Λογότυπο και banner</h1>
        <x-page-preferences />   {{-- R3l --}}
    </div>
    <p class="text-body-secondary small mb-3">
        Το <strong>λογότυπο</strong> φαίνεται πάνω αριστερά σε κάθε σελίδα, πριν από το όνομα της εφαρμογής· το <strong>banner</strong>
        στην πρώτη σελίδα, πάνω από τη φόρμα εισόδου. Ανεβάστε τις δικές σας εικόνες: η εφαρμογή φτιάχνει μόνη της τα μικρά αρχεία
        που χρειάζεται (WebP, λίγα KB, για γρήγορο άνοιγμα)· το αρχείο που ανεβάζετε δεν κρατιέται.
        @unless ($showLogo)
            <br><span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Αυτή τη στιγμή δεν φαίνονται:
            <a href="{{ url('/settings?setting=showLogo') }}">Ρυθμίσεις → Λογότυπο και banner της υπηρεσίας</a>.</span>
        @endunless
    </p>

    <div class="row g-3">
        @foreach (['logo' => ['Λογότυπο', $ownLogo, $logoPreview], 'banner' => ['Banner', $ownBanner, $bannerPreview]] as $kind => [$title, $own, $preview])
            <div class="col-xl-6">
                <div class="card shadow-sm h-100" id="branding-{{ $kind }}">
                    <div class="card-header fw-semibold d-flex align-items-center gap-2">
                        {{ $title }}
                        <span class="badge rounded-pill {{ $own ? 'text-bg-primary' : 'text-bg-secondary' }} ms-auto" id="branding-{{ $kind }}-state">
                            {{ $own ? 'δικό σας' : 'της εφαρμογής' }}</span>
                    </div>
                    <div class="card-body">
                        <div class="small mb-3 branding-needs" id="branding-{{ $kind }}-needs">
                            <div class="fw-semibold mb-1">Τι εικόνα χρειάζεται</div>
                            <ul class="mb-0 ps-3">
                                @if ($kind === 'logo')
                                    <li><strong>Τετράγωνη</strong> (ίδιο πλάτος και ύψος), ιδανικά <strong>512 × 512</strong> pixels ή μεγαλύτερη·
                                        τουλάχιστον {{ $B::LOGO_MIN }} × {{ $B::LOGO_MIN }}.</li>
                                    <li>PNG με <strong>διάφανο φόντο</strong> κατά προτίμηση. Μπαίνει σε λευκό κύκλο 42 pixels πάνω στη μπλε
                                        μπάρα: ένα στρογγυλό λογότυπο ταιριάζει καλύτερα.</li>
                                    <li>Μη τετράγωνη: μπαίνει στο κέντρο, με διάφανο περιθώριο.</li>
                                @else
                                    <li><strong>Οριζόντια λωρίδα</strong>, περίπου 5 φορές πιο φαρδιά από ψηλή: ιδανικά <strong>2000 × 400</strong>
                                        pixels· από 3:1 έως 8:1, πλάτος τουλάχιστον {{ $B::BANNER_MIN_WIDTH }}.</li>
                                    <li>Λευκό ή ανοιχτό φόντο: τα άκρα του σβήνουν μέσα στο φόντο της σελίδας, που παίρνει το χρώμα των άκρων του.</li>
                                @endif
                                <li>PNG, JPG ή WEBP, έως <strong>5 MB</strong> και έως 6000 × 6000 pixels.</li>
                            </ul>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                            <figure class="mb-0 branding-figure">
                                <figcaption class="small text-body-secondary mb-1">{{ $own ? 'Σε χρήση' : 'Σε χρήση (της εφαρμογής)' }}</figcaption>
                                @if ($kind === 'logo')
                                    <div class="branding-bar"@if ($bar) style="background-color: {{ $bar }}"@endif><x-brand-logo :size="42" id="branding-logo-current" /></div>
                                @else
                                    <img class="branding-banner" id="branding-banner-current" alt="Το banner σε χρήση"
                                         src="{{ \App\Support\Branding::asset('banner-1200.webp') }}">
                                @endif
                            </figure>
                            @if ($preview)
                                <figure class="mb-0 branding-figure">
                                    <figcaption class="small fw-semibold mb-1">Το νέο, όπως θα φαίνεται</figcaption>
                                    @if ($kind === 'logo')
                                        <div class="branding-bar"@if ($bar) style="background-color: {{ $bar }}"@endif><img class="brand-logo" id="branding-logo-new" src="{{ $preview }}" width="42" height="42" alt="Το νέο λογότυπο"></div>
                                    @else
                                        <img class="branding-banner" id="branding-banner-new" src="{{ $preview }}" alt="Το νέο banner">
                                    @endif
                                </figure>
                            @endif
                        </div>

                        <label class="form-label small fw-semibold mb-1" for="branding-{{ $kind }}-file">{{ $own ? 'Αλλαγή εικόνας' : 'Δική σας εικόνα' }}</label>
                        <input class="form-control" id="branding-{{ $kind }}-file" type="file"
                               accept="image/png,image/jpeg,image/webp" wire:model="{{ $kind }}Upload" wire:key="branding-{{ $kind }}-file-{{ $own ? 'own' : 'app' }}">
                        {{-- the message under the field (Livewire keeps a file field's own classes, so it is not marked red itself) --}}
                        @error($kind.'Upload')<div class="invalid-feedback d-block" id="branding-{{ $kind }}-error">{{ $message }}</div>@enderror
                        <div wire:loading wire:target="{{ $kind }}Upload" class="small text-body-secondary mt-1">
                            <span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Ανέβασμα…</div>

                        <div class="d-flex flex-wrap gap-2 mt-3">
                            @if ($preview)
                                <button type="button" class="btn btn-primary rounded-pill" wire:click="save('{{ $kind }}')" id="branding-{{ $kind }}-save">Αποθήκευση</button>
                                <button type="button" class="btn btn-outline-secondary rounded-pill" wire:click="cancel('{{ $kind }}')">Ακύρωση</button>
                            @endif
                            @if ($own)
                                <button type="button" class="btn btn-outline-danger rounded-pill ms-auto" wire:click="restore('{{ $kind }}')" id="branding-{{ $kind }}-restore"
                                        data-confirm="Να επανέλθει η εικόνα που ήρθε με την εφαρμογή;">Επαναφορά της αρχικής</button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
