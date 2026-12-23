<?php

namespace App\Livewire\Concerns;

use App\Livewire\ForwardBox;
use App\Models\Forward;
use App\Models\Protocol;
use App\Services\Forwarding\ForwardRefused;
use App\Services\Forwarding\Outbox;
use App\Services\Forwarding\Recipients;
use App\Services\Mail\EmailRegistration;
use App\Services\Mail\Inbox;
use App\Services\Protocols\ProtocolAccess;
use App\Support\ContactsMode;
use App\Support\Roles;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * FR08: what «Εισερχόμενα» (EmailInbox) does with forwarding, for administrators and Υπεύθυνος Πρωτοκόλλου while it is on: «Καταχώριση και
 * προώθηση» and «Προώθηση» open the dialog (ForwardBox), which comes back here to register the e-mail, or to mark it read.
 */
trait ForwardsEmails
{
    /** @var array<int, bool> e-mails whose similar protocols the dialog showed: the user goes on knowing it */
    #[Locked]
    public array $similarShown = [];

    /** This user may forward now */
    public static function mayForward(): bool
    {
        return ContactsMode::forwarding() && Roles::managesProtocols(Auth::user());
    }

    /** The two buttons: only opens the dialog. What the user must fix first is said in the form, as at «Καταχώριση» */
    public function askForward(int $uid, bool $register): void
    {
        $this->allowed();
        abort_unless(self::mayForward(), 403);
        if (! in_array($uid, $this->uids, true) || isset($this->done[$uid]) || $this->doneMeanwhile($uid)) {
            return;
        }
        $this->resetErrorBag();
        $similar = [];
        if ($register) {
            $form = $this->forms[$uid] ?? [];
            try {
                EmailRegistration::checkFolder($form, array_map('strval', array_keys(array_filter((array) ($form['files'] ?? [])))));
            } catch (ValidationException $e) {
                $this->addError("forms.$uid.fakelos", $e->errors()['fakelos'][0]);
                $this->dispatch('inbox-register-refused', uid: $uid);

                return;
            }
            $similar = collect($this->similar($uid))->flatten()->map(fn ($p) => "{$p->protocolnum}/{$p->etos}")->unique()->values()->all();
            $this->similarShown[$uid] = $similar !== [];
        }
        $this->dispatch('forward-open', mode: $register ? ForwardBox::REGISTER : ForwardBox::ONLY, id: $uid,
            subject: $register ? $this->subject($uid) : (string) (app(Inbox::class)->summary($this->mailboxId, $this->uidValidity, $uid)['subject'] ?? ''),
            similar: $similar, from: ForwardBox::folder($this->mailboxId, $this->uidValidity))->to(ForwardBox::class);
    }

    /**
     * From the dialog: registered as with «Καταχώριση», then forwarded with the protocol's number before the subject. Refused by the
     * form: nothing is sent, and the dialog keeps what was chosen. Registered and then not forwarded: the card says so.
     */
    #[On('forward-register')]
    public function registerAndForward(int $uid, array $pick, array $assign = [], string $subject = '', string $note = '', bool $receipt = false): void
    {
        $this->allowed();
        abort_unless(self::mayForward(), 403);
        $this->dispatch('forward-hidden');   // the dialog waits for this
        if (! in_array($uid, $this->uids, true) || isset($this->done[$uid]) || $this->doneMeanwhile($uid)) {
            return;
        }
        $user = Auth::user();
        $to = Recipients::of($pick);
        $raw = app(Inbox::class)->raw($this->mailboxId, $this->uidValidity, $uid);   // before it leaves the inbox
        try {
            Outbox::check($user, $to->people);
            ForwardBox::whole($raw);
        } catch (ForwardRefused $e) {
            $this->addError("forms.$uid.form", $e->getMessage());

            return;
        }
        $assign = ProtocolAccess::for($user, new Protocol())->canAssign ? ForwardBox::assignments($assign, $to) : [];
        $typed = $this->forms[$uid] ?? [];
        foreach (['handle' => 'd', 'inform' => 'e'] as $field => $type) {
            $this->forms[$uid][$field] = array_values(array_unique([...array_map('strval', (array) ($typed[$field] ?? [])), ...array_map('strval', array_keys($assign, $type, true))]));
        }
        $this->register($uid, $receipt, $this->similarShown[$uid] ?? false);
        $state = $this->done[$uid] ?? null;
        if (($state['type'] ?? null) !== 'registered' || ($state['by_whom'] ?? false)) {
            [$this->forms[$uid]['handle'], $this->forms[$uid]['inform']] = [$typed['handle'] ?? [], $typed['inform'] ?? []];

            return;
        }
        try {
            $p = Protocol::allYears()->findOrFail($state['protocol_id']);
            Outbox::add($user, $raw, ForwardBox::prefix($p).$subject, ForwardBox::linked($to, $assign), ['note' => $note, 'groups' => $to->groupNames(), 'protocol' => $p]);
            $this->dispatch('forward-added');
        } catch (\Throwable $e) {
            if (! $e instanceof ForwardRefused) {
                report($e);
            }
            $this->done[$uid]['warnings'][] = 'Το πρωτόκολλο καταχωρίστηκε, αλλά το e-mail δεν προωθήθηκε'.($e instanceof ForwardRefused ? ': '.$e->getMessage() : ' (κωδικός σφάλματος: '.\App\Exceptions\Handler::errorId().').').' Δοκιμάστε με την «Προώθηση» παρακάτω.';
        }
    }

    /** From the dialog: forwarded without a protocol; out of the inbox too, if the user left it ticked */
    #[On('forwarded')]
    public function forwarded(int $uid, bool $read): void
    {
        if ($read && self::mayForward()) {
            $this->markRead($uid);
        }
    }

    /** Forwarded from a registered e-mail's card: drawn again, with the note on it */
    #[On('forward-added')]
    public function forwardAdded(): void {}

    /** Outbox::sourceKey() of an e-mail of the inbox, worked out once; null: it is not here any more */
    public static function sourceKey(string $mailbox, string $validity, int $uid): ?string
    {
        $key = 'forward-source:'.sha1($mailbox).":$validity:$uid";
        if (is_string($known = Cache::get($key))) {
            return $known;
        }
        $raw = app(Inbox::class)->raw($mailbox, $validity, $uid);
        if ($raw === null) {
            return null;
        }
        Cache::put($key, $source = Outbox::sourceKey($raw), now()->addDays(7));

        return $source;
    }

    /**
     * Which e-mails of the page were forwarded: ForwardedNote is drawn only for them
     *
     * @return array<int, array{source: string, protocol: ?int}>
     */
    private function forwardedOnes(): array
    {
        if (! self::mayForward()) {
            return [];
        }
        $of = [];
        foreach ($this->uids as $uid) {
            $of[$uid] = ['source' => self::sourceKey($this->mailboxId, $this->uidValidity, $uid) ?? '', 'protocol' => $this->done[$uid]['protocol_id'] ?? null];
        }
        $rows = Forward::where(fn ($q) => $q->whereIn('source_key', array_filter(array_column($of, 'source')))->orWhereIn('protocol_id', array_filter(array_column($of, 'protocol'))))
            ->toBase()->get(['source_key', 'protocol_id']);
        $sources = $rows->pluck('source_key')->flip();
        $protocols = $rows->pluck('protocol_id')->filter()->flip();

        return array_filter($of, fn ($o) => isset($sources[$o['source']]) || ($o['protocol'] !== null && isset($protocols[$o['protocol']])));
    }
}
