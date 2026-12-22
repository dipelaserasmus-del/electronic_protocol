{{-- Διατήρηση of an e-mail's form; R5zt (owner, 2026-12-22): in «Ανάθεση και απόδειξη παραλαβής», under «Διεκπεραίωση έως» --}}
<label for="f-{{ $uid }}-keep" class="form-label small fw-semibold mb-1">Διατήρηση</label>
<select id="f-{{ $uid }}-keep" class="form-select" wire:model="forms.{{ $uid }}.keep" @disabled(! $mayChangeKeep)
        @unless ($mayChangeKeep) title="Οι ρυθμίσεις δεν επιτρέπουν αλλαγή: ακολουθεί τον φάκελο" @endunless>
    <option value="">—</option>
    @foreach ($keepYears as $y)<option value="{{ $y }}" @selected((string) $y === ($f['keep'] ?? ''))>{{ $y }} {{ $y == 1 ? 'έτος' : 'έτη' }}</option>@endforeach
    @foreach ($keepWords as $w)<option value="{{ $w }}" @selected((string) $w === ($f['keep'] ?? ''))>{{ $w }}</option>@endforeach
</select>
