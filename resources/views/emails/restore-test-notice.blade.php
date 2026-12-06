{{-- R6v: the announcement of the monthly test restore (App\Services\Backups\BackupNotifier::sendRestoreTestNotice()) --}}
<!DOCTYPE html>
<html lang="el">
<head><meta charset="utf-8"><title>Δοκιμαστική επαναφορά</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #212529;">
    @if ($office !== '')<p style="color:#6c757d; margin:0 0 8px;">{{ $office }} — Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ</p>@endif
    <p style="font-size:16px;"><strong>Την Κυριακή {{ $at->format('d/m/Y') }} στις {{ $at->format('H:i') }} γίνεται η μηνιαία
        δοκιμαστική επαναφορά.</strong></p>
    <p>Το νεότερο πλήρες αντίγραφο φορτώνεται σε μια χωριστή βάση δοκιμής και ελέγχεται· η εφαρμογή δεν αλλάζει και οι χρήστες
        δεν επηρεάζονται. <strong>Ο διακομιστής πρέπει να είναι ανοιχτός</strong> εκείνη την ώρα· αν είναι κλειστός, η δοκιμή
        γίνεται την επόμενη μέρα που θα είναι ανοιχτός, στις {{ $at->format('H:i') }}.</p>
    <p style="color:#6c757d;">Διαχείριση → Αντίγραφα ασφαλείας.</p>
</body>
</html>
