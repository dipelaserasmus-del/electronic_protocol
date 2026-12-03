{{--
    R7a (owner, 2026-12-03): the receipt e-mail (App\Services\Protocols\ReceiptMail), laid out as the printable receipt
    (receipt.blade.php, R2v). Mail programs keep little CSS: tables, inline styles, no grid / flex, no web fonts.
    $stamp: ['src' => 'cid:…', 'width' => px] or null (no stamp set up: the place stays empty, as on paper).
    $emaildate: set for an e-mail registered from the inbox.
--}}
@php
    $inDate = $protocol->dateOf('in_date')?->format('d/m/Y');
    $incoming = trim(($protocol->in_num ?? '').($protocol->in_num && $inDate ? ' / ' : '').($inDate ?? ''));
    $rows = array_filter([
        'Αρχή έκδοσης' => trim((string) $protocol->in_arxi_ekdosis),
        'Αρ./Ημ. εισερχομένου' => $incoming,
        'Τόπος έκδοσης' => trim((string) $protocol->in_topos_ekdosis),
        'Φάκελος' => trim((string) $protocol->fakelos),
    ], fn ($v) => $v !== '');
    $receiver = trim((string) $protocol->in_paraliptis);
    $font = "font-family:Arial,'Helvetica Neue',Helvetica,sans-serif;";
    $title = $emaildate === null ? 'Βεβαίωση καταχώρισης στο Ηλεκτρονικό Πρωτόκολλο' : 'Βεβαίωση καταχώρισης ηλεκτρονικού μηνύματος';
@endphp
<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $title }}</title>
</head>
<body style="margin:0; padding:0; background:#eef2f6; {{ $font }}">
<div style="display:none; max-height:0; overflow:hidden;">Αρ. πρωτοκόλλου {{ $protocol->protocolnum }}/{{ $protocol->etos }} — {{ $protocol->dateOf('protocoldate')?->format('d/m/Y') }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef2f6;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:600px; background:#ffffff; border:1px solid #d5dbe1; border-radius:8px; border-collapse:separate; overflow:hidden;">
                {{-- header --}}
                <tr>
                    <td style="background:#12324f; padding:20px 28px; border-radius:8px 8px 0 0;">
                        <div style="{{ $font }} font-size:18px; font-weight:bold; color:#ffffff; line-height:1.3;">{{ $office }}</div>
                        <div style="{{ $font }} font-size:12px; color:#b9cde0; letter-spacing:.08em; text-transform:uppercase; margin-top:4px;">Ηλεκτρονικό Πρωτόκολλο</div>
                    </td>
                </tr>
                {{-- title and lead --}}
                <tr>
                    <td style="padding:26px 28px 6px;">
                        <h1 style="{{ $font }} margin:0 0 10px; font-size:19px; line-height:1.35; color:#12324f;">{{ $title }}</h1>
                        <p style="{{ $font }} margin:0; font-size:14px; line-height:1.55; color:#333333;">
                            @if ($emaildate === null)
                                Σας ενημερώνουμε ότι η υποβολή σας καταχωρίστηκε στο Ηλεκτρονικό Πρωτόκολλο με τα παρακάτω στοιχεία.
                            @else
                                Σας ενημερώνουμε ότι το ηλεκτρονικό μήνυμα που μας στείλατε στις {{ $emaildate }} καταχωρίστηκε στο Ηλεκτρονικό Πρωτόκολλο με τα παρακάτω στοιχεία.
                            @endif
                        </p>
                    </td>
                </tr>
                {{-- number and date --}}
                <tr>
                    <td style="padding:18px 28px 8px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:2px solid #1f4e79; border-radius:6px; border-collapse:separate;">
                            <tr>
                                <td width="50%" align="center" style="background:#e8eef5; padding:14px 10px; border-radius:4px 0 0 4px;">
                                    <div style="{{ $font }} font-size:11px; color:#5b6773; letter-spacing:.06em; text-transform:uppercase;">Αριθμός πρωτοκόλλου</div>
                                    <div style="{{ $font }} font-size:26px; font-weight:bold; color:#12324f; margin-top:4px;">{{ $protocol->protocolnum }}/{{ $protocol->etos }}</div>
                                </td>
                                <td width="50%" align="center" style="padding:14px 10px; border-left:1px solid #9aa5b1;">
                                    <div style="{{ $font }} font-size:11px; color:#5b6773; letter-spacing:.06em; text-transform:uppercase;">Ημερομηνία παραλαβής</div>
                                    <div style="{{ $font }} font-size:26px; font-weight:bold; color:#12324f; margin-top:4px;">{{ $protocol->dateOf('protocoldate')?->format('d/m/Y') }}</div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                {{-- details --}}
                <tr>
                    <td style="padding:14px 28px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
                            <tr>
                                <td width="34%" valign="top" style="{{ $font }} padding:10px 10px 10px 0; border-top:1px solid #d5dbe1; border-bottom:1px solid #d5dbe1; font-size:13px; color:#5b6773; font-weight:bold;">Θέμα</td>
                                <td valign="top" style="{{ $font }} padding:10px 0; border-top:1px solid #d5dbe1; border-bottom:1px solid #d5dbe1; font-size:14px; color:#111111; font-weight:bold; word-break:break-word;">{{ $protocol->thema }}</td>
                            </tr>
                            @foreach ($rows as $label => $value)
                                <tr>
                                    <td width="34%" valign="top" style="{{ $font }} padding:10px 10px 10px 0; border-bottom:1px solid #d5dbe1; font-size:13px; color:#5b6773; font-weight:bold;">{{ $label }}</td>
                                    <td valign="top" style="{{ $font }} padding:10px 0; border-bottom:1px solid #d5dbe1; font-size:14px; color:#111111; word-break:break-word;">{{ $value }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </td>
                </tr>
                {{-- receiver and stamp --}}
                <tr>
                    <td style="padding:28px 28px 26px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td width="50%" valign="bottom" align="center" style="padding-right:14px;">
                                    <div style="{{ $font }} font-size:15px; color:#111111; min-height:20px; padding-bottom:6px;">{{ $receiver }}</div>
                                    <div style="{{ $font }} border-top:1px solid #555555; padding-top:6px; font-size:12px; color:#333333;">Ο/Η παραλαβών/ούσα</div>
                                </td>
                                <td width="50%" valign="bottom" align="center" style="padding-left:14px;">
                                    @if ($stamp)
                                        <img src="{{ $stamp['src'] }}" width="{{ $stamp['width'] }}" alt="Σφραγίδα: {{ $protocol->protocolnum }} / {{ $protocol->dateOf('protocoldate')?->format('d/m/Y') }}" style="display:block; margin:0 auto; width:{{ $stamp['width'] }}px; max-width:100%; height:auto; border:0;">
                                    @else
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px dashed #9aa5b1; border-radius:6px; border-collapse:separate;">
                                            <tr><td height="96" align="center" valign="bottom" style="{{ $font }} padding-bottom:8px; font-size:11px; color:#8795a3;">Σφραγίδα</td></tr>
                                        </table>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                {{-- footer --}}
                <tr>
                    <td style="background:#f6f8fa; border-top:1px solid #e1e6eb; padding:14px 28px; border-radius:0 0 8px 8px;">
                        <div style="{{ $font }} font-size:12px; line-height:1.5; color:#6b7785;">
                            Αποστολή: {{ now()->format('d/m/Y H:i') }}@if ($sender) · {{ $sender }}@endif<br>
                            Αυτόματο μήνυμα του Ηλεκτρονικού Πρωτοκόλλου{{ $office !== '' ? ' — '.$office : '' }}.
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
