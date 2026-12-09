{{--
    One setting of "Ρυθμίσεις" (R6c), from App\Support\SettingsCatalog: its field, the short line under it ('help'),
    and an ⓘ next to its name that opens the fuller explanation ('more') on hover, focus or tap (R6d).
    The ⓘ sits outside the <label>, so pressing it never flips a switch.
--}}
@php
    $err = $errors->first('values.'.$key);
    $fid = 's-'.$key;
@endphp
<div class="mb-3 setting" data-setting="{{ $key }}">
    @php
        $more = $def['more'] ?? null;
        $info = $more
            ? '<button type="button" class="btn btn-link p-0 ms-1 lh-1 align-baseline text-body-secondary setting-more" data-more="'.e($key).'"'
                .' aria-label="Τι κάνει: '.e($def['label']).'" data-bs-title="'.e($def['label']).'" data-bs-content="'.e($more).'"'
                .' x-data x-init="bootstrap.Popover.getOrCreateInstance($el, { trigger: \'hover focus\', placement: \'auto\', customClass: \'setting-popover\' })">'
                .'<i class="bi bi-info-circle" aria-hidden="true"></i></button>'
            : '';
    @endphp
    @if ($def['kind'] === 'bool')
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="{{ $fid }}"
                   @checked($values[$key] === '1')
                   x-on:change="$wire.set('values.{{ $key }}', $event.target.checked ? '1' : '0', false)">
            <label class="form-check-label fw-semibold small" for="{{ $fid }}">{{ $def['label'] }}</label>{!! $info !!}
        </div>
    @else
        <div class="mb-1"><label class="form-label fw-semibold small mb-0" for="{{ $fid }}">{{ $def['label'] }}</label>{!! $info !!}</div>
        @if ($def['kind'] === 'select')
            <select id="{{ $fid }}" class="form-select @if ($err) is-invalid @endif" wire:model="values.{{ $key }}">
                @foreach ($def['options'] as $v => $label)
                    <option value="{{ $v }}">{{ $label }}</option>
                @endforeach
            </select>
        @elseif ($def['kind'] === 'days')
            {{-- P10: the working days, a box for each; saved as «1,2,3,4,5» (ISO numbers, Monday first) --}}
            @php $chosen = \App\Support\WorkingHours::parseDays($values[$key]); @endphp
            <div id="{{ $fid }}" class="d-flex flex-wrap gap-2 setting-days" role="group" aria-label="{{ $def['label'] }}"
                 x-data x-on:change="$wire.set('values.{{ $key }}', [...$el.querySelectorAll('input:checked')].map(i => i.value).join(','), false)">
                @foreach (\App\Support\WorkingHours::DAY_NAMES as $n => $name)
                    <input type="checkbox" class="btn-check" id="{{ $fid }}-{{ $n }}" value="{{ $n }}" autocomplete="off" @checked(in_array($n, $chosen, true))>
                    <label class="btn btn-sm btn-outline-primary rounded-pill" for="{{ $fid }}-{{ $n }}" title="{{ $name }}">{{ \App\Support\WorkingHours::DAY_SHORT[$n] }}</label>
                @endforeach
            </div>
        @elseif ($def['kind'] === 'mailfolder')
            {{-- R7c: the account's folders, read from the mail server once the section is drawn (SettingsPage::loadMailFolders) --}}
            @php
                $saved = $values[$key];
                $listed = $mailFolders ?? [];
            @endphp
            <div class="d-flex flex-wrap align-items-center gap-2" @if ($mailFolders === null) x-init="$wire.loadMailFolders()" @endif>
                <select id="{{ $fid }}" class="form-select w-auto @if ($err) is-invalid @endif" wire:model="values.{{ $key }}" style="min-width: 16rem"
                        wire:loading.attr="disabled" wire:target="loadMailFolders">
                    <option value="">INBOX (προεπιλογή)</option>
                    @foreach ($listed as $path => $label)
                        <option value="{{ $path }}">{{ $label }}</option>
                    @endforeach
                    @if ($saved !== '' && ! array_key_exists($saved, $listed))
                        <option value="{{ $saved }}">{{ \App\Services\Mail\MailFolders::label($saved) }}{{ $mailFolders !== null && $mailFoldersError === null ? ' (δεν βρέθηκε στον διακομιστή)' : '' }}</option>
                    @endif
                </select>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" id="mail-folders-reload"
                        wire:click="loadMailFolders(true)" wire:loading.attr="disabled" wire:target="loadMailFolders">
                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Ανανέωση λίστας
                </button>
                <span class="small text-body-secondary" wire:loading wire:target="loadMailFolders" id="mail-folders-loading">
                    <span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Ανάγνωση φακέλων από τον διακομιστή…
                </span>
            </div>
            @if ($mailFoldersError)
                <div class="small text-warning-emphasis mt-1" id="mail-folders-error">{{ $mailFoldersError }}</div>
            @endif
        @elseif ($def['kind'] === 'color')
            <div class="input-group">
                <input id="{{ $fid }}" type="text" class="form-control @if ($err) is-invalid @endif" wire:model.live.blur="values.{{ $key }}" autocomplete="off" placeholder="#1f4e79">
                <input type="color" class="form-control form-control-color" aria-label="Επιλογή χρώματος"
                       value="{{ preg_match('/^#[0-9a-fA-F]{6}$/', $values[$key]) ? $values[$key] : '#0d6efd' }}"
                       x-on:change="$wire.set('values.{{ $key }}', $event.target.value)">
                @if ($err)<div class="invalid-feedback">{{ $err }}</div>@endif
            </div>
        @elseif (isset($def['unit']))
            {{-- A13: a number and its unit (another setting, a select: e.g. 6 | μήνες) --}}
            @php
                $unitKey = $def['unit'];
                $unitDef = \App\Support\SettingsCatalog::all()[$unitKey];
                $unitErr = $errors->first('values.'.$unitKey);
            @endphp
            <div class="input-group setting-with-unit" style="max-width: 22rem">
                <input id="{{ $fid }}" type="text" class="form-control @if ($err) is-invalid @endif"
                       wire:model="values.{{ $key }}" autocomplete="off" inputmode="numeric">
                <select id="s-{{ $unitKey }}" class="form-select @if ($unitErr) is-invalid @endif" wire:model="values.{{ $unitKey }}" aria-label="{{ $unitDef['label'] }}">
                    @foreach ($unitDef['options'] as $v => $label)
                        <option value="{{ $v }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @if ($unitErr)<div class="invalid-feedback d-block">{{ $unitErr }}</div>@endif
        @else
            <input id="{{ $fid }}" type="{{ $def['kind'] === 'url' ? 'url' : 'text' }}" class="form-control @if ($err) is-invalid @endif"
                   wire:model="values.{{ $key }}" autocomplete="off" @if ($def['kind'] === 'int') inputmode="decimal" @endif>
        @endif
    @endif
    @if ($err && $def['kind'] !== 'color')<div class="invalid-feedback d-block">{{ $err }}</div>@endif
    @if (! empty($def['help']))<div class="form-text">{{ $def['help'] }}</div>@endif
</div>
