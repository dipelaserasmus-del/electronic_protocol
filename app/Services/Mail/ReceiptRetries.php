<?php

namespace App\Services\Mail;

use App\Models\Config;
use App\Models\Protocol;
use App\Models\ReceiptRetry;
use App\Models\User;
use App\Services\Archive\DetachedYears;
use App\Services\Audit\AuditLog;
use App\Services\OutgoingMail;
use App\Services\Protocols\ProtocolWriter;
use App\Services\Protocols\ReceiptMail;
use App\Support\Roles;
use App\Support\SchedulerHeartbeat;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * R5zl (owner, 2026-12-12): a receipt («απόδειξη παραλαβής») that could not be sent is sent by the scheduler once the
 * mail server answers (setting «Αυτόματη αποστολή αργότερα …», off by default). Only receipts. Rules:
 *  - only what was certainly not sent is tried again (SendFailure): an e-mail given whole to the server without an answer
 *    is «check», for a person; so is one whose process was ended while sending;
 *  - one waiting receipt per protocol and address (open_key, unique);
 *  - whoever sends a waiting one, the scheduler or a user with the button, claims its row first («sending»);
 *  - **at most once by itself**: each row needs a permit, kept outside the database (the cache) and used up before the
 *    server is asked. No permit, no sending: a restored backup, a database copied to another computer, a cleared cache, a crash
 *    in between all end in «check», for a person. Only a send that certainly did not happen gives the permit back;
 *  - one at a time for a protocol and address, whoever sends (alone());
 *  - nothing is tried after GIVE_UP_HOURS, or when nobody looked at them for AWAY_MINUTES;
 *  - the scheduler not running: nothing is promised, the user is warned as before;
 *  - the server silent: one attempt ends the run, the next one comes later, and meanwhile a save does not wait for it;
 *  - slowly: PER_RUN a minute, PER_HOUR, PER_DAY (sch.gr: 300 recipients an hour from abroad, 1600 from Greece, 2000 a day to
 *    other providers). The server refuses us (its limit, the login): nobody's receipt is tried for hours (BLOCKED_RETRY);
 *  - the receipt is made when it is sent, from the protocol as it is then; the protocol deleted: nothing is sent.
 * Read whatever the setting is now: turned off, what waits is still sent, or cancelled by an administrator.
 */
final class ReceiptRetries
{
    public const SETTING = 'receiptRetry';

    public const GIVE_UP_HOURS = 48;

    public const PER_RUN = 2;

    public const PER_HOUR = 60;

    public const PER_DAY = 300;

    public const RUN_SECONDS = 180;

    /** The process is ended then (the command): a row it was sending becomes «check» */
    public const HARD_LIMIT = 300;

    /** Seconds the server is given here, where nobody waits: a slow answer after the whole e-mail leaves us unsure */
    public const TIMEOUT = 60;

    /** Minutes to wait while the server does not answer */
    public const RETRY = [2, 5, 10, 15];

    /** Minutes to wait after the server refused us (SendFailure::BLOCKED) */
    public const BLOCKED_RETRY = [60, 180, 360];

    /** send(): the server was not asked */
    private const NOTHING = 'nothing';

    /** Refused one after the other, whatever the reason given: everybody stops, as after BLOCKED */
    public const IN_A_ROW = 2;

    /** Times an address is refused «for now» before a person is told, and the minutes before the next (twice as many after the second) */
    public const ATTEMPTS = 3;

    public const LATER_MINUTES = 60;

    /** Nobody looked at the waiting receipts for this long: nothing is sent by itself any more */
    public const AWAY_MINUTES = 15;

    public const KEEP_DAYS = 90;

    public function __construct(private OutgoingMail $outgoing) {}

    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf(self::SETTING) === '1' && self::hasTable();
    }

    /** The server did not answer a moment ago: a save puts its receipt here at once */
    public static function holding(): bool
    {
        $state = self::state();

        // and while the scheduler asks it again, which takes up to its time limit
        return $state['failing_since'] !== null && $state['next_at'] + self::TIMEOUT + 30 > now()->getTimestamp() && self::enabled() && self::schedulerRuns();
    }

    public static function later(string $to): string
    {
        return "Η απόδειξη παραλαβής σε $to δεν στάλθηκε τώρα: ο διακομιστής αλληλογραφίας δεν τη δέχτηκε. Θα σταλεί αυτόματα.";
    }

    /** Somebody will send them: the scheduler runs. Otherwise nothing is promised */
    private static function schedulerRuns(): bool
    {
        return SchedulerHeartbeat::alive() && SchedulerHeartbeat::paused() === null;
    }

    /**
     * One at a time for a protocol and address, whoever sends: two users, a user and the scheduler. The database's own lock:
     * it goes with the process that held it.
     *
     * @template T
     * @param \Closure(): T $work
     * @return T|null null: someone else is at it now, nothing was done
     */
    public static function alone(int $protocolId, string $to, \Closure $work): mixed
    {
        $name = 'receipt:'.sha1(self::key('lock').self::openKey($protocolId, $to));
        if ((int) (DB::selectOne('SELECT GET_LOCK(?, 0) AS got', [$name])->got ?? 0) !== 1) {
            return null;
        }
        try {
            return $work();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS freed', [$name]);
        }
    }

    /**
     * Before a user's own send: the receipt that waits for this address, if any, is this request's now, so the scheduler
     * cannot send it at the same moment. Whatever the setting is. sentByHand() or failed() gives it its end.
     *
     * @return ReceiptRetry|false|null false: it is being sent at this moment; null: none waits
     */
    public static function claim(Protocol $protocol, string $to): ReceiptRetry|false|null
    {
        if (! self::hasTable() || ($row = ReceiptRetry::where('open_key', self::openKey($protocol->id, $to))->first()) === null) {
            return null;
        }

        if (! self::take($row->id)) {
            return false;
        }
        // a person sends it now: whatever happens to this request, never by itself as well
        if (! self::usePermit($row->token)) {
            // without one nobody knows that it was not sent, and giveBack() must not make one
            self::settle(ReceiptRetry::whereKey($row->id)->where('status', ReceiptRetry::SENDING), ReceiptRetry::CHECK, self::NO_PERMIT_NOTE);

            return false;
        }

        return $row;
    }

    /** «sending» before the server is asked: a process that ends there leaves it so, and it is never sent again by itself */
    private static function take(int $id): bool
    {
        return ReceiptRetry::whereKey($id)->where('status', ReceiptRetry::PENDING)->update(['status' => ReceiptRetry::SENDING, 'next_try_at' => now()]) === 1;
    }

    /** The claimed row goes on waiting: nothing was sent */
    public static function giveBack(?ReceiptRetry $claim, bool $refused = false): void
    {
        if ($claim !== null && ! self::permit($claim->token)) {
            self::settle(ReceiptRetry::whereKey($claim->id)->where('status', ReceiptRetry::SENDING), ReceiptRetry::CHECK, self::NO_PERMIT_NOTE);
        } elseif ($claim !== null) {
            ReceiptRetry::whereKey($claim->id)->where('status', ReceiptRetry::SENDING)->update(['status' => ReceiptRetry::PENDING,
                'next_try_at' => $refused ? now()->addMinutes(self::LATER_MINUTES) : now()]);
        }
    }

    /**
     * After a user's own send that failed. @return bool it will be sent later by itself
     */
    public static function failed(OutgoingMail $outgoing, ?ReceiptRetry $claim, Protocol $protocol, string $to, ?string $emaildate, ?User $user): bool
    {
        $failure = $outgoing->lastFailure;
        $error = (string) $outgoing->lastError;
        $mine = $claim === null ? null : ReceiptRetry::whereKey($claim->id)->where('status', ReceiptRetry::SENDING);
        if ($failure === SendFailure::REFUSED) {
            $mine === null ?: self::settle($mine, ReceiptRetry::FAILED, self::REFUSED_NOTE.$error);
            self::brake($outgoing);

            return false;
        }
        if ($failure === SendFailure::UNSURE) {
            if ($mine !== null) {
                self::settle($mine, ReceiptRetry::CHECK, self::UNSURE_NOTE);
            } elseif (self::enabled()) {
                self::add($protocol, $to, $emaildate, $user, ReceiptRetry::CHECK, self::UNSURE_NOTE);
            }
        }
        self::brake($outgoing);
        if ($failure === SendFailure::UNSURE) {
            return false;
        }
        self::giveBack($claim, $failure === SendFailure::LATER);
        if (! self::schedulerRuns()) {
            return false;
        }

        return $claim !== null || (self::enabled() && self::add($protocol, $to, $emaildate, $user, ReceiptRetry::PENDING, $error, $failure === SendFailure::LATER));
    }

    private const NO_PERMIT_NOTE = 'Η εφαρμογή δεν μπορεί να βεβαιωθεί ότι δεν έχει ήδη σταλεί (π.χ. μετά από επαναφορά αντιγράφου ασφαλείας ή ενημέρωση).';

    private const REFUSED_NOTE = 'Ο διακομιστής αρνήθηκε την αποστολή: ';

    private const UNSURE_NOTE = 'Δεν είναι βέβαιο αν στάλθηκε: ο διακομιστής πήρε το email και δεν το επιβεβαίωσε.';

    /** @return bool it is written down (or was already); false: the table cannot be written, the user is told as before */
    public static function add(Protocol $protocol, string $to, ?string $emaildate, ?User $user, string $status = ReceiptRetry::PENDING, ?string $error = null, bool $refused = false): bool
    {
        $pending = $status === ReceiptRetry::PENDING;
        try {
            $open = self::openKey($protocol->id, $to);
            $token = (string) Str::uuid();
            if ($pending && ! self::anyWaiting()) {
                self::here();   // the first to wait: from now on the scheduler comes every minute
            }
            if ($pending && ! self::permit($token)) {
                return false;   // it could never be sent: the user is told now
            }
            ReceiptRetry::query()->insertOrIgnore(['token' => $token, 'open_key' => $pending ? $open : null, 'protocol_id' => $protocol->id,
                'label' => "{$protocol->protocolnum}/{$protocol->etos}", 'to_address' => mb_substr($to, 0, 320), 'email_date' => $emaildate,
                'user_id' => $user?->id, 'user_name' => $user === null ? null : mb_substr((string) $user->name, 0, 255), 'status' => $status,
                'attempts' => $refused ? 1 : 0, 'next_try_at' => $refused ? now()->addMinutes(self::LATER_MINUTES) : null,
                'error' => $error === null ? null : mb_substr($error, 0, 500), 'created_at' => now(),
                'expires_at' => now()->addHours(self::GIVE_UP_HOURS), 'finished_at' => $pending ? null : now()]);

            return ! $pending || ReceiptRetry::where('open_key', $open)->exists();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** A user's own send went: nothing waits for this address any more; and the server answers */
    public static function sentByHand(?ReceiptRetry $claim, Protocol $protocol, string $to): void
    {
        try {
            if (! self::hasTable()) {
                return;
            }
            if ($claim !== null) {
                self::settle(ReceiptRetry::whereKey($claim->id)->where('status', ReceiptRetry::SENDING), ReceiptRetry::CLOSED);
            }
            self::settle(ReceiptRetry::where('protocol_id', $protocol->id)->where('to_address', $to)
                ->whereIn('status', [ReceiptRetry::PENDING, ...ReceiptRetry::ATTENTION]), ReceiptRetry::CLOSED);
            self::answered();
        } catch (\Throwable $e) {
            report($e);   // the receipt was sent: never an error of the save
        }
    }

    /**
     * It waits for this address, but it may have been sent: no permit (a restored backup, a cleared cache), or nobody was here for
     * a while (wasAway()). The scheduler finds that out at its next run; a user's button may come first.
     */
    private static function doubt(int $protocolId, string $to): void
    {
        $row = ReceiptRetry::where('open_key', self::openKey($protocolId, $to))->where('status', ReceiptRetry::PENDING)->first();
        if ($row !== null && (! Cache::has(self::permitKey($row->token)) || self::isAway())) {
            self::settle(ReceiptRetry::whereKey($row->id)->where('status', ReceiptRetry::PENDING), ReceiptRetry::CHECK, self::NO_PERMIT_NOTE);
        }
    }

    private static function permitKey(string $token): string
    {
        return 'receipt-permit:'.$token;
    }

    private static function permit(string $token): bool
    {
        return Cache::put(self::permitKey($token), 1, now()->addHours(self::GIVE_UP_HOURS + 24)) && Cache::has(self::permitKey($token));
    }

    /** Used up: true once for each permit, and only when it is really gone (a disk that cannot be written keeps it) */
    private static function usePermit(string $token): bool
    {
        return Cache::pull(self::permitKey($token)) !== null && ! Cache::has(self::permitKey($token));
    }

    /**
     * These rows no longer wait, and their permits are gone: a restored backup, where they still wait, does not send them.
     *
     * @param \Illuminate\Database\Eloquent\Builder<ReceiptRetry> $rows with the status they must still have
     */
    private static function settle($rows, string $status, ?string $error = null): int
    {
        $tokens = (clone $rows)->pluck('token', 'id');
        if ($tokens->isEmpty()) {
            return 0;
        }
        foreach ($tokens as $token) {
            Cache::forget(self::permitKey($token));
        }

        return $rows->whereIn('id', $tokens->keys())->update(['status' => $status, 'open_key' => null,
            'error' => $error === null ? null : mb_substr($error, 0, 500), 'finished_at' => now()]);
    }

    /** @return string none | wait | ok | failed | stopped */
    public function run(): string
    {
        if (! self::anyWaiting()) {
            return 'none';
        }
        $this->wasAway();
        self::cutOff();
        $this->giveUp();
        if (self::state()['next_at'] > now()->getTimestamp()) {
            return 'wait';
        }
        $room = min(self::PER_RUN, RateLimiter::remaining(self::key('hour'), self::PER_HOUR), RateLimiter::remaining(self::key('day'), self::PER_DAY));
        $until = microtime(true) + self::RUN_SECONDS;
        $rows = $room <= 0 ? [] : ReceiptRetry::where('status', ReceiptRetry::PENDING)
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))
            ->orderBy('attempts')->orderBy('next_try_at')->orderBy('id')->limit($room)->pluck('id');
        foreach ($rows as $id) {
            if (app()->isDownForMaintenance() || microtime(true) > $until) {
                return 'stopped';
            }
            $outcome = $this->send($id);
            if ($outcome === null) {
                self::answered();
            } elseif ($outcome !== self::NOTHING && self::brake($this->outgoing)) {
                return 'failed';
            }
        }
        if (Cache::add(self::key('purged'), 1, now()->addDay())) {
            ReceiptRetry::whereNotIn('status', ReceiptRetry::WAITING)->where('finished_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        }

        return 'ok';
    }

    /**
     * After every send that failed, a user's or the scheduler's: does everybody stop, and for how long?
     *
     * @return bool true: nothing is asked of the server for a while
     */
    private static function brake(OutgoingMail $outgoing): bool
    {
        if (! self::enabled() && ! self::anyWaiting()) {
            return false;   // off: as if there were none
        }
        $error = (string) $outgoing->lastError;
        if (in_array($outgoing->lastFailure, [SendFailure::SERVER, SendFailure::UNSURE], true)) {
            self::silent($error, $outgoing->lastAboutUs);   // unsure too: it would do the same with the next ones

            return true;
        }
        // refused, or «later»: one may be a wrong address; about the account, or two in a row for whatever reason, is not
        $refused = (int) Cache::get(self::key('refused'), 0) + 1;
        Cache::put(self::key('refused'), $refused, now()->addDay());
        if ($outgoing->lastFailure === SendFailure::BLOCKED || $outgoing->lastAboutUs || $refused >= self::IN_A_ROW) {
            self::silent($error, true);

            return true;
        }
        self::answered(false);

        return false;
    }

    /** The scheduler was here: every minute while a receipt waits */
    private static function here(): void
    {
        Cache::put(self::key('here'), now()->getTimestamp(), now()->addDays(3));
    }

    /**
     * Nobody was here for a while though receipts waited: the server was off, or the whole computer (database and cache together)
     * was put back to an older state, where a receipt sent since still waits. They cannot be told apart: a person decides.
     */
    private function wasAway(): void
    {
        $away = self::isAway();
        self::here();
        if ($away) {
            self::leave(ReceiptRetry::where('status', ReceiptRetry::PENDING), ReceiptRetry::CHECK, self::NO_PERMIT_NOTE);
        }
    }

    private static function isAway(): bool
    {
        return (int) Cache::get(self::key('here'), 0) < now()->subMinutes(self::AWAY_MINUTES)->getTimestamp();
    }

    /** legacy:export: the office may send them by hand in the old version; back here they are a person's to decide */
    public static function forgetPermits(): void
    {
        if (self::hasTable()) {
            ReceiptRetry::whereIn('status', ReceiptRetry::WAITING)->pluck('token')->each(fn ($token) => Cache::forget(self::permitKey($token)));
        }
    }

    /** @return string|null SendFailure::*, null when sent, NOTHING when the server was not asked */
    private function send(int $id): ?string
    {
        $row = ReceiptRetry::find($id);

        return $row === null ? self::NOTHING : self::alone($row->protocol_id, $row->to_address, fn () => $this->sendAlone($row)) ?? $this->sent($id);
    }

    /** alone() gives null for «sent» and for «someone else is at it»: the row tells them apart */
    private function sent(int $id): ?string
    {
        return ReceiptRetry::whereKey($id)->value('status') === ReceiptRetry::SENT ? null : self::NOTHING;
    }

    private function sendAlone(ReceiptRetry $row): ?string
    {
        if (! self::take($row->id)) {
            return self::NOTHING;
        }
        $protocol = Protocol::allYears()->find($row->protocol_id);
        try {
            if ($protocol !== null) {
                DetachedYears::assertProtocolWritable($protocol);
            }
            $mail = $protocol === null ? null : ReceiptMail::build($protocol, $row->email_date, $row->user_name);
        } catch (\Throwable $e) {
            report($e);
            $this->finish($row, ReceiptRetry::FAILED, $e->getMessage());

            return self::NOTHING;
        }
        if ($mail === null) {
            $this->finish($row, ReceiptRetry::FAILED, 'Το πρωτόκολλο διαγράφηκε πριν σταλεί η απόδειξη.');

            return self::NOTHING;
        }
        if (! self::usePermit($row->token)) {
            $this->finish($row, ReceiptRetry::CHECK, self::NO_PERMIT_NOTE);

            return self::NOTHING;
        }
        RateLimiter::hit(self::key('hour'), 3600);   // each try counts, also one that fails
        RateLimiter::hit(self::key('day'), 86400);
        Mail::purge((string) config('mail.default'));   // a conversation of its own for each: nothing left over from the one before
        $from = (string) config('mail.from.address');
        if ($this->outgoing->sendHtml($row->to_address, $mail['subject'], $mail['html'], null, $mail['inline'], 'receipt.'.$row->token.'@'.(substr((string) strrchr($from, '@'), 1) ?: 'localhost'))) {
            try {   // what was not sent, or was in doubt, for this address before: it has its receipt now
                self::settle(ReceiptRetry::where('protocol_id', $row->protocol_id)->where('to_address', $row->to_address)->whereIn('status', ReceiptRetry::ATTENTION), ReceiptRetry::CLOSED);
            } catch (\Throwable $e) {
                report($e);
            }
            $this->finish($row, ReceiptRetry::SENT);
            $this->note($row);

            return null;
        }
        $error = (string) $this->outgoing->lastError;
        $failure = $this->outgoing->lastFailure;
        $attempts = $row->attempts + ($failure === SendFailure::LATER ? 1 : 0);
        if (! in_array($failure, [SendFailure::UNSURE, SendFailure::REFUSED], true) && ! self::permit($row->token)) {
            $failure = SendFailure::UNSURE;   // certainly not sent, but it could not be sent later either: a person
        }
        match (true) {
            $failure === SendFailure::UNSURE => $this->finish($row, ReceiptRetry::CHECK, self::UNSURE_NOTE),
            $failure === SendFailure::REFUSED, $attempts >= self::ATTEMPTS => $this->finish($row, ReceiptRetry::FAILED, self::REFUSED_NOTE.$error),
            default => ReceiptRetry::whereKey($row->id)->where('status', ReceiptRetry::SENDING)->update(['status' => ReceiptRetry::PENDING, 'attempts' => $attempts,
                // the server stopped at this one: next time the others first
                'next_try_at' => $failure === SendFailure::LATER ? now()->addMinutes(self::LATER_MINUTES * $attempts) : now(), 'error' => mb_substr($error, 0, 500)]),
        };

        return $failure;
    }

    private function finish(ReceiptRetry $row, string $status, ?string $error = null): void
    {
        self::settle(ReceiptRetry::whereKey($row->id)->where('status', ReceiptRetry::SENDING), $status, $error);
        if (in_array($status, ReceiptRetry::ATTENTION, true)) {
            Log::warning("receipts:retry: the receipt of row {$row->id} of receipt_retries was not sent or may have been ($status); it is listed in Ρυθμίσεις → Ειδοποιήσεις");
        }
    }

    /** Παρατηρήσεις, as after the button; a colleague may be saving the protocol now */
    private function note(ReceiptRetry $row): void
    {
        try {
            AuditLog::asSystem(fn () => DB::transaction(function () use ($row) {
                $protocol = Protocol::allYears()->whereKey($row->protocol_id)->lockForUpdate()->first();
                if ($protocol !== null) {
                    $note = now()->format('d/m/Y H:i:s')." απόδειξη παραλαβής σε {$row->to_address}";
                    $protocol->paratiriseis = ($protocol->paratiriseis ? $protocol->paratiriseis.', ' : '').$note;
                    ProtocolWriter::saveNote($protocol);
                }
            }));
        } catch (\Throwable $e) {
            report($e);   // sent all the same
        }
    }

    /** A process that ended while the server was being asked. Also before a user's own send: the scheduler may not be running */
    public static function cutOff(): void
    {
        if (! self::hasTable()) {
            return;
        }
        self::leave(ReceiptRetry::where('status', ReceiptRetry::SENDING)->where('next_try_at', '<', now()->subSeconds(self::HARD_LIMIT + 60)), ReceiptRetry::CHECK, self::UNSURE_NOTE);
    }

    private function giveUp(): void
    {
        self::leave(ReceiptRetry::where('status', ReceiptRetry::PENDING)->where('expires_at', '<', now()), ReceiptRetry::FAILED,
            'Δεν στάλθηκε μέσα σε '.self::GIVE_UP_HOURS.' ώρες.');
    }

    private static function leave($rows, string $status, string $error): void
    {
        $n = self::settle($rows, $status, $error);
        if ($n > 0) {
            Log::warning("receipts:retry: $n receipt(s) are no longer tried ($status); they are listed in Ρυθμίσεις → Ειδοποιήσεις");
        }
    }

    /** «Αποστολή ξανά», by an administrator who looked at it */
    public static function retry(int $id): bool
    {
        $row = ReceiptRetry::find($id);
        if ($row === null || ! in_array($row->status, ReceiptRetry::ATTENTION, true)) {
            return false;
        }
        $open = self::openKey($row->protocol_id, $row->to_address);
        if (ReceiptRetry::where('open_key', $open)->exists()) {
            return self::close($id);   // another one waits for the same address
        }
        $token = (string) Str::uuid();
        if (! self::permit($token)) {
            return false;
        }

        if (! self::anyWaiting()) {
            self::here();   // as add(): a person asked now, nobody was away
        }

        // Z54 (Codex review R08): two administrators pressing «Αποστολή ξανά» at once on two rows for the same protocol
        // and address both pass the check above; the second UPDATE then meets the unique open_key. It is the same as
        // that check: the other one waits, this row is closed. Either way a permit not given to a row is taken back.
        try {
            $updated = ReceiptRetry::whereKey($id)->whereIn('status', ReceiptRetry::ATTENTION)->update(['status' => ReceiptRetry::PENDING, 'open_key' => $open,
                'token' => $token, 'attempts' => 0, 'next_try_at' => null, 'error' => null, 'finished_at' => null, 'expires_at' => now()->addHours(self::GIVE_UP_HOURS)]) > 0;
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            Cache::forget(self::permitKey($token));

            return self::close($id);
        }
        if (! $updated) {
            Cache::forget(self::permitKey($token));
        }

        return $updated;
    }

    /** «Να μη σταλεί» / «Εντάξει» */
    public static function close(int $id): bool
    {
        return self::settle(ReceiptRetry::whereKey($id)->whereIn('status', [ReceiptRetry::PENDING, ...ReceiptRetry::ATTENTION]), ReceiptRetry::CLOSED) > 0;
    }

    public static function anyWaiting(): bool
    {
        return self::hasTable() && ReceiptRetry::whereIn('status', ReceiptRetry::WAITING)->exists();
    }

    public static function countWaiting(): int
    {
        return self::hasTable() ? ReceiptRetry::whereIn('status', ReceiptRetry::WAITING)->count() : 0;
    }

    /** @return Collection<int, ReceiptRetry> for the administrator: what waits and what needs a look */
    public static function open(): Collection
    {
        return self::hasTable() ? ReceiptRetry::whereIn('status', [...ReceiptRetry::WAITING, ...ReceiptRetry::ATTENTION])->orderBy('id')->limit(200)->get() : collect();
    }

    /**
     * Not sent after all, though the user was told it would be: for the inbox page of who asked for it, and of those who manage
     * the protocols
     *
     * @return Collection<int, ReceiptRetry>
     */
    public static function attentionFor(User $user): Collection
    {
        return self::hasTable() ? ReceiptRetry::whereIn('status', ReceiptRetry::ATTENTION)
            ->when(! Roles::managesProtocols($user), fn ($q) => $q->where('user_id', $user->id))->orderByDesc('id')->limit(20)->get() : collect();
    }

    /**
     * The application sent it by itself, or may have: a page opened before does not know. The user is asked before a second one.
     *
     * @return string|null what to tell them
     */
    public static function alreadySent(int $protocolId, string $to): ?string
    {
        if (! self::hasTable()) {
            return null;
        }
        self::doubt($protocolId, $to);
        $row = ReceiptRetry::where('protocol_id', $protocolId)->where('to_address', $to)
            ->whereIn('status', [ReceiptRetry::SENT, ReceiptRetry::CHECK])->orderByDesc('id')->first();
        if ($row === null) {
            return null;
        }

        return ($row->status === ReceiptRetry::SENT ? "Η απόδειξη σε $to στάλθηκε ήδη από την εφαρμογή στις {$row->finished_at->format('d/m/Y H:i')}."
            : "Η απόδειξη σε $to μπορεί να έχει ήδη σταλεί.").' Για να σταλεί και δεύτερη φορά, πατήστε ξανά «Αποστολή».';
    }

    /** The page may say that a waiting one will be sent */
    public static function willBeSent(ReceiptRetry $row): bool
    {
        return in_array($row->status, ReceiptRetry::WAITING, true) && self::schedulerRuns() && $row->expires_at->isFuture();
    }

    /** @return Collection<int, ReceiptRetry> the same, of one protocol, for its page */
    public static function of(int $protocolId): Collection
    {
        return self::hasTable() ? ReceiptRetry::where('protocol_id', $protocolId)->whereIn('status', [...ReceiptRetry::WAITING, ...ReceiptRetry::ATTENTION])->orderBy('id')->get() : collect();
    }

    private static function silent(string $error, bool $blocked = false): void
    {
        $state = self::state();
        if ($state['failing_since'] === null) {
            Log::warning('receipts:retry: receipts wait, the outgoing mail server could not be used: '.$error.'; tried again every few minutes');
        }
        $steps = $blocked ? self::BLOCKED_RETRY : self::RETRY;
        $blocks = (int) Cache::get(self::key('blocks'), 0);   // kept through a success in between: the pauses grow
        if ($blocked) {
            Cache::put(self::key('blocks'), $blocks + 1, now()->addDay());
        }
        $wait = $steps[min($blocked ? $blocks : $state['failures'], count($steps) - 1)];
        $next = now()->startOfMinute()->addMinutes($wait)->getTimestamp();
        if ($state['blocked'] && $state['next_at'] > $next) {   // a request that had begun before the pause does not shorten it
            return;
        }
        // not for ever: with nothing left to send nobody would ask the server again, and the page would go on saying it is silent
        Cache::put(self::key('state'), ['failing_since' => $state['failing_since'] ?? now()->getTimestamp(), 'failures' => $state['failures'] + 1,
            'blocked' => $blocked || ($state['blocked'] && $state['next_at'] > now()->getTimestamp()), 'next_at' => $next], now()->addMinutes($wait + 60));
    }

    private static function answered(bool $accepted = true): void
    {
        if ($accepted) {
            Cache::forget(self::key('refused'));
        }
        $state = self::state();
        if ($state['failing_since'] !== null && ! ($state['blocked'] && $state['next_at'] > now()->getTimestamp())) {
            Log::info('receipts:retry: the outgoing mail server answers again');
            Cache::forget(self::key('state'));
        }
    }

    public static function askNow(): void
    {
        foreach (['state', 'refused', 'blocks'] as $key) {
            Cache::forget(self::key($key));
        }
    }

    /** @return array{failing_since: ?int, failures: int, next_at: int, blocked: bool} */
    public static function state(): array
    {
        $state = Cache::get(self::key('state'));

        return (is_array($state) ? $state : []) + ['failing_since' => null, 'failures' => 0, 'next_at' => 0, 'blocked' => false];
    }

    private static function openKey(int $protocolId, string $to): string
    {
        return $protocolId.':'.sha1(mb_strtolower($to));
    }

    /** Names the database: the demo and the real copy share the cache folder (as InboxSync::key) */
    public static function key(string $what): string
    {
        $c = config('database.connections.'.config('database.default'));

        return 'receipt-retries:'.$what.':'.($c['host'] ?? '').'/'.($c['database'] ?? '');
    }

    private static ?bool $table = null;

    /** New code before `migrate`: as if there were none */
    private static function hasTable(): bool
    {
        if (self::$table === true) {
            return true;
        }
        try {
            ReceiptRetry::query()->limit(1)->value('id');

            return self::$table = true;
        } catch (QueryException) {
            return false;
        }
    }
}
