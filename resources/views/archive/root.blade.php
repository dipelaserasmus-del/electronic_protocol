{{-- AR01a: the archive folder's own index.html: its years (written again after each package) --}}
<!DOCTYPE html>
<html lang="el">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Αρχείο πρωτοκόλλου — παλαιά έτη</title>
<style>
body { font-family: system-ui, "Segoe UI", Arial, sans-serif; margin: 2rem; color: #222; }
table { border-collapse: collapse; } th, td { border-bottom: 1px solid #ddd; padding: .4rem .8rem; text-align: left; }
th { background: #f3f5f8; } .muted { color: #666; }
</style>
</head>
<body>
<h1>{{ $organization ?: 'Αρχείο πρωτοκόλλου' }}: παλαιά έτη</h1>
<p class="muted">Μόνο για ανάγνωση. Κάθε έτος ανοίγει χωρίς εφαρμογή, από τον δίσκο.</p>
<table>
    <thead><tr><th>Έτος</th><th>Πρωτόκολλα</th><th>Αρχεία</th><th>Γράφτηκε</th></tr></thead>
    <tbody>
    @foreach ($years as $y => $m)
        <tr>
            <td><a href="{{ $y }}/index.html">{{ $y }}</a></td>
            <td>{{ number_format($m['counts']['protocols'], 0, ',', '.') }}</td>
            <td>{{ number_format($m['counts']['files'], 0, ',', '.') }} ({{ number_format($m['counts']['bytes'] / 1073741824, 1, ',', '.') }} GB)</td>
            <td>{{ substr($m['created_at'], 0, 10) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="muted">Γράφτηκε από «{{ $application }}».</p>
</body>
</html>
