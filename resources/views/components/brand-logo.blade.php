{{-- W01: the institution's logo (public/images/brand), 1x and 2x WebP of a few KB; width and height given so nothing
     moves while it loads. $size: the shown size in px (the files cover up to 72 px sharp). --}}
@props(['size' => 40])
<img src="{{ \App\Support\Branding::asset('logo-48.webp') }}"
     srcset="{{ \App\Support\Branding::asset('logo-48.webp') }} 48w, {{ \App\Support\Branding::asset('logo-96.webp') }} 96w, {{ \App\Support\Branding::asset('logo-144.webp') }} 144w"
     sizes="{{ (int) $size }}px" width="{{ (int) $size }}" height="{{ (int) $size }}" alt="Λογότυπο" decoding="async" fetchpriority="high"
     {{ $attributes->merge(['class' => 'brand-logo']) }}>
