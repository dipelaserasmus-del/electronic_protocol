{{-- AR01c: the e-mail to every active administrator about a year detached to the archive ΑΡΙΑΔΝΗ
     (App\Services\Backups\BackupNotifier::sendDetached()) --}}
<!DOCTYPE html>
<html lang="el">
<head><meta charset="utf-8"><title>{{ $title }}</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #212529;">
    @if ($office !== '')<p style="color:#6c757d; margin:0 0 8px;">{{ $office }} — Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ</p>@endif
    <p style="font-size:16px; color:{{ $failed ? '#b02a37' : '#212529' }};"><strong>{{ $title }}</strong></p>
    @foreach ($lines as $line)
        <p style="white-space:pre-line;">{{ $line }}</p>
    @endforeach
    @if ($ariadne)<p>Το έτος στην ΑΡΙΑΔΝΗ: <a href="{{ $ariadne }}">{{ $ariadne }}</a></p>@endif
    <p style="color:#6c757d;">Τα παλαιά έτη φαίνονται στη Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ).</p>
</body>
</html>
