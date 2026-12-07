{{-- R6v: the e-mail to the administrators after a test restore (App\Services\Backups\BackupNotifier::sendRestoreTest()) --}}
<!DOCTYPE html>
<html lang="el">
<head><meta charset="utf-8"><title>Δοκιμαστική επαναφορά</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #212529;">
    @if ($office !== '')<p style="color:#6c757d; margin:0 0 8px;">{{ $office }} — Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ</p>@endif
    @php $r = $t->results ?? []; @endphp
    @if (! $failed)
        <p style="font-size:16px; color:#146c43;"><strong>Η δοκιμαστική επαναφορά του αντιγράφου {{ $t->backup_name }} πέτυχε.</strong></p>
        <p>Το αντίγραφο φορτώθηκε σε μια χωριστή βάση δοκιμής (όχι στην εφαρμογή) και ενημερώθηκε στην τρέχουσα έκδοση:
            {{ $r['counts']['protocols'] ?? 0 }} πρωτόκολλα, {{ $r['counts']['attachments'] ?? 0 }} συνημμένα,
            {{ $r['counts']['users'] ?? 0 }} χρήστες, {{ $r['files'] ?? 0 }} αρχεία ελεγμένα.
            @if (($r['counts_compared'] ?? true) === false)
                Οι αριθμοί δεν συγκρίθηκαν με του αντιγράφου, γιατί άλλαζαν όσο γινόταν (εργάζονταν χρήστες)· τα αρχεία και η
                βάση ελέγχθηκαν κανονικά.
            @else
                Συμφωνούν με ό,τι κατέγραψε το αντίγραφο όταν φτιάχτηκε.
            @endif
            Η εφαρμογή δεν άλλαξε σε τίποτα.</p>
    @else
        <p style="font-size:16px; color:#b02a37;"><strong>Η δοκιμαστική επαναφορά {{ $t->backup_name ? 'του αντιγράφου '.$t->backup_name : '' }} απέτυχε.</strong></p>
        <p style="color:#b02a37; white-space:pre-line;">{{ $t->error }}</p>
        <p>Η εφαρμογή δεν άλλαξε σε τίποτα (η δοκιμή γίνεται σε χωριστή βάση). Το αντίγραφο όμως μπορεί να μην επαναφέρεται:
            κάντε ένα νέο πλήρες αντίγραφο και δοκιμάστε ξανά («Δοκιμαστική επαναφορά τώρα»)· αν αποτύχει πάλι, ενημερώστε τον
            υπεύθυνο του διακομιστή.</p>
    @endif
    @if (($r['detached_attachments'] ?? 0) > 0 || ($r['released_files'] ?? 0) > 0)
        {{-- AR01c --}}
        <p>Του αποσπασμένου έτους (στην ΑΡΙΑΔΝΗ): {{ $r['detached_attachments'] ?? 0 }} συνημμένα, {{ $r['released_files'] ?? 0 }} αρχεία που τα αντίγραφα δεν κρατούν πια·
            η αφαίρεσή του στη βάση δοκιμής: {{ ($r['purge_check'] ?? '') === 'ok' ? 'εντάξει' : 'απέτυχε' }}.</p>
    @endif
    @if (($r['attachments_without_file'] ?? 0) > 0)
        <p style="color:#664d03;">{{ $r['attachments_without_file'] }} συνημμένα δεν είχαν αρχείο ήδη στην εφαρμογή τη στιγμή του
            αντιγράφου (π.χ. {{ implode(', ', $r['attachments_without_file_examples'] ?? []) }}).</p>
    @endif
    <p style="color:#6c757d;">Διαχείριση → Αντίγραφα ασφαλείας.</p>
</body>
</html>
