<?php

namespace App\Services\Mail;

use App\Models\Config;
use App\Models\InboxMove;
use App\Models\Protocol;
use App\Models\User;
use App\Support\Mail\MailParser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * R5zk (owner, 2026-12-12): e-mails registered or marked read without the mail server (setting «Καταχώριση χωρίς αναμονή
 * του διακομιστή email», off by default): what is known about them, for the page, the badge and the administrator.
 * Written by InboxTicket, moved by InboxMover. Read whatever the setting is now: rows may be open after it was turned off.
 * Without the table (new code before `migrate`) the inbox works as if there were none.
 */
final class InboxMoves
{
    public const SETTING = 'inboxMoveLater';

    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf(self::SETTING) === '1' && self::hasTable();
    }

    /** This mailbox may be used without asking it: the UIDs mean something only with a real UIDVALIDITY */
    public static function usable(string $mailboxId, string $uidValidity): bool
    {
        return str_contains($mailboxId, '/') && $uidValidity !== '' && $uidValidity !== '0';
    }

    public static function ticket(string $mailboxId, string $uidValidity, int $uid, ?string $raw, ?string $subject, User $user): InboxTicket
    {
        [$account, $folder] = explode('/', $mailboxId, 2);

        return new InboxTicket(['message_key' => InboxClaims::key($mailboxId, $uidValidity, $uid), 'account' => $account, 'folder' => $folder,
            'uid_validity' => $uidValidity, 'uid' => $uid, 'subject' => $subject === null ? null : mb_substr($subject, 0, 255),
            'sha256' => $raw === null ? null : hash('sha256', $raw), 'message_id' => $raw === null ? null : self::messageId($raw)], $user);
    }

    /** The Message-ID, as it can be searched for on the server; null when it cannot */
    private static function messageId(string $raw): ?string
    {
        try {
            $id = trim((string) MailParser::parse($raw)->getHeader('Message-ID')?->getRawValue());
        } catch (\Throwable) {
            return null;
        }

        return preg_match('/^[\x21-\x7E]{3,900}$/D', $id) === 1 ? $id : null;
    }

    /**
     * The rows of these e-mails, by UID. A registered one whose protocol was deleted while the e-mail still waits is
     * given back: the row goes, the e-mail is an ordinary one again.
     *
     * @param list<int> $uids @return Collection<int, InboxMove>
     */
    public static function of(string $mailboxId, string $uidValidity, array $uids): Collection
    {
        if ($uids === [] || ! self::hasTable()) {
            return collect();
        }

        return InboxMove::whereIn('message_key', array_map(fn (int $uid) => InboxClaims::key($mailboxId, $uidValidity, $uid), $uids))->get()
            ->reject(fn (InboxMove $m) => self::released($m))->keyBy('uid');
    }

    /** @return bool the protocol is gone: the row was removed */
    public static function released(InboxMove $m): bool
    {
        if ($m->action !== 'registered' || ! $m->open() || Protocol::allYears()->whereKey($m->protocol_id)->exists()) {
            return false;
        }
        // only as it was read: a save may be undoing it at this moment
        InboxMove::whereKey($m->id)->where('status', $m->status)->delete();
        app(InboxClaims::class)->forget($m->account.'/'.$m->folder, $m->uid_validity, $m->uid);

        return true;
    }

    /**
     * What the page shows of it (EmailInbox::$done)
     *
     * @return array<string, mixed>
     */
    public static function state(InboxMove $m): array
    {
        $who = trim((string) $m->user_name) ?: 'άλλος χρήστης';
        $waits = match ($m->status) {
            InboxMove::PENDING => ['Το email μένει στα Εισερχόμενα μέχρι να το μεταφέρει ο διακομιστής email. Δεν χρειάζεται να κάνετε κάτι.'],
            InboxMove::SAVING => ['Η καταχώριση γίνεται αυτή τη στιγμή.'],
            default => [],
        };
        $warnings = $m->status === InboxMove::CHECK ? ['Η μεταφορά του email χρειάζεται έλεγχο από διαχειριστή (Ρυθμίσεις → Εισερχόμενα).'] : [];
        if ($m->action === 'read') {
            return ['type' => 'read', 'messages' => ["Σημειώθηκε ως αναγνωσμένο ($who).", ...$waits, ...$warnings], 'warnings' => [], 'move' => $m->status];
        }
        $p = Protocol::allYears()->find($m->protocol_id);   // its number may have changed since

        return ['type' => 'registered', 'protocol_id' => $m->protocol_id, 'label' => $p ? "{$p->protocolnum}/{$p->etos}" : (string) $m->label,
            'messages' => ["Το email έχει ήδη καταχωριστεί ($who): δεν καταχωρίζεται ξανά.", ...$waits], 'warnings' => $warnings,
            'move' => $m->status, 'user' => $m->user_name];
    }

    /** How many of these e-mails are done with and only wait to be moved: the badge does not count them @param list<int> $uids */
    public static function waitingAmong(string $mailboxId, string $uidValidity, array $uids): int
    {
        if ($uids === [] || ! self::hasTable()) {
            return 0;
        }
        $waiting = InboxMove::whereIn('status', InboxMove::OPEN)->where('uid_validity', $uidValidity)->get(['account', 'folder', 'uid'])
            ->filter(fn (InboxMove $m) => $m->account.'/'.$m->folder === $mailboxId)->pluck('uid')->all();

        return count(array_intersect($waiting, $uids));
    }

    /** There is work for the scheduler (also after the setting was turned off) */
    public static function anyOpen(): bool
    {
        return self::hasTable() && InboxMove::whereIn('status', [InboxMove::SAVING, InboxMove::PENDING])->exists();
    }

    /** @return Collection<int, InboxMove> for the administrator: what waits and what needs a look, oldest first */
    public static function open(): Collection
    {
        return self::hasTable() ? InboxMove::whereIn('status', InboxMove::OPEN)->orderBy('id')->limit(200)->get() : collect();
    }

    private static ?bool $table = null;

    /** Asked once per request; «no» is asked again (a migration run meanwhile) */
    private static function hasTable(): bool
    {
        if (self::$table === true) {
            return true;
        }
        try {
            InboxMove::query()->limit(1)->value('id');

            return self::$table = true;
        } catch (QueryException) {
            return false;
        }
    }
}
