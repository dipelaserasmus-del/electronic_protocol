{{-- AR01a: the protocols deleted before the package was written, with their files --}}
@extends('archive.layout', ['base' => '../'])

@section('title', 'Διαγραμμένα πρωτόκολλα')

@section('content')
<h1>Διαγραμμένα πρωτόκολλα του {{ $year }}</h1>
<p class="muted">Πρωτόκολλα που είχαν διαγραφεί (βρίσκονταν στον κάδο) όταν γράφτηκε το αρχείο του έτους.</p>
@if ($deleted)
    <table class="list">
        <thead><tr><th>Αρ.</th><th>Ημ/νία</th><th>Φάκελος</th><th>Θέμα</th><th>Διαγράφηκε</th><th>Αρχεία</th></tr></thead>
        <tbody>
        @foreach ($deleted as $d)
            <tr>
                <td>{{ $d['number'] }}</td>
                <td>{{ $show('date', $d['date']) }}</td>
                <td>{{ $d['folder'] }}</td>
                <td>{{ $d['subject'] }}</td>
                <td>{{ $show('time', $d['deleted_at']) }}{{ $d['deleted_by'] ? ' από '.$d['deleted_by'] : '' }}</td>
                <td>
                    @foreach ($files['d'.$d['id']] ?? [] as $f)
                        <a href="../{{ $href($f['path']) }}">{{ $f['name'] }}</a>@if (! $loop->last)<br>@endif
                    @endforeach
                    @foreach ($missing['d'.$d['id']] ?? [] as $m)
                        <span class="warn">{{ $m['name'] }} (λείπει)</span>
                    @endforeach
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@else
    <p class="muted">Κανένα.</p>
@endif
@endsection
