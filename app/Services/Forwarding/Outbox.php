<?php

namespace App\Services\Forwarding;

use App\Models\Forward;
use App\Models\ForwardBatch;
use App\Models\ForwardRecipient;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Audit\AuditLog;
use App\Services\Contacts\Directory;
use App\Services\Mail\ReceiptRetries;
use App\Services\Mail\SendFailure;
use App\Support\ContactsMode;
use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use App\Support\Roles;
use App\Support\SchedulerHeartbeat;
use App\Support\TextInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * FR04 (owner, 2026-12-22): e-mails someone forwards wait here and the scheduler sends them (forwards:send, every minute): nobody waits
 * for the mail server. The rules of the receipts (R5zl, ReceiptRetries) hold:
 *  - nothing goes in without a person (add()), who may take it back until the scheduler has it (cancel());
 *  - **at most once by itself**: a batch is claimed («sending») and its permit, kept outside the database, used up before the server is
 *    asked. No permit (a restored backup, a cleared cache), a process that ended while sending, an e-mail given to the server without an
 *    answer, nobody here for a while: «check», for a person;
 *  - a server that is silent or refuses the account is left alone for a while (SendingPause); nothing is tried after GIVE_UP_HOURS;
 * and for many recipients:
 *  - messages of at most «forwardPerMessage» recipients, who do not see each other; the limits count recipients (ForwardLimits);
 *  - an address the server does not take is set aside and shown, and the others get the e-mail;
 *  - forwards to a few people go before those to many.
 * Turned off (ContactsMode), nothing goes in; what waits is sent or cancelled, as the administrator chose then.
 */
final class Outbox
{
    public const GIVE_UP_HOURS = 48;

    /** The scheduler's process is ended then (the command): the batch it was sending becomes «check» */
    public const HARD_LIMIT = 600;

    /** No new batch is begun after so many seconds of a run */
    public const RUN_SECONDS = 240;

    /** Seconds the server is given for each answer; nobody waits here */
    public const TIMEOUT = 90;

    /** Nobody looked at what waits for this long: nothing is sent by itself any more */
    public const AWAY_MINUTES = 15;

    /** So many wrong addresses in one go look like a list bought somewhere: a pause, then the rest */
    public const MAX_REFUSED = 20;

    /** Times an address is refused «for now» before a person is told, and the minutes in between */
    public const TRIES = 3;

    public const LATER_MINUTES = 60;

    /** Whom one forward may go to */
    public const MAX_RECIPIENTS = 2000;

    /** The copy of an e-mail nobody looked at (not sent, or not known) is kept for a new try for so many days */
    public const KEEP_DAYS = 30;

    private const NO_PERMIT = 'Η εφαρμογή δεν μπορεί να βεβαιωθεί ότι δεν έχει ήδη σταλεί (π.χ. μετά από διακοπή του υπολογιστή ή επαναφορά αντιγράφου ασφαλείας).';

    private const UNSURE = 'Δεν είναι βέβαιο αν στάλθηκε: ο διακομιστής πήρε το e-mail και δεν το επιβεβαίωσε.';

    private const NO_COPY = 'Η εφαρμογή δεν έχει πια το e-mail για να το στείλει.';

    /**
     * Into the outbox. The same e-mail to the same people while it waits (a second click): the one that waits.
     *
     * @param list<array{address: string, name?: ?string, contact_id?: ?int, linked?: bool}> $recipients linked: the protocol's link in their e-mail
     * @param array{note?: ?string, groups?: list<string>, protocol?: ?Protocol, from?: ?string} $more from: who had sent it, when $raw does not say
     *
     * @throws ForwardRefused nothing was written; the message says why
     */
    public static function add(User $user, string $raw, string $subject, array $recipients, array $more = []): Forward
    {
        $people = self::check($user, $recipients);
        $protocol = $more['protocol'] ?? null;
        $subject = mb_substr(self::line($subject), 0, 500);
        $note = trim((string) ($more['note'] ?? ''));
        $source = self::sourceKey($raw);
        // the e-mail by its bytes, not by the Message-ID its sender wrote (FR07); a protocol's may be made again, with other bytes
        $open = hash('sha256', ($protocol === null ? hash('sha256', $raw) : 'protocol '.$protocol->id).'|'.$source.'|'.$subject.'|'.$note.'|'.implode(',', array_keys($people)));
        if (($waiting = Forward::where('open_key', $open)->first()) !== null) {
            return $waiting;
        }
        $token = (string) Str::uuid();
        $bytes = self::checkSize($raw, $subject, $note, $token);
        $from = MailContent::sender(MailContent::summary(MailParser::parse($raw))) ?: self::line((string) ($more['from'] ?? ''));
        $forward = new Forward(['token' => $token, 'open_key' => $open, 'source_key' => $source, 'protocol_id' => $protocol?->id,
            'label' => $protocol === null ? null : "{$protocol->protocolnum}/{$protocol->etos}", 'subject' => $subject,
            'original_from' => mb_substr($from, 0, 500), 'note' => $note === '' ? null : $note,
            'groups' => array_values($more['groups'] ?? []), 'total' => count($people), 'bytes' => $bytes, 'user_id' => $user->id,
            'user_name' => mb_substr((string) $user->name, 0, 255), 'created_at' => now(), 'copy' => Forward::COPY_NONE,
            'send_after' => now()->addSeconds(ForwardLimits::of('forwardUndoSeconds')), 'expires_at' => now()->addHours(self::GIVE_UP_HOURS)]);
        if (! Storage::disk('local')->put($forward->path(), $raw)) {
            throw new ForwardRefused('Δεν προωθήθηκε: το e-mail δεν μπόρεσε να αποθηκευτεί. Ενημερώστε τον υπεύθυνο του διακομιστή.');
        }
        $permits = [];
        try {
            if (! self::anyWaiting()) {
                self::here();   // from now on the scheduler comes every minute
            }
            DB::transaction(function () use ($forward, $people, &$permits) {
                $forward->save();
                // the office's own network first: it has the higher limit
                uksort($people, fn ($a, $b) => ForwardLimits::isOther($a) <=> ForwardLimits::isOther($b));
                self::batches($forward, new \Illuminate\Database\Eloquent\Collection(array_map(fn ($p) => ForwardRecipient::create($p + ['forward_id' => $forward->id, 'status' => ForwardRecipient::WAITING]), array_values($people))), $permits);
            });
        } catch (\Throwable $e) {
            array_map(fn ($t) => Cache::forget(self::permitKey($t)), $permits);
            Storage::disk('local')->delete($forward->path());
            if ($e instanceof \Illuminate\Database\UniqueConstraintViolationException && ($waiting = Forward::where('open_key', $open)->first()) !== null) {
                return $waiting;   // the same at the same moment
            }
            throw $e;
        }
        AuditLog::record('forward_asked', 'forward', $forward->id, $protocol?->id, self::toWhom($forward->groups, $forward->recipients()->orderBy('id')->pluck('address')->all()), self::about($forward), $user);

        return $forward;
    }

    /**
     * Would add() take it? Asked before a protocol is saved in the same step (FR08), so that it is not registered and then not sent.
     *
     * @return array<string, array{address: string, name: ?string, contact_id: ?int, linked: bool}> each address once
     *
     * @throws ForwardRefused
     */
    public static function check(User $user, array $recipients): array
    {
        if (! ContactsMode::forwarding()) {
            throw new ForwardRefused('Η προώθηση e-mail δεν είναι ενεργοποιημένη.');
        }
        if (! Roles::managesProtocols($user)) {
            throw new ForwardRefused('Δεν έχετε δικαίωμα προώθησης.');
        }
        if (! SchedulerHeartbeat::alive() || SchedulerHeartbeat::paused() !== null) {
            throw new ForwardRefused('Δεν προωθήθηκε: η υπηρεσία προγραμματισμένων εργασιών (scheduler) δεν λειτουργεί. Ενημερώστε τον υπεύθυνο του διακομιστή.');
        }
        $people = self::unique($recipients);
        if ($people === []) {
            throw new ForwardRefused('Επιλέξτε τουλάχιστον έναν παραλήπτη.');
        }
        if (count($people) > self::MAX_RECIPIENTS) {
            throw new ForwardRefused('Έως '.self::MAX_RECIPIENTS.' παραλήπτες κάθε φορά.');
        }

        return $people;
    }

    /** @return int its bytes, as it will be sent @throws ForwardRefused too large */
    public static function checkSize(string $raw, string $subject, string $note, string $token = 'x'): int
    {
        $bytes = ForwardMessage::size(ForwardMessage::build($raw, $subject, $note, $token));
        $most = ForwardLimits::of('forwardMaxMb');
        if ($bytes > $most * 1024 * 1024) {
            throw new ForwardRefused('Το e-mail είναι πολύ μεγάλο για προώθηση: '.ceil($bytes / 1048576)." MB, με όριο $most MB. Στείλτε το από το πρόγραμμα αλληλογραφίας, χωρίς τα μεγάλα συνημμένα.");
        }

        return $bytes;
    }

    /** For the action history: which e-mail @return array<string, string> */
    private static function about(Forward $f): array
    {
        return array_filter(['subject' => $f->subject, 'protocol' => $f->label], fn ($v) => $v !== null);
    }

    /**
     * For the action history: to whom
     *
     * @param list<string> $groups @param list<string> $addresses
     * @return array<string, array{0: null, 1: mixed}>
     */
    private static function toWhom(array $groups, array $addresses): array
    {
        return ['recipients' => [null, count($addresses)]] + ($groups === [] ? [] : ['groups' => [null, implode(', ', $groups)]])
            + ['addresses' => [null, mb_substr(implode(', ', $addresses), 0, 20000)]];
    }

    /**
     * Each address once, as it will be written
     *
     * @return array<string, array{address: string, name: ?string, contact_id: ?int, linked: bool}>
     */
    private static function unique(array $recipients): array
    {
        $people = [];
        foreach ($recipients as $r) {
            $address = mb_strtolower(trim((string) $r['address']));
            if (! Directory::isAddress($address)) {
                throw new ForwardRefused('Μη έγκυρη διεύθυνση e-mail: '.self::line($address).'.');
            }
            $people[$address] ??= ['address' => $address, 'name' => mb_substr(self::line((string) ($r['name'] ?? '')), 0, 191) ?: null, 'contact_id' => $r['contact_id'] ?? null, 'linked' => (bool) ($r['linked'] ?? false)];
        }
        ksort($people);

        return $people;
    }

    private static function line(string $text): string
    {
        return trim((string) preg_replace('/[\s\x00-\x1F\x7F'.TextInput::INVISIBLE.']+/u', ' ', $text));
    }

    /** Which e-mail it is: its Message-ID, or (without one) its bytes */
    public static function sourceKey(string $raw): string
    {
        $head = substr($raw, 0, 65536);
        $id = preg_match('/^Message-ID:\s*(<[^>\r\n]+>)/mi', substr($head, 0, strpos($head, "\r\n\r\n") ?: strlen($head)), $m) ? $m[1] : null;

        return hash('sha256', $id ?? $raw);
    }

    /**
     * The same e-mail forwarded before, newest first (not what was cancelled whole): «when, by whom and to whom»
     *
     * @return Collection<int, Forward>
     */
    public static function before(string $sourceKey, ?int $protocolId = null): Collection
    {
        return self::hasTable() ? Forward::where(fn ($q) => $q->where('source_key', $sourceKey)->when($protocolId !== null, fn ($q) => $q->orWhere('protocol_id', $protocolId)))
            ->whereHas('recipients', fn ($q) => $q->where('status', '!=', ForwardRecipient::CANCELLED))->orderByDesc('id')->limit(10)->get() : collect();
    }

    /**
     * The messages to these recipients; those who get the protocol's link in ones of their own (FR08)
     *
     * @param \Illuminate\Database\Eloquent\Collection<int, ForwardRecipient> $recipients
     * @param list<string> $permits filled as they are made, to be taken back if the transaction fails
     */
    private static function batches(Forward $forward, \Illuminate\Database\Eloquent\Collection $recipients, array &$permits): void
    {
        foreach ($recipients->partition(fn (ForwardRecipient $r) => $r->linked) as $same) {
            foreach ($same->chunk(ForwardLimits::of('forwardPerMessage')) as $some) {
                $permits[] = self::batch($forward, $some);
            }
        }
    }

    /**
     * A message to these recipients, with its permit
     *
     * @param \Illuminate\Database\Eloquent\Collection<int, ForwardRecipient> $recipients
     */
    private static function batch(Forward $forward, \Illuminate\Database\Eloquent\Collection $recipients, ?\DateTimeInterface $next = null): string
    {
        $token = (string) Str::uuid();
        if (! self::permit($token)) {
            throw new ForwardRefused('Δεν προωθήθηκε: η εφαρμογή δεν μπορεί να γράψει στην προσωρινή της μνήμη. Ενημερώστε τον υπεύθυνο του διακομιστή.');
        }
        $batch = ForwardBatch::create(['forward_id' => $forward->id, 'token' => $token, 'status' => ForwardBatch::PENDING, 'next_try_at' => $next]);
        ForwardRecipient::whereKey($recipients->modelKeys())->update(['forward_batch_id' => $batch->id, 'status' => ForwardRecipient::WAITING]);

        return $token;
    }

    /** «Αναίρεση» / «Ακύρωση»: what the scheduler has not taken yet is not sent. @return int to how many */
    public static function cancel(int $forwardId): int
    {
        $n = self::settle(ForwardBatch::where('forward_id', $forwardId)->where('status', ForwardBatch::PENDING), ForwardBatch::CLOSED, ForwardRecipient::CANCELLED);
        if ($n > 0 && ($forward = Forward::find($forwardId)) !== null) {
            AuditLog::record('forward_cancelled', 'forward', $forward->id, $forward->protocol_id,
                self::toWhom([], $forward->recipients()->where('status', ForwardRecipient::CANCELLED)->orderBy('id')->pluck('address')->all()), self::about($forward));
            self::finish($forward);
        }

        return $n;
    }

    /** Everything that waits (the setting is being turned off). @return int to how many */
    public static function cancelAll(): int
    {
        return self::hasTable() ? (int) ForwardBatch::where('status', ForwardBatch::PENDING)->distinct()->pluck('forward_id')->sum(fn ($id) => self::cancel($id)) : 0;
    }

    /** «Αποστολή ξανά», by a person who looked at it: to those it was not sent to, or not known. @return int to how many */
    public static function retry(int $forwardId): int
    {
        $forward = Forward::find($forwardId);
        if ($forward === null || ! ContactsMode::forwarding() || ! Storage::disk('local')->exists($forward->path())) {
            return 0;
        }
        $permits = [];
        try {
            return DB::transaction(function () use ($forward, &$permits) {
                $locked = Forward::whereKey($forward->id)->lockForUpdate()->first();   // two administrators at once
                $again = ForwardRecipient::where('forward_id', $forward->id)->whereIn('status', ForwardRecipient::ATTENTION)->orderBy('id')->get();
                if ($locked === null || $again->isEmpty()) {
                    return 0;
                }
                if (! self::anyWaiting()) {
                    self::here();
                }
                ForwardBatch::where('forward_id', $forward->id)->whereIn('status', [ForwardBatch::CHECK, ForwardBatch::FAILED])->update(['status' => ForwardBatch::CLOSED]);
                ForwardRecipient::whereKey($again->modelKeys())->update(['tries' => 0, 'error' => null]);
                self::batches($forward, $again, $permits);
                $locked->update(['finished_at' => null, 'seen_at' => null, 'send_after' => now(), 'expires_at' => now()->addHours(self::GIVE_UP_HOURS)]);
                AuditLog::record('forward_asked', 'forward', $forward->id, $forward->protocol_id, self::toWhom([], $again->pluck('address')->all()), ['again' => true] + self::about($forward));

                return $again->count();
            });
        } catch (\Throwable $e) {
            array_map(fn ($t) => Cache::forget(self::permitKey($t)), $permits);
            throw $e;
        }
    }

    /** «Εντάξει»: a person saw what was not sent, and leaves it so */
    public static function seen(int $forwardId): void
    {
        $forward = Forward::find($forwardId);
        if ($forward !== null && $forward->seen_at === null && ! self::waits($forward)) {
            $forward->update(['seen_at' => now()]);
            self::finish($forward);
        }
    }

    /** Forwards that were not sent to somebody, or perhaps not, and nobody said «Εντάξει» yet: said on «Εισερχόμενα» */
    public static function attention(): int
    {
        return self::hasTable() ? Forward::whereNull('seen_at')->whereHas('recipients', fn ($q) => $q->whereIn('status', ForwardRecipient::ATTENTION))->count() : 0;
    }

    // ---- the scheduler ----

    /** Anything for the scheduler: to send, to copy into the sent folder, or (once a day) e-mails kept that may be let go */
    public static function anyWork(): bool
    {
        return self::anyWaiting() || (self::hasTable() && (Forward::where('copy', Forward::COPY_PENDING)->exists()
            || (! Cache::has(self::key('tidied')) && Storage::disk('local')->files('forwards') !== [])));
    }

    public static function anyWaiting(): bool
    {
        return self::hasTable() && ForwardBatch::whereIn('status', ForwardBatch::WAITING)->exists();
    }

    /** @return array{forwards: int, recipients: int} what waits */
    public static function waiting(): array
    {
        $rows = self::hasTable() ? ForwardBatch::whereIn('forward_batches.status', ForwardBatch::WAITING)
            ->join('forward_recipients', 'forward_recipients.forward_batch_id', '=', 'forward_batches.id')
            ->selectRaw('COUNT(DISTINCT forward_batches.forward_id) AS f, COUNT(*) AS r')->toBase()->first() : null;

        return ['forwards' => (int) ($rows->f ?? 0), 'recipients' => (int) ($rows->r ?? 0)];
    }

    /** @return string none | wait | ok | failed | full | stopped */
    public function run(): string
    {
        $until = microtime(true) + self::RUN_SECONDS;
        $outcome = $this->sendWaiting($until);
        if (microtime(true) < $until) {
            app(SentCopies::class)->run($until);
        }
        self::tidy();

        return $outcome;
    }

    private function sendWaiting(float $until): string
    {
        if (! self::anyWaiting()) {
            return 'none';
        }
        $this->wasAway();
        $this->cutOff();
        $this->giveUp();
        if (SendingPause::holds()) {
            return 'wait';
        }
        $done = [];
        $full = false;
        while (true) {
            if (app()->isDownForMaintenance() || microtime(true) > $until) {
                return 'stopped';
            }
            $waiting = $this->next($done);
            if ($waiting->isEmpty()) {
                return $full ? 'full' : 'ok';
            }
            // the first that fits in what is left of the limits: a small one need not wait for tomorrow behind a large one.
            // One that does not fit now is not looked at again in this run, so those behind it get their turn, however many it has
            $batch = null;
            foreach ($waiting as $b) {
                $done[] = $b->id;
                $to = $b->recipients()->where('status', ForwardRecipient::WAITING)->pluck('address');
                if (ForwardLimits::room($to->count(), $to->filter(ForwardLimits::isOther(...))->count())) {
                    $batch = $b;
                    break;
                }
                $full = true;
            }
            if ($batch === null) {
                continue;
            }
            if (! $this->send($batch)) {
                return 'failed';
            }
        }
    }

    /** @param list<int> $done @return \Illuminate\Database\Eloquent\Collection<int, ForwardBatch> */
    private function next(array $done): \Illuminate\Database\Eloquent\Collection
    {
        return ForwardBatch::with('forward')->select('forward_batches.*')->join('forwards', 'forwards.id', '=', 'forward_batches.forward_id')
            ->where('forward_batches.status', ForwardBatch::PENDING)->whereNotIn('forward_batches.id', $done)
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))
            ->where('forwards.send_after', '<=', now())
            ->orderByRaw('forwards.total > ?', [ForwardLimits::of('forwardPerMessage')])->orderBy('forwards.id')->orderBy('forward_batches.id')->limit(50)->get();
    }

    /** @return bool false: the server is left alone now (SendingPause) */
    private function send(ForwardBatch $batch): bool
    {
        // «sending» before the server is asked: a process that ends there leaves it so, and it is never sent again by itself
        if (ForwardBatch::whereKey($batch->id)->where('status', ForwardBatch::PENDING)->update(['status' => ForwardBatch::SENDING, 'next_try_at' => now()]) !== 1) {
            return true;   // cancelled meanwhile
        }
        $forward = $batch->forward;
        $mine = ForwardBatch::whereKey($batch->id)->where('status', ForwardBatch::SENDING);
        $people = $batch->recipients()->where('status', ForwardRecipient::WAITING)->orderBy('id')->get()->keyBy('address');
        $raw = Storage::disk('local')->get($forward->path());
        if ($raw === null) {
            self::settle(ForwardBatch::where('forward_id', $forward->id)->whereIn('status', ForwardBatch::WAITING), ForwardBatch::FAILED, ForwardRecipient::FAILED, self::NO_COPY);
            self::finish($forward);

            return true;
        }
        try {
            $email = ForwardMessage::of($forward, $raw, $forward->protocol_id !== null && $people->contains(fn (ForwardRecipient $r) => $r->linked));
        } catch (\Throwable $e) {
            report($e);
            self::settle($mine, ForwardBatch::FAILED, ForwardRecipient::FAILED, $e->getMessage());
            self::finish($forward);

            return true;
        }
        if (! self::usePermit($batch->token)) {
            self::settle($mine, ForwardBatch::CHECK, ForwardRecipient::CHECK, self::NO_PERMIT);
            self::finish($forward);

            return true;
        }
        ForwardBatch::whereKey($batch->id)->update(['tried_at' => now(), 'tried' => $people->count(), 'tried_other' => $people->keys()->filter(ForwardLimits::isOther(...))->count()]);

        $goesOn = $this->converse($batch, $forward, $email, $people, $mine);
        self::finish($forward);

        return $goesOn;
    }

    /**
     * The batch given to the server; without an address it refuses, again to the others.
     *
     * @param Collection<string, ForwardRecipient> $people by address
     * @param Builder<ForwardBatch> $mine
     */
    private function converse(ForwardBatch $batch, Forward $forward, Email $email, Collection $people, Builder $mine): bool
    {
        for ($refused = 0; $people->isNotEmpty(); ) {
            $error = $this->give($email, $people->keys()->all());
            if ($error === null) {
                ForwardRecipient::whereKey($people->modelKeys())->update(['status' => ForwardRecipient::SENT, 'sent_at' => now(), 'error' => null]);
                (clone $mine)->update(['status' => ForwardBatch::SENT, 'error' => null, 'finished_at' => now()]);
                SendingPause::end();

                return true;
            }
            $failure = SendFailure::of($error);
            $aboutUs = SendFailure::aboutUs($error);
            $text = mb_substr($error->getMessage(), 0, 500);
            $person = $people->get(self::refusedAddress($error) ?? '');   // null: nothing about one address
            if ($person !== null && in_array($failure, [SendFailure::REFUSED, SendFailure::LATER], true)) {
                if ($failure === SendFailure::REFUSED || $person->tries + 1 >= self::TRIES) {
                    $person->update(['status' => ForwardRecipient::REFUSED, 'error' => $text]);
                } elseif ($aboutUs) {
                    // the account, says the server: everybody waits. The same address again after that: it is the address
                    $person->update(['tries' => self::TRIES - 1, 'error' => $text]);

                    return $this->later($mine, $batch, $text, true);
                } else {
                    $person->update(['tries' => $person->tries + 1, 'error' => $text]);
                    self::batch($forward, $person->newCollection([$person]), now()->addMinutes(self::LATER_MINUTES * $person->tries));   // on its own, later
                }
                $people->forget($person->address);
                if (++$refused >= self::MAX_REFUSED && $people->isNotEmpty()) {
                    return $this->later($mine, $batch, 'Πολλές λάθος διευθύνσεις μαζί: '.$text, true);
                }
                continue;
            }
            if ($failure === SendFailure::UNSURE) {
                self::settle($mine, ForwardBatch::CHECK, ForwardRecipient::CHECK, self::UNSURE);
                SendingPause::begin($text, $aboutUs);   // it would do the same with the next ones

                return false;
            }
            if ($failure === SendFailure::REFUSED) {
                // the e-mail itself (too large, taken for spam): the other batches would only make it worse
                self::settle(ForwardBatch::where('forward_id', $forward->id)->whereIn('status', ForwardBatch::WAITING), ForwardBatch::FAILED, ForwardRecipient::FAILED, 'Ο διακομιστής δεν δέχτηκε το e-mail: '.$text);
                if ($aboutUs) {
                    SendingPause::begin($text, true);
                }

                return ! $aboutUs;
            }

            return $this->later($mine, $batch, $text, $failure === SendFailure::BLOCKED || $aboutUs);
        }
        // nobody left: all of them refused, or put off
        (clone $mine)->update(['status' => ForwardBatch::CLOSED, 'finished_at' => now()]);

        return true;
    }

    /** Certainly not sent: the batch waits again, with a new permit, and nothing else is tried now */
    private function later(Builder $mine, ForwardBatch $batch, string $error, bool $blocked): bool
    {
        if (self::permit($batch->token)) {
            (clone $mine)->update(['status' => ForwardBatch::PENDING, 'next_try_at' => null, 'error' => mb_substr($error, 0, 500)]);
        } else {
            self::settle($mine, ForwardBatch::CHECK, ForwardRecipient::CHECK, self::NO_PERMIT);
        }
        SendingPause::begin($error, $blocked);

        return false;
    }

    /** @param list<string> $to @return \Throwable|null null: the server took it */
    private function give(Email $email, array $to): ?\Throwable
    {
        $mailer = (string) config('mail.default');
        Mail::purge($mailer);   // a conversation of its own: what was said (SendFailure reads it) is about this one only
        try {
            Mail::mailer($mailer)->getSymfonyTransport()->send($email, new Envelope(new Address((string) config('mail.from.address')), array_map(fn ($a) => new Address($a), $to)));

            return null;
        } catch (\Throwable $e) {
            Log::warning('forwards:send: the mail server did not take an e-mail for '.count($to).' recipient(s): '.$e->getMessage());

            return $e;
        }
    }

    /** The address whose «RCPT TO» was the last thing said before the refusal */
    private static function refusedAddress(\Throwable $e): ?string
    {
        while (! $e instanceof TransportException && $e->getPrevious() !== null) {
            $e = $e->getPrevious();
        }
        $said = $e instanceof TransportException ? $e->getDebug() : '';
        if (str_contains($said, '> DATA') || ! preg_match_all('/> RCPT TO:<([^>\r\n]+)>/', $said, $m)) {
            return null;
        }

        return mb_strtolower((string) end($m[1]));
    }

    /** A process that ended while the server was being asked */
    private function cutOff(): void
    {
        $this->leave(ForwardBatch::where('status', ForwardBatch::SENDING)->where('next_try_at', '<', now()->subSeconds(self::HARD_LIMIT + 60)), ForwardBatch::CHECK, ForwardRecipient::CHECK, self::UNSURE);
    }

    private function giveUp(): void
    {
        $this->leave(ForwardBatch::where('status', ForwardBatch::PENDING)->whereIn('forward_id', Forward::where('expires_at', '<', now())->select('id')), ForwardBatch::FAILED, ForwardRecipient::FAILED,
            'Δεν στάλθηκε μέσα σε '.self::GIVE_UP_HOURS.' ώρες.');
    }

    /** As ReceiptRetries::wasAway(): the server off for a while, or put back to an older state, where what was sent since still waits */
    private function wasAway(): void
    {
        $away = (int) Cache::get(self::key('here'), 0) < now()->subMinutes(self::AWAY_MINUTES)->getTimestamp();
        self::here();
        if ($away) {
            $this->leave(ForwardBatch::where('status', ForwardBatch::PENDING), ForwardBatch::CHECK, ForwardRecipient::CHECK, self::NO_PERMIT);
        }
    }

    private static function here(): void
    {
        Cache::put(self::key('here'), now()->getTimestamp(), now()->addDays(3));
    }

    /** @param Builder<ForwardBatch> $batches */
    private function leave(Builder $batches, string $status, string $people, string $error): void
    {
        $forwards = (clone $batches)->distinct()->pluck('forward_id');
        if (self::settle($batches, $status, $people, $error) > 0) {
            Log::warning("forwards:send: e-mails to forward are no longer tried by themselves ($status); they are listed on «Προωθήσεις»");
            Forward::whereKey($forwards)->get()->each(self::finish(...));
        }
    }

    /**
     * These batches no longer wait, and their permits are gone.
     *
     * @param Builder<ForwardBatch> $batches with the status they must still have
     * @return int recipients
     */
    private static function settle(Builder $batches, string $status, string $people, ?string $error = null): int
    {
        $tokens = (clone $batches)->pluck('token', 'id');
        $n = 0;
        foreach ($tokens as $id => $token) {
            // one at a time: the scheduler may take one between the reading and this
            if ((clone $batches)->whereKey($id)->update(['status' => $status, 'error' => $error === null ? null : mb_substr($error, 0, 500), 'finished_at' => now()]) === 1) {
                Cache::forget(self::permitKey($token));
                $n += ForwardRecipient::where('forward_batch_id', $id)->where('status', ForwardRecipient::WAITING)
                    ->update(['status' => $people, 'error' => $error === null ? null : mb_substr($error, 0, 500)]);
            }
        }

        return $n;
    }

    private static function waits(Forward $forward): bool
    {
        return $forward->batches()->whereIn('status', ForwardBatch::WAITING)->exists();
    }

    /** Nothing of it waits any more: its copy in the sent folder, and the e-mail kept only while someone may ask for it again */
    private static function finish(Forward $forward): void
    {
        if (self::waits($forward)) {
            return;
        }
        $forward->refresh();
        $sent = $forward->recipients()->where('status', ForwardRecipient::SENT)->exists();
        // sent to more after a new try: a new copy, with all of them, would be a second one. The first stays
        $forward->update(['open_key' => null, 'finished_at' => $forward->finished_at ?? now(),
            'copy' => $sent && $forward->copy === Forward::COPY_NONE ? Forward::COPY_PENDING : $forward->copy]);
        self::letGo($forward);
    }

    /** The e-mail itself is deleted once nobody needs it */
    public static function letGo(Forward $forward): void
    {
        $looked = $forward->seen_at !== null || ! $forward->recipients()->whereIn('status', ForwardRecipient::ATTENTION)->exists();
        if ($looked && $forward->copy !== Forward::COPY_PENDING && ! self::waits($forward)) {
            Storage::disk('local')->delete($forward->path());
        }
    }

    /** Once a day: what nobody looked at for a month is let go, and e-mails without a row */
    private static function tidy(): void
    {
        if (! Cache::add(self::key('tidied'), 1, now()->addDay())) {
            return;
        }
        Forward::whereNull('seen_at')->where('finished_at', '<', now()->subDays(self::KEEP_DAYS))->where('copy', '!=', Forward::COPY_PENDING)
            ->whereHas('recipients', fn ($q) => $q->whereIn('status', ForwardRecipient::ATTENTION))->pluck('id')->each(fn ($id) => self::seen($id));
        foreach (Storage::disk('local')->files('forwards') as $file) {
            if (Storage::disk('local')->lastModified($file) < now()->subDay()->getTimestamp() && ! Forward::where('token', basename($file, '.eml'))->exists()) {
                Storage::disk('local')->delete($file);
            }
        }
    }

    // ---- for the pages ----

    /** @return Collection<int, Forward> what waits, or was not sent to everybody and nobody has seen: for those who may forward */
    public static function open(): Collection
    {
        return self::hasTable() ? Forward::where(fn ($q) => $q->whereHas('batches', fn ($b) => $b->whereIn('status', ForwardBatch::WAITING))
            ->orWhere(fn ($q) => $q->whereNull('seen_at')->whereHas('recipients', fn ($r) => $r->whereIn('status', ForwardRecipient::ATTENTION))))->orderByDesc('id')->limit(100)->get() : collect();
    }

    /** legacy:export and a return from it: a person decides, as for the receipts */
    public static function forgetPermits(): void
    {
        if (self::hasTable()) {
            ForwardBatch::whereIn('status', ForwardBatch::WAITING)->pluck('token')->each(fn ($token) => Cache::forget(self::permitKey($token)));
        }
    }

    // ---- permits ----

    private static function permitKey(string $token): string
    {
        return 'forward-permit:'.$token;
    }

    private static function permit(string $token): bool
    {
        return Cache::put(self::permitKey($token), 1, now()->addHours(self::GIVE_UP_HOURS + 24)) && Cache::has(self::permitKey($token));
    }

    /** Used up: true once for each permit, and only when it is really gone */
    private static function usePermit(string $token): bool
    {
        return Cache::pull(self::permitKey($token)) !== null && ! Cache::has(self::permitKey($token));
    }

    /** Names the database, as ReceiptRetries::key() */
    public static function key(string $what): string
    {
        return ReceiptRetries::key('forwards-'.$what);
    }

    private static bool $table = false;

    /** New code before `migrate`: as if there were none */
    private static function hasTable(): bool
    {
        try {
            return self::$table = self::$table || Forward::query()->limit(1)->count() >= 0;
        } catch (QueryException) {
            return false;
        }
    }
}
