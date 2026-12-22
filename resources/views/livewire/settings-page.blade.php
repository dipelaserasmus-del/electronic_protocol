{{-- R6c: the settings, drawn from App\Support\SettingsCatalog. R6f (owner, 2026-11-25): as GitHub's settings: the menu of
     sections on the left (under headings), one section on the right with its title, what it is for, and its own save --}}
<div class="settings-page row g-4">
    {{-- R3l: the title across the page, with the page's own choices (⚙) at its right end. R6o (owner, 2026-12-02): on wide
         screens the title stays under the top bar and the menu under it, while a long section (the stamp) scrolls --}}
    <div class="col-12 d-flex flex-wrap align-items-center gap-2 mb-n3 settings-title">
        <h1 class="h4 mb-0 me-auto">Ρυθμίσεις</h1>
        <x-page-preferences />
    </div>
    <nav class="col-lg-3 settings-nav" aria-label="Ενότητες ρυθμίσεων">
        @php $heading = false; @endphp
        @foreach ($groups as $id => $s)
            @if ($s['heading'] !== $heading)
                @if ($heading !== false)<hr class="my-2">@endif
                @if ($s['heading'])<div class="settings-nav-heading">{{ $s['heading'] }}</div>@endif
                @php $heading = $s['heading']; @endphp
            @endif
            <a href="{{ url('/settings?section='.$id) }}" wire:click.prevent="show('{{ $id }}')" data-section="{{ $id }}"
               class="settings-nav-item @if ($id === $current) active @endif" @if ($id === $current) aria-current="page" @endif>
                <i class="bi bi-{{ $s['icon'] }}" aria-hidden="true"></i><span>{{ $s['title'] }}</span></a>
        @endforeach
    </nav>

    {{-- R6n: a section with a page of its own (SettingsCatalog::PAGES) is wider: the stamp's drawing, the pictures, the rules --}}
    <div class="{{ $page ? 'col-lg-9' : 'col-lg-9 col-xl-7' }}" wire:key="section-{{ $current }}">
        @php
            // the section's title and what it is for: inside the form, or alone for a section without settings (R6n)
            $head = '<h2 class="h4 mb-1">'.e($g['title']).'</h2><p class="text-body-secondary mb-0">'.e($g['description']).'</p><hr class="mt-2 mb-3">';
        @endphp
        @if ($g['settings'])
        <form wire:submit="save" class="settings-section" id="set-{{ $current }}">
            {!! $head !!}
            @if ($errors->any())
                <x-notice type="error" id="settings-errors">Δεν αποθηκεύτηκε: {{ $errors->count() === 1 ? 'ένα πεδίο θέλει' : $errors->count().' πεδία θέλουν' }} διόρθωση.</x-notice>
            @endif
            @php
                // R6d: settings that work together ('box') are drawn in one frame
                $segments = [];
                foreach ($g['settings'] as $key => $def) {
                    if (! empty($def['inline'])) {
                        continue;   // A13: drawn beside the setting whose 'unit' it is
                    }
                    $box = $def['box'] ?? null;
                    if ($box !== null && $segments && end($segments)['box'] === $box) {
                        $segments[array_key_last($segments)]['settings'][$key] = $def;
                    } else {
                        $segments[] = ['box' => $box, 'settings' => [$key => $def]];
                    }
                }
            @endphp
            @foreach ($segments as $segment)
                @if ($segment['box'])
                    @php $boxDef = $g['boxes'][$segment['box']]; @endphp
                    <fieldset class="setting-box border rounded-3 px-3 pt-1 pb-0 mb-3" id="box-{{ $segment['box'] }}">
                        <legend class="float-none w-auto px-2 mb-0 fs-6 fw-semibold"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>{{ $boxDef['title'] }}</legend>
                        <p class="small text-body-secondary mb-2">{{ $boxDef['help'] }}</p>
                @endif
                @foreach ($segment['settings'] as $key => $def)
                    @isset($def['when'])<div x-data x-show="$wire.values.{{ $def['when'][0] }} === '{{ $def['when'][1] }}'" @if (($values[$def['when'][0]] ?? '') !== $def['when'][1]) x-cloak @endif>@endisset   {{-- FR04 --}}
                    @if (! empty($def['part']))
                        {{-- R7d (owner, 2026-12-07): a part of the section, under a line (none above the first) --}}
                        @php $partDef = $g['parts'][$def['part']]; @endphp
                        @unless ($loop->parent->first && $loop->first)<hr class="settings-part-rule mt-4 mb-3">@endunless
                        <h3 class="h5 mb-2 settings-part" id="part-{{ $def['part'] }}"><i class="bi bi-{{ $partDef['icon'] }} me-1" aria-hidden="true"></i>{{ $partDef['title'] }}</h3>
                        @isset($partDef['notice'])
                            @include($partDef['notice'], ['id' => 'part-'.$def['part'].'-notice'])
                        @endisset
                    @endif
                    @include('livewire.partials.setting-field')
                    @if ($key === 'saveCycleSxetiko' && $relatedOn)
                        @include('livewire.partials.related-existing')
                    @endif
                    @isset($def['when'])</div>@endisset
                @endforeach
                @if ($segment['box'])
                    </fieldset>
                @endif
            @endforeach
            @if ($current === 'contacts' && $forwardsLeft)
                @include('livewire.partials.forwards-left')
            @endif
            <hr class="mt-1 mb-3">
            <button type="submit" class="btn btn-primary rounded-pill" id="settings-save">Αποθήκευση</button>
        </form>
        @else
            <div class="settings-section" id="set-{{ $current }}">{!! $head !!}</div>   {{-- R6n: a section without settings --}}
        @endif
        @if ($page)
            {{-- R6n (owner, 2026-12-02): what was a page of the user menu, under the section's settings --}}
            <div class="settings-page-part @if ($g['settings']) mt-4 pt-3 border-top @endif" id="set-{{ $current }}-page">
                <livewire:dynamic-component :is="$page" :key="'page-'.$current" />
            </div>
        @endif
    </div>
</div>
