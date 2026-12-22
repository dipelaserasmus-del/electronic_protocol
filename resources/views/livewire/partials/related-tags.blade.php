{{--
    Σχετικοί αριθμοί as tags (R1e / R1f; R5zt: shared by the protocol form and the inbox's forms), inside x-data="tagBox('sxetiko', …)".
    $related: App\Support\RelatedNumbers::resolve(); $id: the input's id; $args: more arguments for removeTag (the inbox:
    ", <uid>"); $error; $boxId, $help (the id of the explanation) optional.
--}}
<div class="form-control d-flex flex-wrap align-items-center gap-1 tag-box @if ($error) is-invalid @endif" @if ($boxId ?? null) id="{{ $boxId }}" @endif
     x-on:click.self="$el.querySelector('.tag-input')?.focus()">
    @foreach ($related as $i => $r)
        @php
            $title = match (true) {
                $r['detached'] ?? false => 'Στο αρχείο ΑΡΙΑΔΝΗ (το έτος αποσπάστηκε)',   // AR01c
                $r['protocol'] !== null => $r['protocol']->thema,
                $r['exists'] => 'Υπάρχει πρωτόκολλο με αυτόν τον αριθμό',
                (bool) preg_match('~^\d+/\d{4}$~', $r['text']) => 'Δεν υπάρχει πρωτόκολλο '.$r['text'],
                default => 'Δεν είναι αριθμός πρωτοκόλλου (π.χ. 12/2026)',
            };
        @endphp
        <span class="badge rounded-pill border d-inline-flex align-items-center gap-1 tag-pill related-pill {{ ($r['detached'] ?? false) ? 'tag-archive text-bg-light' : ($r['exists'] ? 'tag-ok' : 'tag-missing') }}"
              wire:key="rel-{{ $id }}-{{ $i }}-{{ $r['text'] }}" data-tag="{{ $r['text'] }}" title="{{ $title }}">
            <span class="d-inline-flex align-items-center gap-1" x-show="editing !== {{ $i }}">
                @if ($r['detached'] ?? false)<i class="bi bi-archive tag-icon" aria-hidden="true"></i>@elseif ($r['exists'])<x-icon name="check" class="tag-icon" />@else<x-icon name="warning" class="tag-icon" />@endif
                <button type="button" class="tag-text" x-on:click="edit({{ $i }})" aria-label="Αλλαγή {{ $r['text'] }}">{{ $r['text'] }}</button>
                @if (($r['detached'] ?? false) && $r['ariadne'])
                    {{-- AR01c: the year is in ΑΡΙΑΔΝΗ --}}
                    <a href="{{ $r['ariadne'] }}" target="_blank" rel="noopener" class="tag-open text-reset text-decoration-none related-ariadne"
                       aria-label="Άνοιγμα του {{ $r['text'] }} στην ΑΡΙΑΔΝΗ">↗</a>
                @endif
                @if ($r['protocol'])
                    <a href="{{ url('/home/'.$r['protocol']->id) }}" target="_blank" class="tag-open text-reset text-decoration-none"
                       aria-label="Άνοιγμα του {{ $r['text'] }} σε νέα καρτέλα">↗</a>
                @endif
                <button type="button" class="btn-close" style="font-size: .55em" x-on:click="pending($wire.removeTag('sxetiko', {{ $i }}{{ $args }}), '')"
                        aria-label="Αφαίρεση {{ $r['text'] }}"></button>
            </span>
            <input class="tag-edit" data-edit="{{ $i }}" x-show="editing === {{ $i }}" x-cloak autocomplete="off" aria-label="Αλλαγή {{ $r['text'] }}"
                   x-on:keydown="key($event, {{ $i }})" x-on:blur="left($event, {{ $i }})">
        </span>
    @endforeach
    <input id="{{ $id }}" class="border-0 flex-grow-1 p-0 bg-transparent tag-input" autocomplete="off"
           placeholder="{{ $related ? '' : 'π.χ. 12/2026' }}" @if ($help ?? null) aria-describedby="{{ $help }}" @endif
           x-on:keydown="key($event)" x-on:input="typed($event)" x-on:blur="left($event)">
</div>
@if ($error)<div class="invalid-feedback d-block">{{ $error }}</div>@endif
