{{-- AR01c: a search in a year detached to ΑΡΙΑΔΝΗ says so, with the link there, instead of «nothing found»; any other
     search says which years are there (the quick search, SearchResults, and the advanced one, SearchPage) --}}
@php $hiddenYears = \App\Services\Archive\DetachedYears::hidden(); @endphp
@if ($criteria->year !== null && in_array($criteria->year, $hiddenYears, true))
    @php $ariadne = \App\Support\Ariadne::url($criteria->year, $criteria->number !== null && $criteria->numberTo === null ? $criteria->number : null); @endphp
    <div class="alert alert-secondary d-flex align-items-center gap-2" id="search-detached" role="status">
        <i class="bi bi-archive" aria-hidden="true"></i>
        <div>Το έτος {{ $criteria->year }} έχει μεταφερθεί στο αρχείο ΑΡΙΑΔΝΗ (μόνο για ανάγνωση).
            @if ($ariadne)<a href="{{ $ariadne }}" target="_blank" rel="noopener" class="ms-1">Άνοιγμα στην ΑΡΙΑΔΝΗ</a>
            @else <span class="text-body-secondary">Η διεύθυνση της ΑΡΙΑΔΝΗΣ δεν έχει οριστεί (Ρυθμίσεις).</span>@endif</div>
    </div>
@elseif ($hiddenYears !== [])
    <div class="small text-body-secondary mb-2" id="search-detached-note"><i class="bi bi-archive me-1" aria-hidden="true"></i>{{ count($hiddenYears) === 1 ? 'Το έτος' : 'Τα έτη' }} {{ implode(', ', $hiddenYears) }} {{ count($hiddenYears) === 1 ? 'βρίσκεται' : 'βρίσκονται' }} στο αρχείο ΑΡΙΑΔΝΗ.</div>
@endif
