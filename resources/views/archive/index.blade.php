{{-- AR01a: the year's search, from the disk (file://): the data comes from assets/register.js by <script src>,
     because browsers refuse fetch() from file://. Without JavaScript: the register by month. --}}
@extends('archive.layout', ['base' => ''])

@section('title', 'Αναζήτηση')

@section('content')
<h1>Αρχείο πρωτοκόλλου {{ $year }}</h1>
<p class="muted">{{ number_format($count, 0, ',', '.') }} πρωτόκολλα. Αναζήτηση σε αριθμό, θέμα, αποστολέα, παραλήπτη,
    φάκελο, λέξεις κλειδιά, παρατηρήσεις· τόνοι και κεφαλαία δεν μετράνε.</p>

<form id="search" class="search no-print" onsubmit="return false">
    <input id="q" type="search" placeholder="π.χ. άδεια εκπαιδευτικού, 123, Φ.2.1" autofocus>
    <label>Από <input id="from" type="date" min="{{ $year }}-01-01" max="{{ $year }}-12-31"></label>
    <label>Έως <input id="to" type="date" min="{{ $year }}-01-01" max="{{ $year }}-12-31"></label>
    <label>Φάκελος <select id="folder"><option value="">όλοι</option>
        @foreach ($folders as $f)<option>{{ $f }}</option>@endforeach
    </select></label>
</form>
<noscript><p class="warn">Η αναζήτηση χρειάζεται JavaScript. Χωρίς αυτή: το μητρώο ανά μήνα, παρακάτω.</p></noscript>
<p id="summary" class="muted"></p>
<table id="results" class="list" hidden>
    <thead><tr><th>Αρ.</th><th>Ημ/νία</th><th>Φάκελος</th><th>Θέμα</th><th>Αρχή έκδοσης / Απευθύνεται</th><th>Αρχεία</th></tr></thead>
    <tbody></tbody>
</table>

<h2>Το μητρώο ανά μήνα</h2>
<nav class="months">
    @foreach ($months as $m)
        <a href="register/{{ $m }}.html">{{ $m === 'undated' ? 'χωρίς ημ/νία' : substr($m, 5, 2).'/'.substr($m, 0, 4) }}</a>
    @endforeach
    @if ($deletedCount)<a href="register/deleted.html">Διαγραμμένα ({{ $deletedCount }})</a>@endif
</nav>
<p class="muted">Όλο το μητρώο και σε <a href="register.csv">register.csv</a> (ανοίγει με Excel / LibreOffice).
    Πώς ελέγχεται ότι το αρχείο είναι ακέραιο: <a href="README.txt">README.txt</a>.</p>

<script src="assets/register.js"></script>
<script src="assets/search.js"></script>
@endsection
