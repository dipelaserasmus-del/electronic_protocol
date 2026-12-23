<?php

namespace App\Services\Forwarding;

use App\Models\Config;
use App\Models\Forward;
use App\Models\ForwardRecipient;
use App\Services\Mail\MailboxConnector;
use App\Services\Mail\MailFolders;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Address;

/**
 * FR04 (owner, 2026-12-22): a forwarded e-mail also in the account's sent folder, as mail programs do (sch.gr keeps none by itself): one,
 * however many messages it was sent in, with all who got it under «Bcc». After the send and apart from it: a failure here never sends the
 * e-mail again. It is looked for by its Message-ID first, so an answer that was lost gives no second copy.
 */
final class SentCopies
{
    /** The folder's name; empty: looked for (find()) */
    public const SETTING = 'forwardSentFolder';

    /** Minutes to the next try; after the last one it is given up, and shown */
    public const RETRY = [2, 5, 15, 60, 180, 360, 720];

    private const NAMES = ['sent', 'sent items', 'sent messages', 'sent mail', 'απεσταλμένα'];

    public function __construct(private MailboxConnector $connector) {}

    public function run(float $until): void
    {
        $due = Forward::where('copy', Forward::COPY_PENDING)->where(fn ($q) => $q->whereNull('copy_next_at')->orWhere('copy_next_at', '<=', now()))->orderBy('id')->limit(20)->get();
        foreach ($due as $forward) {
            if (microtime(true) > $until) {
                return;
            }
            try {
                $this->put($forward);
                $forward->update(['copy' => Forward::COPY_DONE, 'copy_error' => null]);
            } catch (\Throwable $e) {
                $tries = $forward->copy_tries + 1;
                $last = $tries > count(self::RETRY);
                $forward->update(['copy' => $last ? Forward::COPY_FAILED : Forward::COPY_PENDING, 'copy_tries' => $tries, 'copy_error' => mb_substr($e->getMessage(), 0, 500),
                    'copy_next_at' => $last ? null : now()->addMinutes(self::RETRY[$tries - 1])]);
                Log::warning("forwards:send: forward {$forward->id} was sent, but not copied into the sent folder".($last ? '; given up' : ', tried again later').': '.$e->getMessage());
                if (! $last) {
                    return;   // the others would wait for the same server
                }
            }
            Outbox::letGo($forward);
        }
    }

    private function put(Forward $forward): void
    {
        $account = self::account();
        if ($account === '') {
            throw new \RuntimeException('Δεν έχει οριστεί λογαριασμός e-mail.');
        }
        $raw = Storage::disk('local')->get($forward->path());
        if ($raw === null) {
            throw new \RuntimeException('Η εφαρμογή δεν έχει πια το e-mail.');
        }
        $mailbox = $this->connector->open($account, $this->folder($account));
        if ($mailbox->findByMessageId(ForwardMessage::messageId($forward->token)) !== []) {
            return;   // put there before: only the answer was lost
        }
        $email = ForwardMessage::of($forward, $raw);
        $sent = $forward->recipients()->where('status', ForwardRecipient::SENT)->orderBy('id')->get();
        if ($forward->total > 1) {
            $email->bcc(...$sent->map(fn (ForwardRecipient $r) => new Address($r->address, (string) $r->name))->all());
        }
        $email->date($sent->first()->sent_at ?? now());
        $mailbox->append(self::source($email));
    }

    /** toString() leaves «Bcc» out, as it must for what is sent */
    private static function source(\Symfony\Component\Mime\Email $email): string
    {
        $bcc = $email->getHeaders()->get('Bcc')?->toString();

        return ($bcc === null ? '' : $bcc."\r\n").$email->toString();
    }

    /** The account that sends, among those the application can read; else the inbox's */
    private static function account(): string
    {
        $user = mb_strtolower((string) config('mail.mailers.'.config('mail.default').'.username'));
        foreach ((array) config('imap.accounts', []) as $name => $account) {
            if ($user !== '' && mb_strtolower((string) ($account['username'] ?? '')) === $user) {
                return (string) $name;
            }
        }

        return (string) Config::getConfigValueOf('defaultImapEmail');
    }

    private function folder(string $account): string
    {
        $named = trim((string) Config::getConfigValueOf(self::SETTING));

        return $named !== '' ? $named : Cache::remember('sent-folder:'.sha1($account.'|'.config("imap.accounts.$account.host").'|'.config("imap.accounts.$account.username")), now()->addDay(),
            fn () => self::find($this->connector->folders($account)) ?? throw new \RuntimeException('Δεν βρέθηκε φάκελος απεσταλμένων· γράψτε το όνομά του στις Ρυθμίσεις.'));
    }

    /**
     * The folder the server marks as «sent», else one with a usual name
     *
     * @param list<array{path: string, delimiter: string, flags: list<string>}> $folders as MailboxConnector::folders()
     */
    public static function find(array $folders): ?string
    {
        $named = null;
        foreach ($folders as $f) {
            $flags = array_map('strtolower', $f['flags']);
            if (array_intersect($flags, ['\\noselect', '\\nonexistent']) !== []) {
                continue;
            }
            if (in_array('\\sent', $flags, true)) {
                return $f['path'];
            }
            $parts = $f['delimiter'] !== '' ? explode($f['delimiter'], MailFolders::label($f['path'])) : [MailFolders::label($f['path'])];
            $named ??= in_array(mb_strtolower((string) end($parts)), self::NAMES, true) ? $f['path'] : null;
        }

        return $named;
    }
}
