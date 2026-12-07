{{-- AR01a: the pages of a year package (docs/ARCHIVE-PACKAGE.md): plain HTML, read from the disk with no server, no
     internet; $base is the way back to the package's top ('' or '../'). --}}
<!DOCTYPE html>
<html lang="el">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="generator" content="{{ $application }}">
<title>@yield('title') — Αρχείο πρωτοκόλλου {{ $year }}</title>
<link rel="stylesheet" href="{{ $base }}assets/style.css">
</head>
<body>
<header class="top">
    <div class="org">{{ $organization ?: 'Αρχείο πρωτοκόλλου' }}</div>
    <div class="what">Αρχείο πρωτοκόλλου {{ $year }} — μόνο για ανάγνωση</div>
    <nav class="no-print"><a href="{{ $base }}index.html">Αναζήτηση στο {{ $year }}</a> · <a href="{{ $base }}../index.html">Όλα τα έτη</a></nav>
</header>
<main>
@yield('content')
</main>
<footer class="no-print">Γράφτηκε από «{{ $application }}». Ανοίγει χωρίς εφαρμογή, από τον δίσκο.</footer>
</body>
</html>
