{{-- R6y (owner, 2026-12-04): the page every user sees while the application is closed (`artisan down`: a restore of a
     full backup, ops.sh restore / import-old / export-old, an update). The standalone error layout: no database, no
     session. The application's own `--refresh` reloads it by itself when a restore closes it. --}}
@extends('errors.layout')
@section('title', 'Συντήρηση')
@section('content')
    <h1 id="maintenance-title">Αυτή τη στιγμή η εφαρμογή δεν είναι διαθέσιμη. Εκτελούνται εργασίες συντήρησης.</h1>
    <p class="muted">Δοκιμάστε ξανά σε λίγα λεπτά. Ό,τι είχε αποθηκευτεί παραμένει αποθηκευμένο.</p>
@endsection
