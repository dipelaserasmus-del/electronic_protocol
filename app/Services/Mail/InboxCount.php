<?php

namespace App\Services\Mail;

use App\Models\Config;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * R5f (owner, 2026-11-20): how many e-mails the inbox holds (all of them, read or not: the inbox should be empty when
 * the work is done), for the red badge next to Εισερχόμενα. The same messages as the inbox page: those of the last
 * daysToCheckEmailBack days.
 *
 * One count for everybody, kept for a minute: the badges of all users ask the mail server at most once a minute
 * together. Registering or marking an e-mail as read, by any user, refreshes it, so the others see it within their
 * next check (every minute, and when they come back to the tab).
 *
 * R5zi (owner, 2026-12-12): with the count, the newest e-mail's UID (and the mailbox it belongs to), so an open inbox
 * page knows that e-mails arrived after it was read (the red dot on «Ανανέωση»). Not the count: one registered and one
 * arrived leave it the same.
 *
 * R5zj: while the inbox is downloaded in the background (InboxSync::active()) the list it published is the answer: no
 * page asks, or waits for, the mail server.
 */
final class InboxCount
{
    public const KEY = 'inbox-count';

    public const SECONDS = 60;

    /** Seconds a request waits for another one counting at the same time (review of R5f); a property for the tests */
    public static int $lockWait = 10;

    public function __construct(private MailboxConnector $connector) {}

    /** The messages since this time are the inbox (also the inbox page's list) */
    public static function since(): Carbon
    {
        return Carbon::now()->subDays((int) Config::getConfigValueOf('daysToCheckEmailBack'))->startOfDay();
    }

    public function count(): ?int
    {
        return $this->check()['count'] ?? null;
    }

    /**
     * The count and the newest e-mail, from the server at most once a minute; null when the server cannot be reached
     *
     * @return array{count: int, newest: int, box: string}|null
     */
    public function check(): ?array
    {
        $known = self::known();
        if ($known !== null) {
            return $known;
        }
        // review of R5f: one request asks the server; the others wait for it and take its count
        try {
            return Cache::lock(self::KEY.':lock', self::$lockWait * 2)->block(self::$lockWait, fn () => self::known() ?? $this->ask());
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return self::known();   // still counting elsewhere: what is known (the badge keeps what it shows)
        }
    }

    /** @return array{count: int, newest: int, box: string}|null */
    private function ask(): ?array
    {
        try {
            $mailbox = $this->connector->open((string) Config::getConfigValueOf('defaultImapEmail'), MailFolders::source());
            $box = self::box($mailbox->id(), $mailbox->uidValidity());
            $uids = $mailbox->uidsSince(self::since());
            $waiting = InboxMoves::waitingAmong($mailbox->id(), $mailbox->uidValidity(), $uids);   // R5zk: done, only not moved yet
        } catch (MailFolderMissing) {
            return null;   // R7c: the inbox page says so; not one log entry a minute
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
        $found = ['count' => count($uids) - $waiting, 'newest' => self::newest($uids), 'box' => $box];
        self::put(...$found);

        return $found;
    }

    /** What is known without asking the server (for drawing the page) */
    public static function cached(): ?int
    {
        return self::known()['count'] ?? null;
    }

    /** @return array{count: int, newest: int, box: string}|null */
    private static function known(): ?array
    {
        if (InboxSync::active() && ($s = InboxSync::snapshot()) !== null) {
            return ['count' => count($s['all']) - InboxMoves::waitingAmong($s['mailboxId'], $s['uidValidity'], $s['all']), 'newest' => self::newest($s['all']), 'box' => self::box($s['mailboxId'], $s['uidValidity'])];
        }
        $value = Cache::get(self::KEY);

        return is_array($value) && isset($value['count'], $value['newest'], $value['box']) ? $value : null;
    }

    /** @param list<int> $uids the highest UID: a message that arrives later always gets a higher one */
    public static function newest(array $uids): int
    {
        return $uids === [] ? 0 : (int) max($uids);
    }

    /** UIDs compare only within one folder and UIDVALIDITY; a short mark of the two, for the browser */
    public static function box(string $mailboxId, string $uidValidity): string
    {
        return substr(sha1($mailboxId.'|'.$uidValidity), 0, 12);
    }

    /** The inbox page just counted them */
    public static function put(int $count, int $newest = 0, string $box = ''): void
    {
        Cache::put(self::KEY, ['count' => $count, 'newest' => $newest, 'box' => $box], self::SECONDS);
    }

    /** R5zk: an e-mail was done without the mail server: what is known, one less; the server is not asked */
    public static function oneLess(): ?int
    {
        if (InboxSync::active()) {
            return self::cached();   // from the list and the rows, already without it
        }
        $known = self::known();
        if ($known === null) {
            return null;
        }
        self::put(max(0, $known['count'] - 1), $known['newest'], $known['box']);

        return max(0, $known['count'] - 1);
    }

    /** An e-mail left the inbox: count again at the next check */
    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }
}
