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
use Carbon\CarbonImmutable;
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
 *  - what was sent is also remembered outside the database (the cache): a restored backup, whose rows say «pending»,
 *    does not send it again; and nothing is tried after GIVE_UP_HOURS;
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

    /** Times an address is refused «for now» before it is left */
    public const ATTEMPTS = 6;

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

        return $state['failing_since'] !== null && $state['next_at'] > now()->getTimestamp() && self::enabled();
    }

    public static function later(string $to): string
    {
        return "Η απόδειξη παραλαβής σε $to δεν στάλθηκε τώρα: ο διακομιστής αλληλογραφίας δεν τη δέχτηκε. Θα σταλεί αυτόματα.";
    }

    /** A send failed while a user waited. @return bool it will be sent later */
    public static function failed(OutgoingMail $outgoing, Protocol $protocol, string $to, ?string $emaildate, ?User $user): bool
    {
        if ($outgoing->lastFailure === SendFailure::REFUSED || ! self::enabled()) {
            return false;
        }
        if ($outgoing->lastFailure === SendFailure::UNSURE) {
            self::add($protocol, $to, $emaildate, $user, ReceiptRetry::CHECK, self::UNSURE_NOTE);

            return false;
        }
        if ($outgoing->lastFailure === SendFailure::SERVER) {
            self::silent((string) $outgoing->lastError);
        }

        return self::add($protocol, $to, $emaildate, $user, ReceiptRetry::PENDING, $outgoing->lastError);
    }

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

    /** Sent with the button, or with another save: nothing waits for this address any more; and the server answers */
    public static function sentByHand(Protocol $protocol, string $to): void
    {
        try {
            if (! self::hasTable()) {
                return;
            }
            ReceiptRetry::where('protocol_id', $protocol->id)->where('to_address', $to)
                ->whereIn('status', [ReceiptRetry::PENDING, ...ReceiptRetry::ATTENTION])
                ->update(['status' => ReceiptRetry::CLOSED, 'open_key' => null, 'finished_at' => now()]);
            self::answered();
        } catch (\Throwable $e) {
            report($e);   // the receipt was sent: never an error of the save
        }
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
            if ($outcome === SendFailure::SERVER || ($outcome === SendFailure::LATER && ++$inARow >= self::IN_A_ROW)) {
                self::silent((string) $this->outgoing->lastError);

                return 'failed';
            }
            if ($outcome === null) {
                $inARow = 0;
                self::answered();
            }
        }
        if (Cache::add(self::key('purged'), 1, now()->addDay())) {
            ReceiptRetry::whereNotIn('status', ReceiptRetry::WAITING)->where('finished_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        }

        return 'ok';
    }

    /** @return string|null SendFailure::*, null when sent or when there is nothing to send */
    private function send(int $id): ?string
    {
        // ours before the server is asked: a process that ends here leaves «sending», never sent again by itself
        if (ReceiptRetry::whereKey($id)->where('status', ReceiptRetry::PENDING)->update(['status' => ReceiptRetry::SENDING, 'next_try_at' => now()]) !== 1) {
            return null;
        }
        $row = ReceiptRetry::findOrFail($id);
        if (Cache::has(self::sentKey($row))) {
            $this->finish($row, ReceiptRetry::SENT);

            return null;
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

            return null;
        }
        if ($mail === null) {
            $this->finish($row, ReceiptRetry::FAILED, 'Το πρωτόκολλο διαγράφηκε πριν σταλεί η απόδειξη.');

            return null;
        }
        if ($this->outgoing->sendHtml($row->to_address, $mail['subject'], $mail['html'], null, $mail['inline'])) {
            Cache::put(self::sentKey($row), 1, now()->addDays(self::KEEP_DAYS));
            $this->finish($row, ReceiptRetry::SENT);
            $this->note($row);

            return null;
        }
        $error = (string) $this->outgoing->lastError;
        $failure = $this->outgoing->lastFailure;
        $attempts = $row->attempts + ($failure === SendFailure::LATER ? 1 : 0);
        match (true) {
            $failure === SendFailure::UNSURE => $this->finish($row, ReceiptRetry::CHECK, self::UNSURE_NOTE),
            $failure === SendFailure::REFUSED, $attempts >= self::ATTEMPTS => $this->finish($row, ReceiptRetry::FAILED, 'Ο διακομιστής αρνήθηκε την αποστολή: '.$error),
            default => ReceiptRetry::whereKey($row->id)->where('status', ReceiptRetry::SENDING)->update(['status' => ReceiptRetry::PENDING, 'attempts' => $attempts,
                // the server stopped at this one: next time the others first
                'next_try_at' => $failure === SendFailure::LATER ? now()->addMinutes(15 * $attempts) : now(), 'error' => mb_substr($error, 0, 500)]),
        };

        return $failure;
    }

    private function finish(ReceiptRetry $row, string $status, ?string $error = null): void
    {
        ReceiptRetry::whereKey($row->id)->where('status', ReceiptRetry::SENDING)
            ->update(['status' => $status, 'open_key' => null, 'error' => $error === null ? null : mb_substr($error, 0, 500), 'finished_at' => now()]);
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
        $n = $rows->update(['status' => $status, 'open_key' => null, 'error' => $error, 'finished_at' => now()]);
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
            'attempts' => 0, 'next_try_at' => null, 'error' => null, 'finished_at' => null, 'expires_at' => now()->addHours(self::GIVE_UP_HOURS)]) > 0;
    }

    /** «Να μη σταλεί» / «Εντάξει» */
    public static function close(int $id): bool
    {
        return ReceiptRetry::whereKey($id)->whereIn('status', [ReceiptRetry::PENDING, ...ReceiptRetry::ATTENTION])
            ->update(['status' => ReceiptRetry::CLOSED, 'open_key' => null, 'finished_at' => now()]) > 0;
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
        Cache::forever(self::key('state'), ['failing_since' => $state['failing_since'] ?? now()->getTimestamp(), 'failures' => $state['failures'] + 1,
            'next_at' => now()->startOfMinute()->addMinutes($wait)->getTimestamp()]);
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

    private static function sentKey(ReceiptRetry $row): string
    {
        return 'receipt-sent:'.$row->token;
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
