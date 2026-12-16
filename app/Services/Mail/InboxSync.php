<?php

namespace App\Services\Mail;

use App\Models\Config;
use App\Support\Mail\MailboxFailure;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * R5zj (owner, 2026-12-12: the mail server is slow or silent for hours about once a week): the whole inbox downloaded in
 * the background (`inbox:sync`, every minute in the scheduler container), when an administrator turned on «Λήψη όλων των
 * email στο παρασκήνιο». The inbox page and the badge then read what was downloaded and ask the mail server only for
 * «Ανανέωση»; off (the default), nothing here runs and the page asks the server as before.
 *
 * A run lists the folder and downloads what is missing, newest first, one e-mail at a time, without marking them read:
 *  - the snapshot is published right after the listing, whole: the page says how many are not downloaded yet;
 *  - a server that fails is left alone for 5, then 10 minutes; what was downloaded stays;
 *  - an e-mail that ended two runs (the server cannot give it, memory, the run's time limit) is left out for two
 *    hours, so the others go on;
 *  - it stops for a restore (maintenance mode), a full disk, a change of the settings, or after RUN_SECONDS.
 *
 * Its state is in the cache, named after the application's database: the demo and the real-data copy share the cache
 * folder (SchedulerHeartbeat::key()). Not in the settings: each change there is written in the history.
 */
final class InboxSync
{
    public const SETTING = 'inboxPreload';

    /** Minutes between two checks in the working hours (or when no working days are set), and outside them */
    public const EVERY = 2;

    public const EVERY_QUIET = 15;

    /** Minutes to wait after a failure: the first, every next one */
    public const RETRY = [5, 10];

    /** A run stops taking more e-mails after this; the next one goes on */
    public const RUN_SECONDS = 600;

    /** An e-mail that ended two runs is left out for these minutes */
    public const SKIP_MINUTES = 120;

    /** An e-mail that left the inbox stays readable this long on the pages that show it as done */
    public const GRACE = 3600;

    /** Tried within these minutes = it works: the page trusts it (longer than a run plus the longest wait) */
    public const ALIVE_MINUTES = 30;

    /** Free space always left on the disk */
    public const MIN_FREE = 500 * 1024 * 1024;

    /** For the tests: the free space instead of the disk's @var (\Closure(): float)|null */
    public static ?\Closure $freeSpace = null;

    public function __construct(private MailboxConnector $connector, private Inbox $inbox, private MailCache $cache) {}

    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf(self::SETTING) === '1' && self::account() !== '';
    }

    /**
     * The page and the badge may read the snapshot instead of the mail server: turned on, trying regularly, and a
     * snapshot is there. A folder that is gone (MailFolderMissing) is not: the page itself says so.
     */
    public static function active(): bool
    {
        if (! self::enabled()) {
            return false;
        }
        $state = self::state();

        return $state['tried_at'] !== null && $state['tried_at'] > now()->subMinutes(self::ALIVE_MINUTES)->getTimestamp()
            && $state['kind'] !== MailboxFailure::FOLDER && self::snapshot() !== null;
    }

    /** @return array{mailboxId: string, uidValidity: string, all: list<int>, at: string}|null of the folder in use */
    public static function snapshot(): ?array
    {
        return app(Inbox::class)->snapshot(self::account(), MailFolders::source());
    }

    /**
     * tried_at / ok_at / failing_since / next_at: timestamps; kind: why it fails (MailboxFailure); full: the disk is full;
     * failures: in a row; running: a run is (or died) at work since then
     *
     * @return array{running: ?int, tried_at: ?int, ok_at: ?int, failing_since: ?int, next_at: int, kind: string, failures: int, full: bool}
     */
    public static function state(): array
    {
        $state = Cache::get(self::key('state'));

        return (is_array($state) ? $state : []) + ['running' => null, 'tried_at' => null, 'ok_at' => null, 'failing_since' => null, 'next_at' => 0,
            'kind' => '', 'failures' => 0, 'full' => false];
    }

    /** «Έλεγχος τώρα»: the next minute's run does not wait */
    public static function askNow(): void
    {
        self::remember(['next_at' => 0]);
    }

    /** Turned on or off, another account or folder: what is known is of something else */
    public static function reset(): void
    {
        Cache::forget(self::key('state'));
    }

    /** The server answered (a run, or a user's «Ανανέωση» before the next try): the outage is over */
    public static function answered(): void
    {
        if (InboxMover::state()['failing_since'] !== null) {
            InboxMover::askNow();   // R5zk: the e-mails that wait are moved at the next minute
        }
        $since = self::state()['failing_since'];
        if ($since === null || ! self::enabled()) {
            return;
        }
        Log::info('inbox:sync: the mail server answers again (it did not since '.CarbonImmutable::createFromTimestamp($since, config('app.timezone'))->format('Y-m-d H:i').')');
        self::remember(['failing_since' => null, 'failures' => 0, 'kind' => '', 'next_at' => 0]);
    }

    /** @return int how many e-mails of the snapshot are not downloaded */
    public function missing(): int
    {
        $s = self::snapshot();

        return $s === null ? 0 : count($this->missingOf($s['mailboxId'], $s['uidValidity'], $s['all']));
    }

    /** One run, if it is time. @return string off | wait | ok | failed | stopped */
    public function run(): string
    {
        if (! self::enabled()) {
            return 'off';
        }
        if (self::state()['next_at'] > now()->getTimestamp()) {
            return 'wait';
        }
        if (app()->isDownForMaintenance()) {
            return 'stopped';
        }
        $this->lookAtTheLastRun();
        // written before the server is asked: a run that dies is also followed by a wait
        self::remember(['running' => now()->getTimestamp(), 'tried_at' => now()->getTimestamp(), 'next_at' => now()->addMinutes(self::RETRY[0])->getTimestamp()]);
        try {
            $done = $this->work();
        } catch (\Throwable $e) {
            $this->failed($e);

            return 'failed';
        }
        $this->worked($done);

        return $done ? 'ok' : 'stopped';
    }

    /** @return bool false: stopped before the end (time, disk, settings, maintenance) */
    private function work(): bool
    {
        $until = microtime(true) + self::RUN_SECONDS;
        [$account, $folder] = $box = [self::account(), MailFolders::source()];
        $mailbox = $this->connector->open($account, $folder);
        $all = $this->publish($mailbox, $account, $folder);
        // before anything is downloaded: on a full disk this is what makes room again
        $this->cache->keepOnly($mailbox->id(), $mailbox->uidValidity(), $all, self::GRACE);
        $this->cache->keepOnlyMailbox($mailbox->id());   // another folder or account was chosen: not for ever on the disk
        $missing = $this->missingOf($mailbox->id(), $mailbox->uidValidity(), $all);
        $skip = $this->skipped();
        $downloaded = 0;
        foreach (array_reverse($missing) as $uid) {
            if (isset($skip[$this->mark($mailbox, $uid)])) {
                continue;
            }
            if (microtime(true) > $until || app()->isDownForMaintenance() || ! self::enabled() || $box !== [self::account(), MailFolders::source()]) {
                return false;
            }
            if ($this->free() < self::MIN_FREE) {
                self::remember(['full' => true]);

                return false;
            }
            Cache::put(self::key('working'), $this->mark($mailbox, $uid), now()->addDay());
            foreach ($mailbox->fetchRaw([$uid], peek: true) as $got => $raw) {
                try {
                    $this->cache->put($mailbox->id(), $mailbox->uidValidity(), (int) $got, $raw);
                } catch (\Throwable $e) {   // our disk, not the mail server
                    Cache::forget(self::key('working'));
                    if (! self::state()['full']) {   // once, not at every check until someone makes room
                        report($e);
                    }
                    self::remember(['full' => true]);

                    return false;
                }
                $this->inbox->summary($mailbox->id(), $mailbox->uidValidity(), (int) $got, $raw);   // read once, here
                $downloaded++;
            }
            Cache::forget(self::key('working'));
            if (Cache::get(self::key('ended-once')) === $this->mark($mailbox, $uid)) {
                Cache::forget(self::key('ended-once'));
            }
            if ($downloaded % 10 === 0) {
                self::remember(['tried_at' => now()->getTimestamp()]);
            }
        }
        if ($downloaded > 0) {
            $this->publish($mailbox, $account, $folder);   // e-mails may have left (or come) during a long download
        }
        self::remember(['full' => false]);

        return true;
    }

    /** The folder listed now, for everybody. @return list<int> */
    private function publish(Mailbox $mailbox, string $account, string $folder): array
    {
        $validity = $mailbox->uidValidity();
        if ($validity === '' || $validity === '0') {
            throw new \RuntimeException('the mail server gave no UIDVALIDITY');   // keepOnly() would empty the cache
        }
        $all = $mailbox->uidsSince(InboxCount::since());
        $this->inbox->publish($account, $folder, $mailbox->id(), $validity, $all);

        return $all;
    }

    /** @param list<int> $all @return list<int> */
    private function missingOf(string $mailboxId, string $validity, array $all): array
    {
        return array_values(array_filter($all, fn (int $uid) => ! $this->cache->has($mailboxId, $validity, $uid)));
    }

    private function worked(bool $complete): void
    {
        $asked = self::state()['next_at'] === 0;   // «Έλεγχος τώρα» while it ran
        self::answered();
        $state = self::state();
        $every = WorkingHours::holds() || WorkingHours::days() === [] ? self::EVERY : self::EVERY_QUIET;
        $now = now();
        self::remember(['running' => null, 'tried_at' => $now->getTimestamp(), 'ok_at' => $now->getTimestamp(),
            // stopped by the time limit: goes on at once; by a full disk: at the usual time. From the minute's start: the
            // scheduler comes at the same second of each minute, and a run of a few seconds made «every 2» every 3
            'next_at' => ! $asked && ($complete || $state['full']) ? $now->startOfMinute()->addMinutes($every)->getTimestamp() : 0]);
    }

    private function failed(\Throwable $e): void
    {
        // the mark of the e-mail being read stays: if the server fails on the same one again, that e-mail is left out
        $state = self::state();
        $kind = $e instanceof MailFolderMissing ? MailboxFailure::FOLDER
            : MailboxFailure::kind($e, now()->getTimestamp() - (int) $state['running'], MailboxFailure::timeout());
        if ($state['failing_since'] === null) {   // once for an outage, not for every try of three hours
            Log::warning('inbox:sync: the mail server could not be read ('.$kind.'): '.$e->getMessage().'; tried again every few minutes');
        }
        $wait = self::RETRY[min($state['failures'], count(self::RETRY) - 1)];
        $now = now();
        self::remember(['running' => null, 'tried_at' => $now->getTimestamp(), 'failing_since' => $state['failing_since'] ?? $now->getTimestamp(), 'kind' => $kind,
            'failures' => $state['failures'] + 1, 'next_at' => $state['next_at'] === 0 ? 0 : $now->startOfMinute()->addMinutes($wait)->getTimestamp()]);
    }

    /**
     * What the last run left behind. The mark of the e-mail it was reading: it ended there (the server failed on it, or
     * the process died). Once can be an outage or a restart of the container; the second time in a row that e-mail is
     * left to «Ανανέωση» for a while. No such mark, but still «running» after its time limit: a server that sends a byte
     * now and then kept it in the listing until it was ended, which is an outage too.
     */
    private function lookAtTheLastRun(): void
    {
        $mark = Cache::pull(self::key('working'));
        $state = self::state();
        if (is_string($mark)) {
            if (Cache::pull(self::key('ended-once')) !== $mark) {
                Cache::put(self::key('ended-once'), $mark, now()->addDay());
            } else {
                Cache::put(self::key('skipped'), [$mark => now()->addMinutes(self::SKIP_MINUTES)->getTimestamp()] + $this->skipped(), now()->addMinutes(self::SKIP_MINUTES));
                Log::warning('inbox:sync: an e-mail ended two runs and is left out for '.self::SKIP_MINUTES.' minutes ('.$mark.')');
            }
        } elseif ($state['running'] !== null && now()->getTimestamp() - $state['running'] >= self::RUN_SECONDS) {
            if ($state['failing_since'] === null) {
                Log::warning('inbox:sync: the mail server kept a run waiting until its time limit; tried again every few minutes');
            }
            self::remember(['failing_since' => $state['failing_since'] ?? $state['running'], 'kind' => MailboxFailure::SLOW, 'failures' => $state['failures'] + 1]);
        }
    }

    /** @return array<string, int> */
    public function skipped(): array
    {
        $skipped = Cache::get(self::key('skipped'));

        return array_filter(is_array($skipped) ? $skipped : [], fn ($until) => $until > now()->getTimestamp());
    }

    private function mark(Mailbox $mailbox, int $uid): string
    {
        return $mailbox->id().' '.$mailbox->uidValidity().' '.$uid;
    }

    private function free(): float
    {
        // P21: the drive's real free space from the server's report (on Windows disk_free_space() measures Ubuntu's
        // virtual disk, its 1 TB maximum); as before without a recent one
        $free = self::$freeSpace !== null ? (self::$freeSpace)() : (\App\Services\Disks\HostDisks::freeFor(storage_path('app')) ?? @disk_free_space(storage_path('app')));

        return $free === false ? INF : (float) $free;
    }

    private static function account(): string
    {
        return (string) Config::getConfigValueOf('defaultImapEmail');
    }

    /** @param array<string, mixed> $change */
    private static function remember(array $change): void
    {
        Cache::forever(self::key('state'), $change + self::state());
    }

    /** A cache key (and the scheduler's mutex) of this application only */
    public static function key(string $what): string
    {
        $c = config('database.connections.'.config('database.default'));

        return 'inbox-sync:'.$what.':'.($c['host'] ?? '').'/'.($c['database'] ?? '');
    }
}
