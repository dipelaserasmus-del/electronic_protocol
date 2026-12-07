{{-- R6q: the e-mail to the administrators after a full backup, or after a check of one that found damage
     (App\Services\Backups\BackupNotifier::sendFull()) --}}
@php $size = fn ($n) => \App\Support\FileBadge::size((int) $n); @endphp
<!DOCTYPE html>
<html lang="el">
<head><meta charset="utf-8"><title>Πλήρες αντίγραφο ασφαλείας</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #212529;">
    @if ($office !== '')<p style="color:#6c757d; margin:0 0 8px;">{{ $office }} — Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ</p>@endif
    @if ($verified)
        <p style="font-size:16px; color:#b02a37;"><strong>Ο έλεγχος του πλήρους αντιγράφου ασφαλείας της {{ $b->requested_at->format('d/m/Y H:i') }} βρήκε προβλήματα.</strong></p>
        <p style="color:#b02a37; white-space:pre-line;">{{ $b->verify_error }}</p>
        <p>Αυτό το αντίγραφο δεν είναι ασφαλές για επαναφορά. Κάντε ένα νέο πλήρες αντίγραφο και ελέγξτε τον δίσκο όπου φυλάσσονται.</p>
    @elseif ($failed)
        <p style="font-size:16px; color:#b02a37;"><strong>Το πλήρες αντίγραφο ασφαλείας της {{ $b->requested_at->format('d/m/Y H:i') }} δεν ολοκληρώθηκε.</strong></p>
        <p style="color:#b02a37; white-space:pre-line;">{{ $b->error }}</p>
    @else
        <p style="font-size:16px; color:#146c43;"><strong>Το πλήρες αντίγραφο ασφαλείας ολοκληρώθηκε.</strong></p>
        <table cellpadding="6" cellspacing="0" style="border-collapse:collapse; border:1px solid #dee2e6;">
            <tr><th style="text-align:left; background:#f8f9fa;">Πρωτόκολλα</th><td>{{ $b->protocols }}@if ($b->years) (έτη {{ $b->years }})@endif</td></tr>
            <tr><th style="text-align:left; background:#f8f9fa;">Αρχεία</th><td>{{ $b->files }} ({{ $size($b->files_bytes) }}), νέα σε αυτό {{ $b->new_files }} ({{ $size($b->new_bytes) }})</td></tr>
            <tr><th style="text-align:left; background:#f8f9fa;">Βάση δεδομένων</th><td>{{ $size($b->database_bytes) }}</td></tr>
            <tr><th style="text-align:left; background:#f8f9fa;">Φάκελος</th><td>{{ $b->folder() }}</td></tr>
            <tr><th style="text-align:left; background:#f8f9fa;">Χώρος όλων των αντιγράφων</th><td>{{ $size($b->store_bytes) }}</td></tr>
        </table>
    @endif
    @foreach (\App\Services\Archive\DetachedYears::backupLines() as $line)
        {{-- AR01c: the years detached to ΑΡΙΑΔΝΗ, as the backups page says them --}}
        <p class="detached-years">{{ $line }}</p>
    @endforeach
    <p style="color:#6c757d;">Το αρχείο .env (κωδικοί) δεν περιλαμβάνεται στα αντίγραφα. Τα αντίγραφα φαίνονται στη Διαχείριση → Αντίγραφα ασφαλείας.</p>
</body>
</html>
