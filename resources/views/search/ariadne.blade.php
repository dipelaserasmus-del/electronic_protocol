{{-- AR05: the slot of the box «Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν …», under the count line of the results. The
     page is drawn without asking ΑΡΙΑΔΝΗ; resources/modern/ariadne-hint.js then asks /search/ariadne (App\Http\Controllers\
     AriadneCountController) and shows the box only when ΑΡΙΑΔΝΗ found something. $ariadne: App\Support\Ariadne::searchParams()
     (null: ΑΡΙΑΔΝΗ cannot run this search, no slot). The key keeps the box while paging or sorting the same search. --}}
@if (! empty($ariadne))
    @php $ariadneUrl = route('search.ariadne', $ariadne + ['found' => $protocols->total()]); @endphp
    <div id="search-ariadne" wire:ignore wire:key="ariadne-{{ sha1(json_encode($ariadne).'|'.$protocols->total()) }}"
         x-data="ariadneHint" data-url="{{ $ariadneUrl }}" hidden></div>
@endif
