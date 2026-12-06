{{-- R6p: the e-mail to the administrators after each daily backup (App\Services\Backups\BackupNotifier) --}}
@php $size = fn ($b) => \App\Support\FileBadge::size((int) $b); @endphp
<!DOCTYPE html>
<html lang="el">
<head><meta charset="utf-8"><title>Αντίγραφο ασφαλείας</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #212529;">
    @if ($office !== '')<p style="color:#6c757d; margin:0 0 8px;">{{ $office }} — Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ</p>@endif
    @if ($failed)
        <p style="font-size:16px; color:#b02a37;"><strong>Το ημερήσιο αντίγραφο ασφαλείας δεν ολοκληρώθηκε σωστά.</strong></p>
    @else
        <p style="font-size:16px; color:#146c43;"><strong>Το ημερήσιο αντίγραφο ασφαλείας ολοκληρώθηκε.</strong></p>
    @endif
    <table cellpadding="6" cellspacing="0" style="border-collapse:collapse; border:1px solid #dee2e6;">
        <tr style="background:#f8f9fa; text-align:left;">
            <th>Ημέρα</th><th>Αποτέλεσμα</th><th>Πρωτόκολλα</th><th>Συνημμένα</th><th>Αρχείο</th>
        </tr>
        @foreach ($runs as $r)
            <tr style="border-top:1px solid #dee2e6; vertical-align:top;">
                <td>{{ $r->day->format('d/m/Y') }}<br><small style="color:#6c757d;">έως {{ $r->window_to->format('H:i') }}@if ($r->kind === 'catch-up'), καθυστερημένο @elseif ($r->kind === 'manual'), χειροκίνητο @endif</small></td>
                <td>
                    @if ($r->status === \App\Models\DailyBackup::OK)
                        <span style="color:#146c43;">Ολοκληρώθηκε</span>
                    @else
                        <strong style="color:#b02a37;">ΣΦΑΛΜΑ</strong>
                    @endif
                    @if ($r->error)<br><span style="color:#b02a37; white-space:pre-line;">{{ $r->error }}</span>@endif
                </td>
                <td>{{ $r->protocols_new }} νέα, {{ $r->protocols_changed }} με αλλαγές@if ($r->protocols_deleted), {{ $r->protocols_deleted }} διαγραμμένα @endif</td>
                <td>{{ $r->attachments }} ({{ $size($r->attachments_bytes) }})@if ($r->missing_files)<br><span style="color:#b02a37;">{{ $r->missing_files }} λείπουν από τον διακομιστή</span>@endif</td>
                <td>
                    @if ($r->archive)
                        {{ $r->archive }} ({{ $size($r->size) }})@if ($r->with_database), με τη βάση δεδομένων @endif
                        <br><small style="color:#6c757d;">{{ $r->directory }}</small>
                    @else
                        —
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
    <p style="color:#6c757d;">Τα αντίγραφα φαίνονται στη Διαχείριση → Αντίγραφα ασφαλείας. Οι ρυθμίσεις τους: Ρυθμίσεις → Αντίγραφα ασφαλείας.</p>
</body>
</html>
