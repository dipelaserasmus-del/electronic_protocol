{{-- AR05: what ΑΡΙΑΔΝΗ found in the old years for the same search (App\Http\Controllers\AriadneCountController), with the
     button for that search there. $years year => count · $total · $found what ΘΗΣΕΑΣ found · $link --}}
<div class="alert alert-light border d-flex flex-wrap align-items-center gap-2 py-2" role="status">
    <i class="bi bi-archive" aria-hidden="true"></i>
    <div class="me-auto">Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) {{ $total === 1 ? 'βρέθηκε' : 'βρέθηκαν' }}{{ $found > 0 ? ' επίσης' : '' }} {{ $total }} {{ $total === 1 ? 'πρωτόκολλο' : 'πρωτόκολλα' }} ({{ collect($years)->sortKeys()->map(fn ($n, $y) => "$y: $n")->implode(' · ') }}).</div>
    <a id="search-ariadne-open" class="btn btn-sm btn-outline-secondary" href="{{ $link }}" target="_blank" rel="noopener">Αναζήτηση στην ΑΡΙΑΔΝΗ ↗</a>
</div>
