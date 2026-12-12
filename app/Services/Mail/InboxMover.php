<?php

namespace App\Services\Mail;

use App\Models\InboxMove;
use App\Support\Mail\MailboxFailure;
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
 *  - the server not answering ends the run for that account and is tried again later; a refusal counts against that
 *    e-mail only, and an e-mail the server stops at goes behind the others;
 *  - a protocol deleted meanwhile gives its e-mail back to the inbox.
 * No database transaction is open while the server is asked. Every change is conditional on the row's status.
 */
final class InboxMover
{
    public const RUN_SECONDS = 180;

    /** The process is ended then (InboxSyncCommand): a server that sends a byte now and then never times out by itself */
    public const HARD_LIMIT = 270;

    /** A save takes at most 200 seconds (PHP-FPM): «saving» for longer was cut off */
    public const CUT_OFF_MINUTES = 10;

    /** Refusals of the same e-mail before an administrator is asked */
    public const REFUSALS = 5;

    /** Times the server stopped answering at the same e-mail, though it had opened the folder, before an administrator is asked */
    public const HANGS = 10;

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
        if ($state['running'] !== null) {   // never came to its end: kept waiting by the server, or the container was restarted
            $e = new \RuntimeException('the last run was ended before it finished');
            $row = $state['row'] === null ? null : InboxMove::find($state['row']);
            if ($row !== null) {
                $this->hung($row, $e);   // it ended there: the others first
            }
            $this->silent($e, MailboxFailure::SLOW, $row === null ? $state['account'] : null);

            return 'wait';
        }
        // written before the server is asked (and gone after an answer): a run that was ended is followed by a wait
        $at = fn (?string $account, ?int $row) => Cache::forever(InboxSync::key('moves'), ['running' => now()->getTimestamp(), 'account' => $account, 'row' => $row] + $state);
        $at(null, null);
        $until = microtime(true) + self::RUN_SECONDS;
        $failed = null;
        $skip = [];
        $rows = InboxMove::where('status', InboxMove::PENDING)
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))->orderBy('attempts')->orderBy('id')->get();
        $groups = $rows->groupBy(fn (InboxMove $m) => $m->account.'/'.$m->folder)->sortBy(fn ($g) => $g[0]->account === $state['last']);   // stable: the order stays
        foreach ($groups as $group) {
            $account = $group[0]->account;
            if (isset($skip[$account])) {
                continue;
            }
            if (! is_array(config('imap.accounts.'.$account))) {
                foreach ($group as $row) {
                    $this->finish($row, InboxMove::CHECK, 'Ο λογαριασμός «'.$account.'» δεν υπάρχει πια στις ρυθμίσεις. Μεταφέρετε το email από το webmail.');
                }
                continue;
            }
            $started = microtime(true);
            $at($account, null);
            try {
                $mailbox = $this->connector->open($account, $group[0]->folder);
                $validity = $mailbox->uidValidity();
            } catch (MailFolderMissing) {
                foreach ($group as $row) {
                    $this->finish($row, InboxMove::CHECK, 'Ο φάκελος «'.MailFolders::label($row->folder).'» δεν υπάρχει πια στον διακομιστή.');
                }
                continue;
            } catch (\Throwable $e) {
                // the other accounts' e-mails do not wait for this one
                $failed = [$e, MailboxFailure::kind($e, microtime(true) - $started, MailboxFailure::timeout())];
                $skip[$account] = true;
                continue;
            }
            foreach ($group as $row) {
                if (app()->isDownForMaintenance() || microtime(true) > $until) {
                    $failed === null ? self::askNow() : $this->silent(...$failed);

                    return 'stopped';   // a restore replaces the database: nothing is moved meanwhile
                }
                $row = $row->fresh();
                if ($row === null || $row->status !== InboxMove::PENDING || InboxMoves::released($row)) {
                    continue;
                }
                $at($account, $row->id);
                try {
                    $this->move($mailbox, $validity, $row);
                } catch (ImapServerErrorException|ImapBadRequestException $e) {
                    $this->refused($row, $e);
                } catch (\Throwable $e) {
                    $this->hung($row, $e);
                    $failed = [$e, MailboxFailure::SLOW];
                    $skip[$account] = true;
                    break;
                }
            }
        }
        if ($failed !== null) {
            return $this->silent(...$failed);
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
        $now = $mailbox->uidValidity();
        if ($uid !== $row->uid || $now !== $row->uid_validity) {
            InboxMoves::also($row, $now, $uid);   // before the move: its answer may be lost
        }
        InboxMove::whereKey($row->id)->update(['sent_at' => now()]);
        $mailbox->move($uid, $row->action === 'read' ? MailFolders::read() : MailFolders::registered());
        if ($mailbox->has($uid)) {
            throw new ImapServerErrorException('the server said OK but the e-mail is still in the folder');
        }
        $this->finish($row, InboxMove::MOVED);
        $this->left($row, $now, $uid);
    }

    /** Out of the list and the kept e-mails of every page */
    private function left(InboxMove $row, string $uidValidity, int $uid): void
    {
        $id = $row->account.'/'.$row->folder;
        $this->cache->left($id, $uidValidity, $uid);
        $this->inbox->leftSnapshot($row->account, MailFolders::source(), $id, $uidValidity, $uid);
    }

    /** The e-mail is not where it was: the folder was renumbered, or someone moved it. Null: the row is finished. */
    private function find(Mailbox $mailbox, InboxMove $row): ?int
    {
        $same = $mailbox->uidValidity() === $row->uid_validity;
        $candidates = $row->message_id === null ? [] : $mailbox->findByMessageId($row->message_id);
        $found = [];
        $read = 0;
        if ($candidates !== [] && $row->sha256 !== null && count($candidates) <= 10) {
            foreach ($mailbox->fetchRaw($candidates, peek: true) as $uid => $raw) {
                $read++;
                if (hash('sha256', $raw) === $row->sha256) {
                    $found[] = (int) $uid;
                }
            }
        }
        // not there: nothing has its Message-ID, or (the folder not renumbered) only other e-mails with the same one, a
        // second copy through a list
        if ($candidates === [] ? ($same || $row->message_id !== null) : ($same && $found === [] && $read === count($candidates))) {
            // moved by us, the answer lost; or by someone in the webmail
            $this->finish($row, $row->sent_at !== null ? InboxMove::MOVED : InboxMove::GONE,
                $row->sent_at !== null ? null : 'Δεν ήταν πια στα Εισερχόμενα: μεταφέρθηκε ή διαγράφηκε από το webmail.');

            return null;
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
            $this->left($row, $row->uid_validity, $row->uid);
        } elseif ($changed) {
            Log::warning('inbox:sync: the e-mail of row '.$row->id.' of inbox_moves needs an administrator (Ρυθμίσεις → Εισερχόμενα)');
        }
    }

    /** The server answered «no» for this e-mail: the others go on */
    private function refused(InboxMove $row, \Throwable $e): void
    {
        $refusals = $row->refusals + 1;
        InboxMove::whereKey($row->id)->where('status', InboxMove::PENDING)->update([
            'status' => $refusals >= self::REFUSALS ? InboxMove::CHECK : InboxMove::PENDING,
            'refusals' => $refusals, 'next_try_at' => now()->addMinutes(5 * $refusals), 'error' => mb_substr('Ο διακομιστής αρνήθηκε τη μεταφορά: '.$e->getMessage(), 0, 500)]);
        if ($refusals === 1 || $refusals >= self::REFUSALS) {
            Log::warning('inbox:sync: the mail server refused to move the e-mail of row '.$row->id.' of inbox_moves ('.$refusals.'): '.$e->getMessage());
        }
    }

    /** The server had opened the folder and stopped answering at this e-mail: an outage, or the e-mail itself. The others first, next time. */
    private function hung(InboxMove $row, \Throwable $e): void
    {
        $attempts = $row->attempts + 1;
        $check = $attempts >= self::HANGS;
        InboxMove::whereKey($row->id)->where('status', InboxMove::PENDING)->update(['attempts' => $attempts,
            'next_try_at' => now()->addMinutes(5 * ($attempts - 1)), 'status' => $check ? InboxMove::CHECK : InboxMove::PENDING]
            + ($check ? ['error' => 'Ο διακομιστής σταματά να απαντά σε αυτό το email. Μεταφέρετέ το από το webmail.'] : []));
        if ($check) {
            Log::warning('inbox:sync: the mail server stopped answering '.$attempts.' times at the e-mail of row '.$row->id.' of inbox_moves: '.$e->getMessage());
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

    private function silent(\Throwable $e, string $kind, ?string $last = null): string
    {
        $state = self::state();
        if ($state['failing_since'] === null) {
            Log::warning('inbox:sync: e-mails wait to be moved, the mail server could not be used ('.$kind.'): '.$e->getMessage().'; tried again every few minutes');
        }
        $wait = self::RETRY[min($state['failures'], count(self::RETRY) - 1)];
        Cache::forever(InboxSync::key('moves'), ['failing_since' => $state['failing_since'] ?? now()->getTimestamp(), 'failures' => $state['failures'] + 1, 'kind' => $kind, 'last' => $last,   // the account a run was ended at: after the others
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

    /** @return array{failing_since: ?int, failures: int, next_at: int, kind: string, running: ?int, account: ?string, row: ?int, last: ?string} */
    public static function state(): array
    {
        $state = Cache::get(InboxSync::key('moves'));

        return (is_array($state) ? $state : []) + ['failing_since' => null, 'failures' => 0, 'next_at' => 0, 'kind' => '', 'running' => null, 'account' => null, 'row' => null, 'last' => null];
    }

    /** «Δοκιμή ξανά» */
    public static function retry(int $id): bool
    {
        self::askNow();

        return InboxMove::whereKey($id)->whereIn('status', [InboxMove::PENDING, InboxMove::CHECK])
            ->update(['status' => InboxMove::PENDING, 'attempts' => 0, 'refusals' => 0, 'next_try_at' => null, 'error' => null]) > 0;
    }

    /** «Το μετέφερα από το webmail»: the administrator dealt with it in the webmail */
    public static function close(int $id): bool
    {
        $row = InboxMove::find($id);

        return $row !== null && InboxMoves::closable($row) && InboxMove::whereKey($id)->where('status', $row->status)->update(['status' => InboxMove::CLOSED, 'finished_at' => CarbonImmutable::now()]) > 0;
    }
}
