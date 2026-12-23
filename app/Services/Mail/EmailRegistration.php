<?php

namespace App\Services\Mail;

use App\Models\Config;
use App\Models\User;
use App\Services\Protocols\ProtocolWriter;
use App\Services\Protocols\SaveResult;
use App\Services\Senders\SenderNames;
use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * R5c: registering an inbox e-mail as an incoming protocol (was ProtocolController::storeFromEmail).
 *
 * Saving goes through ProtocolWriter like every other protocol (cleaning, who may change what, validation, numbering,
 * assignments, stamp, receipt). What is particular to e-mails:
 *  - the e-mail itself is stored with the protocol, as received (.eml) or as a page (.html), setting saveEmailAs;
 *  - the attachments the user kept ticked are stored too, under the chosen Φάκελος, which is then required;
 *  - all or nothing (R5a): if one file can't be stored, nothing is kept and the e-mail stays in the inbox;
 *  - once registered, the e-mail moves to the "registered" folder of the mailbox (inProtocol). If that move fails the
 *    protocol stays (it is registered) and the user is told not to register the e-mail again.
 */
final class EmailRegistration
{
    public function __construct(private ProtocolWriter $writer) {}

    /**
     * @param array<string, mixed> $input the form's fields (ProtocolWriter names; assignments as ["d14", "e10"])
     * @param list<string> $keys attachment keys to store (MailContent::summary)
     * @param string|null $receiptTo send the receipt ("απόδειξη παραλαβής") to this address
     * @param InboxTicket|null $ticket R5zk: registered without the mail server ($mailbox null): the scheduler moves it later
     * @param \Closure(SaveResult): void|null $saved called once the protocol is saved, before the e-mail is moved (Z33)
     *
     * @throws ValidationException fields the user can fix (keys as in the form)
     * @throws \App\Services\Protocols\AttachmentsNotSaved nothing was registered
     * @throws \Illuminate\Auth\Access\AuthorizationException the user may not register protocols
     */
    public function register(User $user, string $raw, array $input, array $keys, ?string $receiptTo, ?Mailbox $mailbox = null, ?int $uid = null, ?\Closure $saved = null, ?InboxTicket $ticket = null): SaveResult
    {
        $mail = MailParser::parse($raw);
        $date = MailContent::date($mail);
        self::checkFolder($input, $keys);

        $files = [$this->copyOfEmail($raw, $mail, $date)];
        $missing = 0;
        foreach (array_values(array_unique($keys)) as $key) {
            $part = MailContent::attachment($mail, (string) $key);
            if ($part === null) {
                $missing++;
                continue;
            }
            // the key in the stored name keeps two attachments with the same name apart (as before)
            $files[] = ['content' => $part['content'], 'name' => $part['name'], 'mime' => $part['mime'], 'prefix' => $key.'_', 'from_email' => true];
        }

        // review of R5c: the number is given on save, dated today, in the year in use, whoever registers (also users who
        // may choose the number or the date in the protocol form: the inbox has neither field)
        $input['etos'] = (int) (Config::getConfigValueOf('yearInUse') ?: Carbon::now()->year);
        $input['protocoldate'] = Carbon::today()->format('d/m/Y');
        $input['protocolnum'] = '';
        $input['paratiriseis'] = trim((string) ($input['paratiriseis'] ?? '')) !== '' ? $input['paratiriseis'] : 'παρελήφθη με email';
        $input['reply_to_email'] = $receiptTo;
        $input['email_date'] = ($date ?? new \DateTimeImmutable())->setTimezone(self::zone())->format('d/m/Y H:i:s');

        $result = $this->writer->create($user, $input, $files, allOrNothing: true, ticket: $ticket);
        // X01: the protocol's own «created» entry says what was saved; this one says it came from the inbox
        \App\Services\Audit\AuditLog::protocol('email_registered', $result->protocol, ['attachments' => $result->attachmentsAdded], $user);

        if ($missing) {
            $result->warnings[] = "Δεν βρέθηκαν $missing από τα συνημμένα του email: επισυνάψτε τα στο πρωτόκολλο από τον δίσκο σας.";
        }
        if ($saved !== null) {
            // Z33 (C18): the inbox records «registered» now, not after the move: a request killed while the mail server
            // is slow to move it (nginx 180 s, PHP-FPM 200 s) left a protocol, the e-mail in the inbox and no record
            try {
                $saved($result);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        if ($mailbox !== null && $uid !== null) {
            try {
                $mailbox->move($uid, MailFolders::registered());
                $result->emailMoved = true;
            } catch (\Throwable $e) {
                report($e);
                $result->warnings[] = 'Το email δεν μεταφέρθηκε στον φάκελο των πρωτοκολλημένων και παραμένει στα εισερχόμενα: '
                    .'το πρωτόκολλο έχει ήδη καταχωριστεί, μην το καταχωρίσετε ξανά.';
            }
        }

        return $result;
    }

    /**
     * The folder: R5s (owner, 2026-11-25): every e-mail registered from the inbox needs one, with or without attachments
     * (before: only with ticked attachments, or with the setting alwaysShowFakelosInViewEmails, now gone; an e-mail
     * without attachments could be registered with no folder). The protocol form keeps «— Χωρίς φάκελο» for protocols
     * on hold. Public so the page can say it before anything else (R5d).
     *
     * @throws ValidationException
     */
    public static function checkFolder(array $input, array $keys): void
    {
        if (trim((string) ($input['fakelos'] ?? '')) !== '') {
            return;
        }
        throw ValidationException::withMessages(['fakelos' => $keys !== []
            ? 'Για να καταχωρίσετε email με συνημμένα αρχεία επιλέξτε Φάκελο.'
            : 'Για να καταχωρίσετε ένα email επιλέξτε Φάκελο.']);
    }

    /** The e-mail itself, stored with the protocol: as received (.eml), or as a page (.html) when saveEmailAs is empty. */
    private function copyOfEmail(string $raw, \ZBateson\MailMimeParser\Message $mail, ?\DateTimeImmutable $date): array
    {
        // Z33 (C16): in the application's time zone, as email_date and the incoming number / date: the list shows this
        // name as the e-mail's date and time (EmailFile::label), and a Date in UTC gave the sender's clock
        $stamp = ($date ?? new \DateTimeImmutable())->setTimezone(self::zone())->format('Ymd_His');
        $as = (string) Config::getConfigValueOf('saveEmailAs');
        $row = $as !== ''
            ? ['content' => $raw, 'name' => "email_$stamp.$as", 'mime' => 'message/rfc822']
            // R5b review: the whole text, a winmail.dat's when the e-mail itself has none
            : ['content' => view('viewEmail', ['mailMessage' => $mail, 'bodyText' => MailContent::text($mail)])->render(),
                'name' => "email_$stamp.html", 'mime' => 'text/html'];

        // never stamped; without a folder it goes to arxeio/emails (as before)
        return $row + ['stamp' => false, 'dir' => 'arxeio/emails', 'from_email' => true];
    }

    /** The application's time zone (APP_TIMEZONE; R6m: was the configs key timeZone), for the dates shown and filled in. */
    public static function zone(): \DateTimeZone
    {
        try {
            return new \DateTimeZone((string) config('app.timezone'));
        } catch (\Throwable) {
            return new \DateTimeZone('Europe/Athens');
        }
    }

    /**
     * The form of a message as the inbox fills it in (the old inbox's defaults): subject, the time and date it was sent
     * as Αριθ./Ημνία εισερχομένου, the sender as Αρχή έκδοσης (FR03: a listed sender with its designated name), the user as Παραλήπτης, the start of the text as Περίληψη.
     *
     * @return array<string, mixed>
     */
    public static function defaults(array $summary, User $user, ?string $keep = null): array
    {
        $date = $summary['date'] ? (new \DateTimeImmutable($summary['date']))->setTimezone(self::zone()) : null;

        return [
            'fakelos' => '',
            'thema' => $summary['subject'],
            // the e-mail's time, on purpose (owner, 2026-11-20): when its attachment has no protocol number of the sender
            // the time stands in for it; when it has one, the user types that number over it. Keep it.
            'in_num' => $date?->format('H:i:s') ?? '',
            'in_date' => $date?->format('d/m/Y') ?? Carbon::today()->format('d/m/Y'),
            'in_topos_ekdosis' => '',
            'in_arxi_ekdosis' => app(SenderNames::class)->sender(MailContent::sender($summary)),   // FR03: a listed sender's designated name
            'in_paraliptis' => (string) $user->name,
            // R5o (owner, 2026-11-23): some e-mails in the inbox are outgoing documents: the Εξερχόμενο fields, empty
            'out_to' => '',
            'out_date' => '',
            'out_perilipsi' => '',
            'diekp_date' => '',
            'in_perilipsi' => \App\Support\Mail\SummaryText::of($summary),   // R5zu: up to 1,000 characters (was 250)
            'sxetiko' => '',   // R5zt
            'keywords' => '',
            'keep' => (string) $keep,
            'diekp_eos' => '',
            'reply_to_email' => $summary['reply_to'] ?: ($summary['from_email'] ?? ''),
            'files' => array_fill_keys(array_column($summary['attachments'], 'key'), true),
            'handle' => [],
            'inform' => [],
        ];
    }
}
