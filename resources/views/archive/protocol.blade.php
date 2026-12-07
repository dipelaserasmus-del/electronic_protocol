{{-- AR01a: one protocol of a year package, every field, its people, its files and its history; no JavaScript --}}
@extends('archive.layout', ['base' => '../'])

@section('title', 'Πρωτόκολλο '.$p['number'].'/'.$year)

@section('content')
<nav class="pager no-print">
    @if ($previous)<a href="../{{ $previous }}">‹ Προηγούμενο</a>@endif
    @if ($p['date'])<a href="../register/{{ substr($p['date'], 0, 7) }}.html">Ο μήνας</a>@endif
    @if ($next)<a href="../{{ $next }}">Επόμενο ›</a>@endif
</nav>
<h1>Πρωτόκολλο {{ $p['number'] }}/{{ $year }}</h1>
<table class="fields">
    @foreach ($labels as $column => $label)
        @continue($column === 'number' || $p[$column] === null || $p[$column] === '')
        <tr><th>{{ $label }}</th><td>{{ $p[$column] }}</td></tr>
    @endforeach
</table>

<h2>Συνημμένα</h2>
@php $live = array_filter($files, fn ($f) => $f['deleted_at'] === null); $trashed = array_filter($files, fn ($f) => $f['deleted_at'] !== null); @endphp
@if ($live)
    <ul class="files">
        @foreach ($live as $f)
            <li><a href="../{{ $f['path'] }}">{{ $f['name'] }}</a> <span class="muted">({{ number_format($f['size'] / 1024, 0, ',', '.') }} KB{{ $f['ada'] ? ', ΑΔΑ '.$f['ada'] : '' }})</span></li>
        @endforeach
    </ul>
@else
    <p class="muted">Κανένα.</p>
@endif
@if ($trashed)
    <h3>Στον κάδο όταν γράφτηκε το αρχείο</h3>
    <ul class="files trashed">
        @foreach ($trashed as $f)
            <li><a href="../{{ $f['path'] }}">{{ $f['name'] }}</a> <span class="muted">(διαγράφηκε {{ substr((string) $f['deleted_at'], 0, 10) }}{{ $f['deleted_by'] ? ' από '.$f['deleted_by'] : '' }})</span></li>
        @endforeach
    </ul>
@endif
@if ($missing)
    <p class="warn">Λείπουν {{ count($missing) }} αρχεία που η εφαρμογή κατέγραφε αλλά δεν είχε πια:
        {{ implode(', ', array_column($missing, 'name')) }}.</p>
@endif

@if ($history)
    <h2>Ιστορικό</h2>
    <table class="list">
        <thead><tr><th>Πότε</th><th>Ποιος</th><th>Τι</th></tr></thead>
        <tbody>
        @foreach ($history as $h)
            <tr><td>{{ str_replace('T', ' ', substr($h['at'], 0, 16)) }}</td><td>{{ $h['user'] }}</td><td>{{ $h['action'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif
@endsection
