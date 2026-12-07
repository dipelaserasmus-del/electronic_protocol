{{-- AR01a: the register of one month, printable, no JavaScript --}}
@extends('archive.layout', ['base' => '../'])

@section('title', 'Μητρώο '.$month)

@section('content')
<nav class="months no-print">
    @foreach ($months as $m)
        <a href="{{ $m }}.html" @class(['current' => $m === $month])>{{ $m === 'undated' ? 'χωρίς ημ/νία' : substr($m, 5, 2).'/'.substr($m, 0, 4) }}</a>
    @endforeach
</nav>
<h1>Βιβλίο πρωτοκόλλου {{ $year }}: {{ $month === 'undated' ? 'χωρίς ημερομηνία' : substr($month, 5, 2).'/'.substr($month, 0, 4) }}</h1>
<p class="muted">{{ count($rows) }} πρωτόκολλα.</p>
<table class="list register">
    <thead><tr><th>Αρ.</th><th>Ημ/νία</th><th>Φάκελος</th><th>Θέμα</th><th>Αρχή έκδοσης / Απευθύνεται</th></tr></thead>
    <tbody>
    @foreach ($rows as $p)
        <tr>
            <td><a href="../{{ $p['page'] }}">{{ $p['number'] }}</a></td>
            <td>{{ $p['date'] ? \Illuminate\Support\Str::of($p['date'])->explode('-')->reverse()->implode('/') : '' }}</td>
            <td>{{ $p['folder'] }}</td>
            <td>{{ $p['subject'] }}</td>
            <td>{{ $p['in_authority'] ?: $p['out_to'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@endsection
