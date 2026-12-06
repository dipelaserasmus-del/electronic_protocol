{{-- R6s: the e-mail to the administrators after a restore of a full backup (App\Services\Backups\BackupNotifier::sendRestore()) --}}
<!DOCTYPE html>
<html lang="el">
<head><meta charset="utf-8"><title>Επαναφορά αντιγράφου ασφαλείας</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #212529;">
    @if ($office !== '')<p style="color:#6c757d; margin:0 0 8px;">{{ $office }} — Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ</p>@endif
    @if ($r->status === \App\Models\FullRestore::OK)
        <p style="font-size:16px; color:#146c43;"><strong>Έγινε επαναφορά του πλήρους αντιγράφου {{ $r->backup_name }}.</strong></p>
        <p>Η εφαρμογή είναι ξανά ανοιχτή, με τα πρωτόκολλα, τους χρήστες και τα αρχεία της στιγμής εκείνου του αντιγράφου. Όσα
            καταχωρίστηκαν μετά από αυτό δεν υπάρχουν πια στην εφαρμογή· βρίσκονται στο αντίγραφο «πριν από επαναφορά» της λίστας.
            Όλοι οι χρήστες συνδέονται ξανά.</p>
    @elseif ($r->status === \App\Models\FullRestore::ROLLED_BACK)
        <p style="font-size:16px; color:#b02a37;"><strong>Η επαναφορά του αντιγράφου {{ $r->backup_name }} απέτυχε· η εφαρμογή γύρισε όπως ήταν πριν.</strong></p>
        <p style="color:#b02a37; white-space:pre-line;">{{ $r->error }}</p>
    @else
        <p style="font-size:16px; color:#b02a37;"><strong>Η επαναφορά του αντιγράφου {{ $r->backup_name }} απέτυχε.</strong></p>
        <p style="color:#b02a37; white-space:pre-line;">{{ $r->error }}</p>
    @endif
    <p style="color:#6c757d;">Διαχείριση → Αντίγραφα ασφαλείας.</p>
</body>
</html>
