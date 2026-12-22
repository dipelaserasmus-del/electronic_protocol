<?php

namespace App\Services\Mail;

use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use Illuminate\Support\Facades\Cache;

/**
 * The inbox page's e-mails (R5a). Every visit asks the server only for the list of UIDs; messages are downloaded
 * once, in one request for all that are missing, and read from MailCache afterwards.
 *
 * Several users may open the inbox at the same time: downloads into one mailbox's cache take turns (a lock), and
 * whoever waited finds the messages already there instead of downloading them again.
 */
final class Inbox
{
    /** Longest wait for another user's download, in seconds (then this user downloads too: correct, just slower). */
    private const LOCK_WAIT = 60;

    /**
     * Changes when what MailContent::summary returns changes (its keys or how it reads an e-mail), so older cached
     * summaries are not used. 2: R5b, winmail.dat opened; 3: R5zc, «empty»; 4: Z33 (C14), a body without a charset read
     * as UTF-8 or Windows-1253, no longer ISO-8859-1 (review R18: the older «ÊáëçìÝñá» stayed for 7 days, into Περίληψη);
     * 5: Z39, a body its declared charset cannot read (UTF-8 labelled windows-1253) no longer cached as unreadable;
     * 6: R5zu, «html_text», an HTML-only e-mail's text for Περίληψη.
     */
    private const SUMMARY_VERSION = 6;

    public function __construct(private MailCache $cache) {}

    /**
     * One page of messages received since $since. Order as the inbox always had it: by arrival (UID), newest
     * first if $newestFirst; within the page, by the e-mails' Date header.
     */
    public function page(Mailbox $mailbox, \DateTimeInterface $since, int $page, int $perPage, bool $newestFirst): InboxPage
    {
        $validity = $mailbox->uidValidity();
        $all = $mailbox->uidsSince($since);
        $perPage = max(1, $perPage);
        $page = max(1, $page);
        $uids = $this->slice($all, $page, $perPage, $newestFirst);

        $this->load($mailbox, $validity, $uids, $all);

        // Z33 (C12): one e-mail at a time, read only when its summary is not cached yet (load() returned the page's raw
        // e-mails all together, on every visit: a page of large e-mails ran the request out of memory, every time)
        $messages = [];
        foreach ($uids as $uid) {
            if ($this->cache->has($mailbox->id(), $validity, $uid) && ($summary = $this->summary($mailbox->id(), $validity, $uid)) !== null) {
                $messages[] = new InboxMessage($uid, $summary);
            }
        }

        return new InboxPage($mailbox->id(), $validity, count($all), $page, $perPage, $this->sorted($messages, $newestFirst), $all);
    }

    /**
     * R5n: the inbox as the last successful check left it, shared by all users (only the list of UIDs; the messages
     * themselves are in MailCache). Shown at once while the mail server is asked again, so a slow morning server does
     * not leave the page empty. Keyed by account and folder: known before connecting.
     *
     * @return array{mailboxId: string, uidValidity: string, all: list<int>, at: string}|null
     */
    public function snapshot(string $account, string $folder): ?array
    {
        $snapshot = Cache::get($this->snapshotKey($account, $folder));

        return is_array($snapshot) && isset($snapshot['mailboxId'], $snapshot['uidValidity'], $snapshot['all'], $snapshot['at']) ? $snapshot : null;
    }

    /** R5n: after a successful check (any user): what the next visitor sees first */
    public function rememberSnapshot(string $account, string $folder, InboxPage $page): void
    {
        $this->publish($account, $folder, $page->mailboxId, $page->uidValidity, $page->all);
    }

    /** R5zj: the list of the folder as the server gave it now (a user's visit, or the background download) @param list<int> $all */
    public function publish(string $account, string $folder, string $mailboxId, string $uidValidity, array $all): void
    {
        $this->snapshotLocked($account, $folder, fn (string $key) => Cache::put($key, ['mailboxId' => $mailboxId, 'uidValidity' => $uidValidity,
            'all' => array_values(array_map('intval', $all)), 'at' => now()->toIso8601String()], now()->addDays(7)));
    }

    /** R5zj: an e-mail left the inbox: out of everybody's list at once, not only at the next check */
    public function leftSnapshot(string $account, string $folder, string $mailboxId, string $uidValidity, int $uid): void
    {
        $this->snapshotLocked($account, $folder, function (string $key) use ($account, $folder, $mailboxId, $uidValidity, $uid) {
            $s = $this->snapshot($account, $folder);
            if ($s !== null && $s['mailboxId'] === $mailboxId && $s['uidValidity'] === $uidValidity && in_array($uid, $s['all'], true)) {
                Cache::put($key, ['all' => array_values(array_diff($s['all'], [$uid]))] + $s, now()->addDays(7));
            }
        });
    }

    /** Two users' e-mails leaving at the same moment: one change at a time */
    private function snapshotLocked(string $account, string $folder, \Closure $change): void
    {
        $key = $this->snapshotKey($account, $folder);
        try {
            Cache::lock($key.':lock', 10)->block(3, fn () => $change($key));
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $change($key);
        }
    }

    /**
     * R5n: a page of the snapshot, read from the cache only (no mail server). Messages no longer cached (expired) are
     * left out; the page's total is the snapshot's. R5zj: $missing, how many of the page were left out.
     *
     * @param array{mailboxId: string, uidValidity: string, all: list<int>, at: string} $snapshot
     */
    public function cachedPage(array $snapshot, int $page, int $perPage, bool $newestFirst, int &$missing = 0): InboxPage
    {
        $perPage = max(1, $perPage);
        $page = max(1, $page);
        $messages = [];
        $missing = 0;
        foreach ($this->slice($snapshot['all'], $page, $perPage, $newestFirst) as $uid) {
            if (($summary = $this->summary($snapshot['mailboxId'], $snapshot['uidValidity'], $uid)) !== null) {
                $messages[] = new InboxMessage($uid, $summary);
            } else {
                $missing++;
            }
        }

        return new InboxPage($snapshot['mailboxId'], $snapshot['uidValidity'], count($snapshot['all']), $page, $perPage,
            $this->sorted($messages, $newestFirst), $snapshot['all']);
    }

    /** @param list<int> $all @return list<int> the UIDs of one page, by arrival (newest first if $newestFirst) */
    private function slice(array $all, int $page, int $perPage, bool $newestFirst): array
    {
        $ordered = $newestFirst ? array_reverse($all) : $all;

        return array_slice($ordered, ($page - 1) * $perPage, $perPage);
    }

    /** @param list<InboxMessage> $messages @return list<InboxMessage> within the page, by the e-mails' Date header */
    private function sorted(array $messages, bool $newestFirst): array
    {
        usort($messages, fn (InboxMessage $a, InboxMessage $b) => $newestFirst
            ? $b->timestamp() <=> $a->timestamp()
            : $a->timestamp() <=> $b->timestamp());

        return $messages;
    }

    private function snapshotKey(string $account, string $folder): string
    {
        // R5zj: and the database: the demo and the real-data copy share the cache folder, each with its own mail server
        $c = config('database.connections.'.config('database.default'));

        return 'inbox-snapshot:'.sha1($account.'|'.$folder.'|'.($c['host'] ?? '').'/'.($c['database'] ?? ''));
    }

    /**
     * R5c: what the page shows of a cached message (MailContent::summary), itself cached: the page re-renders on every
     * click and a large e-mail should be parsed once, not each time. Null when the message is not in the cache.
     */
    public function summary(string $mailboxId, string $uidValidity, int $uid, ?string $raw = null): ?array
    {
        $key = 'inbox-summary:'.self::SUMMARY_VERSION.':'.sha1($mailboxId).":$uidValidity:$uid";
        if (is_array($cached = Cache::get($key))) {
            return $cached;
        }
        $raw ??= $this->raw($mailboxId, $uidValidity, $uid);
        if ($raw === null) {
            return null;
        }
        try {
            $summary = MailContent::summary(MailParser::parse($raw));
        } catch (\Throwable $e) {
            // Z17b: an e-mail that cannot be read is cached as such, not read again (and failing) on every visit
            report($e);
            $summary = ['from_name' => null, 'from_email' => null, 'to' => [], 'cc' => [], 'reply_to' => null, 'date' => null,
                'subject' => '(Το e-mail δεν μπορεί να διαβαστεί: ανοίξτε το στο webmail)', 'text' => '', 'html_text' => '', 'has_html' => false,
                'empty' => false, 'attachments' => [], 'winmail' => null];   // R5zc: not «no text»: its subject says why
        }
        Cache::put($key, $summary, now()->addDays(7));

        return $summary;
    }

    /** Raw e-mail of a message shown on the inbox page (null when it is not in the cache). */
    public function raw(string $mailboxId, string $uidValidity, int $uid): ?string
    {
        return $this->cache->get($mailboxId, $uidValidity, $uid);
    }

    /**
     * Downloads what is missing and expires the rest, under the mailbox's lock (one request at a time per mailbox).
     *
     * @param list<int> $uids the page @param list<int> $all every UID in the folder
     */
    private function load(Mailbox $mailbox, string $validity, array $uids, array $all): void
    {
        $missing = fn () => array_values(array_filter($uids, fn (int $uid) => ! $this->cache->has($mailbox->id(), $validity, $uid)));

        $work = function () use ($mailbox, $validity, $missing, $all) {
            if (($todo = $missing()) !== []) {   // again inside the lock: another user may have done it meanwhile
                foreach ($mailbox->fetchRaw($todo) as $uid => $raw) {
                    $this->cache->put($mailbox->id(), $validity, (int) $uid, $raw);
                }
            }
            // expiry: drop what is no longer in the folder (registered, moved, deleted) and older UIDVALIDITYs
            $this->cache->keepOnly($mailbox->id(), $validity, $all);
        };
        try {
            Cache::lock($this->cache->lockName($mailbox->id()), self::LOCK_WAIT * 2)->block(self::LOCK_WAIT, $work);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // another request holds the lock too long: download what this page needs, skip expiry (next visit does it)
            foreach ($mailbox->fetchRaw($missing()) as $uid => $raw) {
                $this->cache->put($mailbox->id(), $validity, (int) $uid, $raw);
            }
        }
    }
}
