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
use Illuminate\Support\Str;

/**
 * R5zl (owner, 2026-12-12): a receipt («απόδειξη παραλαβής») that could not be sent is sent by the scheduler once the
 * mail server answers (setting «Αυτόματη αποστολή αργότερα …», off by default). Only receipts. Rules:
 *  - only what was certainly not sent is tried again (SendFailure): an e-mail given whole to the server without an answer
 *    is «check», for a person; so is one whose process was ended while sending;
 *  - one waiting receipt per protocol and address (open_key, unique);
 *  - whoever sends a waiting one, the scheduler or a user with the button, claims its row first («sending»);
 *  - what was sent, closed or left is also remembered outside the database (the cache): a restored backup, whose rows say
 *    «pending», does not send it again; and nothing is tried after GIVE_UP_HOURS;
 *  - the scheduler not running: nothing is promised, the user is warned as before;
 *  - the server silent: one attempt ends the run, the next one comes later, and meanwhile a save does not wait for it;
 *  - slowly: PER_RUN a minute, PER_HOUR an hour (sch.gr: 300 recipients an hour from abroad, 1600 from Greece);
 *  - the receipt is made when it is sent, from the protocol as it is then; the protocol deleted: nothing is sent.
 * Read whatever the setting is now: turned off, what waits is still sent, or cancelled by an administrator.
 */
final class ReceiptRetries
{
    public const SETTING = 'receiptRetry';

    public const GIVE_UP_HOURS = 48;

    public const PER_RUN = 10;

    public const PER_HOUR = 120;

    public const RUN_SECONDS = 180;

    /** The process is ended then (the command): a row it was sending becomes «check» */
    public const HARD_LIMIT = 300;

    /** Seconds the server is given here, where nobody waits: a slow answer after the whole e-mail leaves us unsure */
    public const TIMEOUT = 60;

    /** Minutes to wait while the server does not answer */
    public const RETRY = [2, 5, 10, 15];

    /** send(): the server was not asked */
    private const NOTHING = 'nothing';

    /** Refused «for now» one after the other: it is the server's limit, not the addresses */
    public const IN_A_ROW = 3;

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
     * Before a user's own send: the receipt that waits for this address, if any, is this request's now, so the scheduler
     * cannot send it at the same moment. Whatever the setting is. afterHand() gives it its end.
     *
     * @return ReceiptRetry|false|null false: it is being sent at this moment; null: none waits
     */
    public static function claim(Protocol $protocol, string $to): ReceiptRetry|false|null
    {
        if (! self::hasTable() || ($row = ReceiptRetry::where('open_key', self::openKey($protocol->id, $to))->first()) === null) {
            return null;
        }

        return self::take($row->id) ? $row : false;
    }

    /** «sending» before the server is asked: a process that ends there leaves it so, and it is never sent again by itself */
    private static function take(int $id): bool
    {
        return ReceiptRetry::whereKey($id)->where('status', ReceiptRetry::PENDING)->update(['status' => ReceiptRetry::SENDING, 'next_try_at' => now()]) === 1;
    }

    /** The claimed row goes on waiting: nothing was sent */
    public static function giveBack(?ReceiptRetry $claim): void
    {
        if ($claim !== null) {
            ReceiptRetry::whereKey($claim->id)->where('status', ReceiptRetry::SENDING)->update(['status' => ReceiptRetry::PENDING, 'next_try_at' => now()]);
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
            self::answered();

            return false;
        }
        if ($failure === SendFailure::UNSURE) {
            if ($mine !== null) {
                self::settle($mine, ReceiptRetry::CHECK, self::UNSURE_NOTE);
            } elseif (self::enabled()) {
                self::add($protocol, $to, $emaildate, $user, ReceiptRetry::CHECK, self::UNSURE_NOTE);
            }
        }
        if (in_array($failure, [SendFailure::SERVER, SendFailure::UNSURE], true) && self::enabled()) {
            self::silent($error);
        }
        if ($failure === SendFailure::UNSURE) {
            return false;
        }
        self::giveBack($claim);
        if (! self::schedulerRuns()) {
            return false;
        }

        return $claim !== null || (self::enabled() && self::add($protocol, $to, $emaildate, $user, ReceiptRetry::PENDING, $error));
    }

    private const REFUSED_NOTE = 'Ο διακομιστής αρνήθηκε την αποστολή: ';

    private const UNSURE_NOTE = 'Δεν είναι βέβαιο αν στάλθηκε: ο διακομιστής πήρε το email και δεν το επιβεβαίωσε.';

    /** @return bool it is written down (or was already); false: the table cannot be written, the user is told as before */
    public static function add(Protocol $protocol, string $to, ?string $emaildate, ?User $user, string $status = ReceiptRetry::PENDING, ?string $error = null): bool
    {
        $pending = $status === ReceiptRetry::PENDING;
        try {
            $open = self::openKey($protocol->id, $to);
            ReceiptRetry::query()->insertOrIgnore(['token' => (string) Str::uuid(), 'open_key' => $pending ? $open : null, 'protocol_id' => $protocol->id,
                'label' => "{$protocol->protocolnum}/{$protocol->etos}", 'to_address' => mb_substr($to, 0, 320), 'email_date' => $emaildate,
                'user_id' => $user?->id, 'user_name' => $user === null ? null : mb_substr((string) $user->name, 0, 255), 'status' => $status,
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
            self::settle(ReceiptRetry::where('protocol_id', $protocol->id)->where('to_address', $to)->whereIn('status', ReceiptRetry::ATTENTION), ReceiptRetry::CLOSED);
            self::answered();
        } catch (\Throwable $e) {
            report($e);   // the receipt was sent: never an error of the save
        }
    }

    /**
     * These rows no longer wait. Also said outside the database: a restored backup, where they still do, does not send them.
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
            Cache::put('receipt-settled:'.$token, $status, now()->addDays(self::KEEP_DAYS));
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
        $this->cutOff();
        $this->giveUp();
        if (self::state()['next_at'] > now()->getTimestamp()) {
            return 'wait';
        }
        $room = min(self::PER_RUN, self::PER_HOUR - ReceiptRetry::where('status', ReceiptRetry::SENT)->where('finished_at', '>', now()->subHour())->count());
        $until = microtime(true) + self::RUN_SECONDS;
        $inARow = 0;
        $rows = $room <= 0 ? [] : ReceiptRetry::where('status', ReceiptRetry::PENDING)
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))
            ->orderBy('attempts')->orderBy('next_try_at')->orderBy('id')->limit($room)->pluck('id');
        foreach ($rows as $id) {
            if (app()->isDownForMaintenance() || microtime(true) > $until) {
                return 'stopped';
            }
            $outcome = $this->send($id);
            // unsure too: one that took the whole e-mail and did not answer would do the same with the next ones
            if ($outcome === SendFailure::SERVER || $outcome === SendFailure::UNSURE || ($outcome === SendFailure::LATER && ++$inARow >= self::IN_A_ROW)) {
                self::silent((string) $this->outgoing->lastError);

                return 'failed';
            }
            if ($outcome === null || $outcome === SendFailure::REFUSED) {
                $inARow = 0;
                self::answered();
            }
        }
        if (Cache::add(self::key('purged'), 1, now()->addDay())) {
            ReceiptRetry::whereNotIn('status', ReceiptRetry::WAITING)->where('finished_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        }

        return 'ok';
    }

    /** @return string|null SendFailure::*, null when sent, NOTHING when the server was not asked */
    private function send(int $id): ?string
    {
        if (! self::take($id)) {
            return self::NOTHING;
        }
        $row = ReceiptRetry::findOrFail($id);
        $settled = Cache::get('receipt-settled:'.$row->token);
        if (is_string($settled)) {   // a backup was restored since
            $this->finish($row, $settled);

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
        if ($this->outgoing->sendHtml($row->to_address, $mail['subject'], $mail['html'], null, $mail['inline'])) {
            $this->finish($row, ReceiptRetry::SENT);
            $this->note($row);

            return null;
        }
        $error = (string) $this->outgoing->lastError;
        $failure = $this->outgoing->lastFailure;
        $attempts = $row->attempts + ($failure === SendFailure::LATER ? 1 : 0);
        match (true) {
            $failure === SendFailure::UNSURE => $this->finish($row, ReceiptRetry::CHECK, self::UNSURE_NOTE),
            $failure === SendFailure::REFUSED => $this->finish($row, ReceiptRetry::FAILED, self::REFUSED_NOTE.$error),
            default => ReceiptRetry::whereKey($row->id)->where('status', ReceiptRetry::SENDING)->update(['status' => ReceiptRetry::PENDING, 'attempts' => $attempts,
                // the server stopped at this one: next time the others first
                'next_try_at' => $failure === SendFailure::LATER ? now()->addMinutes(min(120, 15 * $attempts)) : now(), 'error' => mb_substr($error, 0, 500)]),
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

    /** A process that ended while the server was being asked */
    private function cutOff(): void
    {
        $this->leave(ReceiptRetry::where('status', ReceiptRetry::SENDING)->where('next_try_at', '<', now()->subSeconds(self::HARD_LIMIT + 60)), ReceiptRetry::CHECK, self::UNSURE_NOTE);
    }

    private function giveUp(): void
    {
        $this->leave(ReceiptRetry::where('status', ReceiptRetry::PENDING)->where('expires_at', '<', now()), ReceiptRetry::FAILED,
            'Δεν στάλθηκε μέσα σε '.self::GIVE_UP_HOURS.' ώρες.');
    }

    private function leave($rows, string $status, string $error): void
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
        self::askNow();

        return ReceiptRetry::whereKey($id)->whereIn('status', ReceiptRetry::ATTENTION)->update(['status' => ReceiptRetry::PENDING, 'open_key' => $open,
            'token' => (string) Str::uuid(), 'attempts' => 0, 'next_try_at' => null, 'error' => null, 'finished_at' => null, 'expires_at' => now()->addHours(self::GIVE_UP_HOURS)]) > 0;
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

    private static function silent(string $error): void
    {
        $state = self::state();
        if ($state['failing_since'] === null) {
            Log::warning('receipts:retry: receipts wait, the outgoing mail server could not be used: '.$error.'; tried again every few minutes');
        }
        $wait = self::RETRY[min($state['failures'], count(self::RETRY) - 1)];
        // not for ever: with nothing left to send nobody would ask the server again, and the page would go on saying it is silent
        Cache::put(self::key('state'), ['failing_since' => $state['failing_since'] ?? now()->getTimestamp(), 'failures' => $state['failures'] + 1,
            'next_at' => now()->startOfMinute()->addMinutes($wait)->getTimestamp()], now()->addHour());
    }

    private static function answered(): void
    {
        if (self::state()['failing_since'] !== null) {
            Log::info('receipts:retry: the outgoing mail server answers again');
            Cache::forget(self::key('state'));
        }
    }

    public static function askNow(): void
    {
        Cache::forget(self::key('state'));
    }

    /** @return array{failing_since: ?int, failures: int, next_at: int} */
    public static function state(): array
    {
        $state = Cache::get(self::key('state'));

        return (is_array($state) ? $state : []) + ['failing_since' => null, 'failures' => 0, 'next_at' => 0];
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
