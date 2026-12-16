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
        if ($m->action !== 'registered' || Protocol::allYears()->whereKey($m->protocol_id)->exists()) {
            return false;
        }
        // also a closed one: the application never moved its e-mail. And the second row of a renumbered e-mail (also())
        // while the first one waits
        if (! $m->open() && $m->status !== InboxMove::CLOSED
            && ! InboxMove::where('protocol_id', $m->protocol_id)->where('action', 'registered')->whereIn('status', InboxMove::OPEN)->exists()) {
            return false;
        }
        InboxMove::where('protocol_id', $m->protocol_id)->where('action', 'registered')->delete();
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
        if ($m->action === 'read' && $m->protocol_id === null) {
            return ['type' => 'read', 'messages' => ["Σημειώθηκε ως αναγνωσμένο ($who).", ...$waits, ...$warnings], 'warnings' => [], 'move' => $m->status];
        }
        $p = Protocol::allYears()->find($m->protocol_id);   // its number may have changed since

        // R5zm: by whom is the page's first line («Καταχωρίστηκε από …»); marked read after its move had failed: by
        // someone else, perhaps, so no name
        return ['type' => 'registered', 'protocol_id' => $m->protocol_id, 'label' => $p ? "{$p->protocolnum}/{$p->etos}" : (string) $m->label,
            'messages' => $waits, 'warnings' => $warnings,
            'move' => $m->status, 'user' => $m->action === 'read' ? null : $m->user_name];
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
        return self::hasTable() ? InboxMove::whereIn('status', InboxMove::OPEN)->orderBy('id')->limit(200)->get()->reject(fn (InboxMove $m) => self::released($m))->values() : collect();
    }

    /** Registered or read e-mails still in the mail server's inbox (legacy:export warns: the old version would offer them again) */
    public static function countOpen(): int
    {
        return self::hasTable() ? InboxMove::whereIn('status', InboxMove::OPEN)->count() : 0;
    }

    /**
     * The server gave the e-mail another number (renumbered the folder, or it was moved out and back) and it is about to be
     * moved under that one: a second, finished row, so that a page showing either number never offers it again. The same
     * content is refused only while a row is open: once moved, an e-mail may be brought back on purpose.
     */
    public static function also(InboxMove $m, string $uidValidity, int $uid): void
    {
        InboxMove::query()->insertOrIgnore(['message_key' => InboxClaims::key($m->account.'/'.$m->folder, $uidValidity, $uid), 'uid_validity' => $uidValidity,
            'uid' => $uid, 'status' => InboxMove::MOVED, 'error' => null, 'next_try_at' => null, 'finished_at' => now()]
            + \Illuminate\Support\Arr::except($m->getAttributes(), ['id']));
    }

    /** An administrator may say «Το μετέφερα από το webmail»: it needs a look, or waits for an account no longer in use */
    public static function closable(InboxMove $m): bool
    {
        return $m->status === InboxMove::CHECK || ($m->status === InboxMove::PENDING && $m->account !== (string) Config::getConfigValueOf('defaultImapEmail'));
    }

    /**
     * The protocol goes to the trash (ProtocolTrash, in its transaction): its e-mail is an ordinary one again. What is
     * given back goes into the trash with it, for putBack().
     *
     * @return array<string, mixed>|null
     */
    public static function takeWith(int $protocolId): ?array
    {
        if (! self::hasTable()) {
            return null;
        }
        $row = InboxMove::where('protocol_id', $protocolId)->where('action', 'registered')->whereIn('status', [InboxMove::PENDING, InboxMove::CHECK])->lockForUpdate()->first();
        if ($row === null) {
            return null;
        }
        InboxMove::where('protocol_id', $protocolId)->where('action', 'registered')->delete();   // and its second row, also()
        app(InboxClaims::class)->forget($row->account.'/'.$row->folder, $row->uid_validity, $row->uid);

        return \Illuminate\Support\Arr::except($row->getAttributes(), ['id']);
    }

    /** The protocol came back from the trash: so does its e-mail's row, unless the e-mail was registered again meanwhile @param array<string, mixed> $row */
    public static function putBack(array $row): void
    {
        if (! self::hasTable() || ($row['sha256'] !== null && InboxMove::whereIn('status', InboxMove::OPEN)->where('sha256', $row['sha256'])->exists())) {
            return;
        }
        InboxMove::query()->insertOrIgnore(['attempts' => 0, 'refusals' => 0, 'next_try_at' => null] + $row);   // the unique key refuses a second one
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
