<?php

namespace App\Services\Mail;

use App\Models\InboxMove;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Webklex\PHPIMAP\Exceptions\ImapBadRequestException;
use Webklex\PHPIMAP\Exceptions\ImapServerErrorException;

/**
 * R5zk: moves the e-mails that were registered or marked read without the mail server (InboxMoves), once it answers.
 * Run by `inbox:sync` before the download, also after the setting was turned off, while a row waits. Rules:
 *  - in the mailbox the e-mail was registered from, not the one set now;
 *  - only the very same e-mail: the same UID under the same UIDVALIDITY, else found by Message-ID and content; in doubt
 *    nothing is moved and an administrator is told («check»);
 *  - a move is written down before it is asked (sent_at): its answer may be lost, and then the e-mail is not there;
 *  - the server not answering stops the run and is tried again later; a refusal counts against that e-mail only;
 *  - a protocol deleted meanwhile gives its e-mail back to the inbox.
 * No database transaction is open while the server is asked. Every change is conditional on the row's status.
 */
final class InboxMover
{
    public const RUN_SECONDS = 300;

    /** A save takes at most 200 seconds (PHP-FPM): «saving» for longer was cut off */
    public const CUT_OFF_MINUTES = 10;

    /** Refusals of the same e-mail before an administrator is asked */
    public const REFUSALS = 5;

    /** Minutes to wait while the server does not answer */
    public const RETRY = [2, 5, 10];

    /** Finished rows are kept this long: an old list must not offer the e-mail again */
    public const KEEP_DAYS = 90;

    public function __construct(private MailboxConnector $connector, private Inbox $inbox, private MailCache $cache) {}

    /** @return string none | wait | ok | failed | stopped */
    public function run(): string
    {
        if (! InboxMoves::anyOpen()) {
            return 'none';
        }
        $this->cutOff();
        $state = self::state();
        if ($state['next_at'] > now()->getTimestamp()) {
            return 'wait';
        }
        $until = microtime(true) + self::RUN_SECONDS;
        $rows = InboxMove::where('status', InboxMove::PENDING)
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))->orderBy('id')->get();
        foreach ($rows->groupBy(fn (InboxMove $m) => $m->account.'/'.$m->folder) as $group) {
            try {
                $mailbox = $this->connector->open($group[0]->account, $group[0]->folder);
                $validity = $mailbox->uidValidity();
            } catch (MailFolderMissing) {
                foreach ($group as $row) {
                    $this->finish($row, InboxMove::CHECK, 'Ο φάκελος «'.MailFolders::label($row->folder).'» δεν υπάρχει πια στον διακομιστή.');
                }
                continue;
            } catch (\Throwable $e) {
                return $this->silent($e);
            }
            foreach ($group as $row) {
                if (app()->isDownForMaintenance() || microtime(true) > $until) {
                    return 'stopped';   // a restore replaces the database: nothing is moved meanwhile
                }
                $row = $row->fresh();
                if ($row === null || $row->status !== InboxMove::PENDING || InboxMoves::released($row)) {
                    continue;
                }
                try {
                    $this->move($mailbox, $validity, $row);
                } catch (ImapServerErrorException|ImapBadRequestException $e) {
                    $this->refused($row, $e);
                } catch (\Throwable $e) {
                    return $this->silent($e);
                }
            }
        }
        $this->answered();
        if (Cache::add(InboxSync::key('moves-purged'), 1, now()->addDay())) {
            InboxMove::whereNotIn('status', InboxMove::OPEN)->where('finished_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        }

        return 'ok';
    }

    private function move(Mailbox $mailbox, string $validity, InboxMove $row): void
    {
        $uid = $validity === $row->uid_validity && $mailbox->has($row->uid) ? $row->uid : $this->find($mailbox, $row);
        if ($uid === null) {
            return;   // finished by find()
        }
        InboxMove::whereKey($row->id)->update(['sent_at' => now(), 'attempts' => $row->attempts + 1]);
        $mailbox->move($uid, $row->action === 'read' ? MailFolders::read() : MailFolders::registered());
        if ($mailbox->has($uid)) {
            throw new ImapServerErrorException('the server said OK but the e-mail is still in the folder');
        }
        $this->finish($row, InboxMove::MOVED);
    }

    /** The e-mail is not where it was: the folder was renumbered, or someone moved it. Null: the row is finished. */
    private function find(Mailbox $mailbox, InboxMove $row): ?int
    {
        $same = $mailbox->uidValidity() === $row->uid_validity;
        $candidates = $row->message_id === null ? [] : $mailbox->findByMessageId($row->message_id);
        if ($candidates === [] && ($same || $row->message_id !== null)) {
            // moved by us, the answer lost; or by someone in the webmail
            $this->finish($row, $row->sent_at !== null ? InboxMove::MOVED : InboxMove::GONE,
                $row->sent_at !== null ? null : 'Δεν ήταν πια στα Εισερχόμενα: μεταφέρθηκε ή διαγράφηκε από το webmail.');

            return null;
        }
        $found = [];
        if ($row->sha256 !== null && count($candidates) <= 10) {
            foreach ($mailbox->fetchRaw($candidates, peek: true) as $uid => $raw) {
                if (hash('sha256', $raw) === $row->sha256) {
                    $found[] = (int) $uid;
                }
            }
        }
        if (count($found) !== 1) {
            $this->finish($row, InboxMove::CHECK, 'Ο διακομιστής άλλαξε την αρίθμηση των email και αυτό δεν αναγνωρίζεται με βεβαιότητα. Μεταφέρετέ το από το webmail.');

            return null;
        }

        return $found[0];
    }

    private function finish(InboxMove $row, string $status, ?string $note = null): void
    {
        $done = $status !== InboxMove::CHECK;
        $changed = InboxMove::whereKey($row->id)->where('status', InboxMove::PENDING)
            ->update(['status' => $status, 'error' => $note, 'finished_at' => $done ? now() : null]);
        if ($changed && $done) {
            $id = $row->account.'/'.$row->folder;
            $this->cache->left($id, $row->uid_validity, $row->uid);
            $this->inbox->leftSnapshot($row->account, MailFolders::source(), $id, $row->uid_validity, $row->uid);
        } elseif ($changed) {
            Log::warning('inbox:sync: the e-mail of row '.$row->id.' of inbox_moves needs an administrator (Ρυθμίσεις → Εισερχόμενα)');
        }
    }

    /** The server answered «no» for this e-mail: the others go on */
    private function refused(InboxMove $row, \Throwable $e): void
    {
        $attempts = max(1, (int) InboxMove::whereKey($row->id)->value('attempts'));
        InboxMove::whereKey($row->id)->where('status', InboxMove::PENDING)->update([
            'status' => $attempts >= self::REFUSALS ? InboxMove::CHECK : InboxMove::PENDING,
            'attempts' => $attempts, 'next_try_at' => now()->addMinutes(5 * $attempts), 'error' => mb_substr('Ο διακομιστής αρνήθηκε τη μεταφορά: '.$e->getMessage(), 0, 500)]);
        if ($attempts === 1 || $attempts >= self::REFUSALS) {
            Log::warning('inbox:sync: the mail server refused to move the e-mail of row '.$row->id.' of inbox_moves ('.$attempts.'): '.$e->getMessage());
        }
    }

    /** A request that died between the protocol and its files: never moved by itself */
    private function cutOff(): void
    {
        $n = InboxMove::where('status', InboxMove::SAVING)->where('created_at', '<', now()->subMinutes(self::CUT_OFF_MINUTES))
            ->update(['status' => InboxMove::CHECK, 'error' => 'Η καταχώριση διακόπηκε πριν αποθηκευτούν όλα τα αρχεία: ελέγξτε τα συνημμένα του πρωτοκόλλου.']);
        if ($n > 0) {
            Log::warning("inbox:sync: $n registration(s) of e-mails were cut off before their files were stored (Ρυθμίσεις → Εισερχόμενα)");
        }
    }

    private function silent(\Throwable $e): string
    {
        $state = self::state();
        if ($state['failing_since'] === null) {
            Log::warning('inbox:sync: e-mails wait to be moved, the mail server does not answer: '.$e->getMessage().'; tried again every few minutes');
        }
        $wait = self::RETRY[min($state['failures'], count(self::RETRY) - 1)];
        Cache::forever(InboxSync::key('moves'), ['failing_since' => $state['failing_since'] ?? now()->getTimestamp(), 'failures' => $state['failures'] + 1,
            'next_at' => now()->startOfMinute()->addMinutes($wait)->getTimestamp()]);

        return 'failed';
    }

    private function answered(): void
    {
        if (self::state()['failing_since'] !== null) {
            Log::info('inbox:sync: the mail server answers again: the e-mails that waited are moved');
        }
        self::askNow();
    }

    /** The server answered someone: the next minute's run does not wait */
    public static function askNow(): void
    {
        Cache::forget(InboxSync::key('moves'));
    }

    /** @return array{failing_since: ?int, failures: int, next_at: int} */
    public static function state(): array
    {
        $state = Cache::get(InboxSync::key('moves'));

        return (is_array($state) ? $state : []) + ['failing_since' => null, 'failures' => 0, 'next_at' => 0];
    }

    /** «Δοκιμή ξανά» */
    public static function retry(int $id): bool
    {
        self::askNow();

        return InboxMove::whereKey($id)->whereIn('status', [InboxMove::PENDING, InboxMove::CHECK])
            ->update(['status' => InboxMove::PENDING, 'attempts' => 0, 'next_try_at' => null, 'error' => null]) > 0;
    }

    /** «Το έλεγξα»: the administrator dealt with it in the webmail */
    public static function close(int $id): bool
    {
        return InboxMove::whereKey($id)->where('status', InboxMove::CHECK)->update(['status' => InboxMove::CLOSED, 'finished_at' => CarbonImmutable::now()]) > 0;
    }
}
