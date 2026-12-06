{{-- R6r: the e-mail to the administrators after a year archive (App\Services\Backups\BackupNotifier::sendYear()) --}}
@php $size = fn ($n) => \App\Support\FileBadge::size((int) $n); @endphp
<!DOCTYPE html>
<html lang="el">
<head><meta charset="utf-8"><title>Αρχείο έτους</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #212529;">
    @if ($office !== '')<p style="color:#6c757d; margin:0 0 8px;">{{ $office }} — Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ</p>@endif
    @if ($failed)
        <p style="font-size:16px; color:#b02a37;"><strong>Το αρχείο του έτους {{ $a->year }} δεν δημιουργήθηκε.</strong></p>
        <p style="color:#b02a37; white-space:pre-line;">{{ $a->error }}</p>
        <p>Θα δοκιμαστεί ξανά μετά το επόμενο προγραμματισμένο πλήρες αντίγραφο.</p>
    @else
        <p style="font-size:16px; color:#146c43;"><strong>Το αρχείο του έτους {{ $a->year }} δημιουργήθηκε.</strong></p>
        <p>{{ $a->protocols }} πρωτόκολλα, {{ $a->files }} αρχεία, {{ $size($a->size) }}: <code>{{ $a->directory }}/{{ $a->file }}</code>.</p>
        <p>Αντιγράψτε το και σε έναν δίσκο που φυλάσσεται χωριστά· δεν διαγράφεται από μόνο του.</p>
    @endif
    <p style="color:#6c757d;">Τα αρχεία ετών φαίνονται στη Διαχείριση → Αντίγραφα ασφαλείας.</p>
</body>
</html>
