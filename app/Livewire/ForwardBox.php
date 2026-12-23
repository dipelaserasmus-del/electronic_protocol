<?php

namespace App\Livewire;

use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Contacts\Directory;
use App\Services\Forwarding\ForwardRefused;
use App\Services\Forwarding\Outbox;
use App\Services\Forwarding\ProtocolEmail;
use App\Services\Forwarding\Recipients;
use App\Services\Mail\ImapMailbox;
use App\Services\Mail\Inbox;
use App\Services\Protocols\ProtocolAccess;
use App\Services\Protocols\ProtocolWriter;
use App\Services\Senders\SenderNames;
use App\Support\ContactsMode;
use App\Support\InboxAccess;
use App\Support\Roles;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * FR08 (owner, 2026-12-22): the dialog where an e-mail's recipients are chosen, on «Εισερχόμενα» and on a protocol. One field for groups
 * and contacts, the groups first; how many get it is on the button that sends. Opening it sends nothing.
 *
 * Modes: «register» (Καταχώριση και προώθηση: the inbox registers it and then forwards, EmailInbox::registerAndForward()), «only»
 * (Προώθηση: without a protocol) and «protocol» (an e-mail already registered). Everything the browser says is worked out again here
 * (Recipients), and Outbox::add() refuses once more.
 */
class ForwardBox extends Component
{
    public const REGISTER = 'register';

    public const ONLY = 'only';

    public const PROTOCOL = 'protocol';

    #[Locked]
    public string $mode = '';

    /** The inbox's e-mail (UID), or the protocol */
    #[Locked]
    public int $id = 0;

    /** FR07: the mailbox and folder that number is of, as the page showing it said */
    #[Locked]
    public string $from = '';

    /** FR07: whom the user sees in the window: if a group changes meanwhile, nobody gets it unseen */
    #[Locked]
    public string $seen = '';

    /** @var list<string> protocols like the one about to be registered (EmailInbox::askForward), to be said here */
    #[Locked]
    public array $similar = [];

    public string $subject = '';

    public string $note = '';

    public string $find = '';

    /** @var array{groups: list<int>, contacts: list<int>, without: list<int>, typed: list<string>} */
    public array $pick = ['groups' => [], 'contacts' => [], 'without' => [], 'typed' => []];

    /** The group whose members are shown */
    public int $members = 0;

    /** @var array<int|string, string> user id => «d» Διεκπεραίωση, «e» Ενημέρωση, «» neither */
    public array $assign = [];

    public bool $receipt = false;

    public bool $read = true;

    /** The name of the new group; null: not being saved as one */
    public ?string $newGroup = null;

    public ?string $problem = null;

    public function boot(): void
    {
        abort_unless(Roles::managesProtocols(auth()->user()), 403);
        abort_unless(ContactsMode::forwarding(), 404);
    }

    /** @param list<string> $similar */
    #[On('forward-open')]
    public function open(string $mode, int $id, string $subject = '', array $similar = [], string $from = ''): void
    {
        abort_unless(in_array($mode, [self::REGISTER, self::ONLY, self::PROTOCOL], true), 400);
        if ($this->mode !== $mode || $this->id !== $id || $this->from !== $from) {   // the same again (something was corrected first): what was chosen stays
            $this->reset('subject', 'note', 'find', 'pick', 'members', 'assign', 'receipt', 'read', 'newGroup');
        }
        $this->reset('problem');
        [$this->mode, $this->id, $this->from] = [$mode, $id, $from];
        $this->similar = array_values(array_filter($similar, is_string(...)));
        if ($mode === self::PROTOCOL) {
            $p = $this->protocol();
            $subject = self::prefix($p).$p->thema;
        }
        $this->subject = mb_substr($subject, 0, 500);
        $this->dispatch('forward-shown');
    }

    /** «10040/12-12-2026 »: before the subject, when there is a protocol */
    public static function prefix(Protocol $p): string
    {
        return $p->protocolnum.'/'.($p->dateOf('protocoldate')?->format('d-m-Y') ?? $p->etos).' ';
    }

    private function protocol(): Protocol
    {
        $p = Protocol::allYears()->find($this->id);
        abort_unless($p !== null && Auth::user()->can('view', $p), 403);

        return $p;
    }

    public function addGroup(int $id): void
    {
        $this->put('groups', $id);
    }

    public function addContact(int $id): void
    {
        $this->put('contacts', $id);
    }

    private function put(string $what, int $id): void
    {
        $this->pick[$what] = array_values(array_unique([...($this->pick[$what] ?? []), $id]));
        $this->reset('find', 'problem');
    }

    /** An address typed whole that no contact has */
    public function addTyped(): void
    {
        $address = mb_strtolower(trim($this->find));
        if (! Directory::isAddress($address)) {
            $this->problem = 'Δεν είναι διεύθυνση e-mail: «'.mb_substr($address, 0, 100).'».';

            return;
        }
        $this->pick['typed'] = array_values(array_unique([...($this->pick['typed'] ?? []), $address]));
        $this->reset('find', 'problem');
    }

    public function drop(string $what, int|string $value): void
    {
        abort_unless(in_array($what, ['groups', 'contacts', 'typed'], true), 400);
        $this->pick[$what] = array_values(array_filter($this->pick[$what] ?? [], fn ($v) => (string) $v !== (string) $value));
        if ($what === 'groups') {
            $this->members = $this->members === (int) $value ? 0 : $this->members;
        }
    }

    public function showMembers(int $group): void
    {
        $this->members = $this->members === $group ? 0 : $group;
    }

    /** A member of a chosen group out of this e-mail, or in again; the group itself does not change */
    public function member(int $contact): void
    {
        $out = $this->pick['without'] ?? [];
        $this->pick['without'] = in_array($contact, $out) ? array_values(array_filter($out, fn ($v) => (int) $v !== $contact)) : [...$out, $contact];
    }

    /** What was chosen, as a new group of contacts */
    public function saveAsGroup(): void
    {
        $name = SenderNames::tidyName((string) $this->newGroup);
        $ids = array_values(array_filter(array_column(Recipients::of($this->pick)->people, 'contact_id')));
        $this->problem = $ids === [] ? 'Επιλέξτε πρώτα επαφές.' : Directory::groupError($name, null);
        if ($this->problem !== null) {
            return;
        }
        $group = Directory::saveGroup(null, $name, $ids);
        // the choice is this group now, with the addresses that are no contact beside it
        $this->pick = ['groups' => [$group->id], 'contacts' => [], 'without' => [], 'typed' => $this->pick['typed'] ?? []];
        $this->reset('newGroup', 'members');
        $this->dispatch('toast', message: "Αποθηκεύτηκε η ομάδα «{$name}».", type: 'success');
    }

    /** @return array<int, string> the choices for users that are really among the recipients */
    private function assigned(Recipients $to): array
    {
        return self::assignments($this->assign, $to);
    }

    /** @return array<int, string> user id => d | e */
    public static function assignments(array $assign, Recipients $to): array
    {
        $kept = [];
        foreach ($assign as $user => $type) {
            if (isset($to->users[(int) $user]) && in_array($type, ['d', 'e'], true)) {
                $kept[(int) $user] = $type;
            }
        }

        return $kept;
    }

    /** The button with the number on it */
    public function send(): void
    {
        $this->problem = null;
        $user = Auth::user();
        $to = Recipients::of($this->pick);
        try {
            Outbox::check($user, $to->people);
            if ($this->seen !== self::who($to)) {
                throw new ForwardRefused('Οι παραλήπτες άλλαξαν όσο ήταν ανοιχτό το παράθυρο (άλλαξε μια ομάδα ή μια επαφή). Δείτε τους και πατήστε ξανά.');
            }
            match ($this->mode) {
                self::REGISTER => $this->handOver(),
                self::ONLY => $this->sendOnly($user, $to),
                self::PROTOCOL => $this->sendFromProtocol($user, $to),
                default => null,
            };
        } catch (ForwardRefused $e) {
            $this->problem = $e->getMessage();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $this->problem = 'Δεν προωθήθηκε. Κωδικός σφάλματος: '.\App\Exceptions\Handler::errorId();
        }
    }

    private static function who(Recipients $to): string
    {
        return hash('sha256', implode(',', array_keys($to->people)));
    }

    /** The inbox holds the form: it registers the e-mail and then forwards it. What was chosen stays here, if it is refused */
    private function handOver(): void
    {
        $this->raw();   // still there, and not too large: said here, before anything is registered
        $this->dispatch('forward-busy');   // the dialog stays, waiting, until the inbox is done (forward-hidden)
        $this->dispatch('forward-register', uid: $this->id, pick: $this->pick, assign: $this->assign, subject: $this->subject, note: $this->note, receipt: $this->receipt)->to(EmailInbox::class);
    }

    private function sendOnly(User $user, Recipients $to): void
    {
        $forward = Outbox::add($user, $this->raw(), $this->subject, $to->people, ['note' => $this->note, 'groups' => $to->groupNames()]);
        $this->dispatch('forwarded', uid: $this->id, read: $this->read)->to(EmailInbox::class);
        $this->finished($forward->total);
    }

    private function sendFromProtocol(User $user, Recipients $to): void
    {
        $p = $this->protocol();
        $assign = $this->mayAssign($p) ? $this->assigned($to) : [];
        $forward = Outbox::add($user, ProtocolEmail::raw($p), $this->subject, self::linked($to, $assign),
            ['note' => $this->note, 'groups' => $to->groupNames(), 'protocol' => $p, 'from' => (string) $p->in_arxi_ekdosis]);
        if ($assign !== []) {
            $this->giveProtocol($user, $p, $assign);
        }
        $this->finished($forward->total);
    }

    /** @param array<int, string> $assign @return list<array<string, mixed>> those who got the protocol find its link in their e-mail */
    public static function linked(Recipients $to, array $assign): array
    {
        return array_values(array_map(fn ($p) => $p + ['linked' => isset($assign[$p['user_id']])], $to->people));
    }

    /** Διεκπεραίωση and Ενημέρωση added to those the protocol has */
    private function giveProtocol(User $user, Protocol $p, array $assign): void
    {
        $has = $p->assignments->map(fn ($a) => $a->type.$a->user_id)->all();
        $new = array_values(array_diff(array_map(fn ($type, $id) => $type.$id, $assign, array_keys($assign)), $has));
        if ($new === []) {
            return;
        }
        try {
            app(ProtocolWriter::class)->assign($user, $p, [...$has, ...$new], $p->dateOf('diekp_eos')?->format('d/m/Y'), notify: false);
            $this->dispatch('forward-assigned');
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('toast', message: 'Το e-mail προωθείται, αλλά η ανάθεση δεν αποθηκεύτηκε: ορίστε την στο πρωτόκολλο.', type: 'error');
        }
    }

    /** A protocol already done is not opened again by an assignment */
    private function mayAssign(Protocol $p): bool
    {
        return $p->diekp_date === null && Auth::user()->can('assign', $p);
    }

    private function finished(int $total): void
    {
        $this->dispatch('forward-hidden');
        $this->dispatch('forward-added');
        $this->dispatch('toast', message: 'Το e-mail θα σταλεί σε '.$total.' '.($total === 1 ? 'παραλήπτη' : 'παραλήπτες').' σε λίγο. Μέχρι τότε μπορείτε να το αναιρέσετε.', type: 'success');
        $this->reset();
    }

    /** The inbox's e-mail as it came; the page the user has open says which mailbox (EmailInbox::show) */
    private function raw(): string
    {
        abort_unless(InboxAccess::allows(Auth::user()), 403);
        $box = session('inbox');
        if (! is_array($box) || $this->from !== self::folder((string) ($box['mailbox'] ?? ''), (string) ($box['uidValidity'] ?? ''))) {
            throw new ForwardRefused('Τα εισερχόμενα διαβάστηκαν ξανά, ίσως από άλλον φάκελο. Κλείστε το παράθυρο και πατήστε «Ανανέωση».');
        }
        $raw = app(Inbox::class)->raw((string) $box['mailbox'], (string) $box['uidValidity'], $this->id);
        self::whole($raw);
        Outbox::checkSize($raw, $this->subject, $this->note);

        return $raw;
    }

    /** The mailbox's folder a UID belongs to, in one word */
    public static function folder(string $mailbox, string $validity): string
    {
        return hash('sha256', $mailbox.'|'.$validity);
    }

    /** @throws ForwardRefused it is not here, or only its headers are (Z17b) */
    public static function whole(?string $raw): void
    {
        if ($raw === null) {
            throw new ForwardRefused('Το email δεν είναι πια διαθέσιμο (καταχωρίστηκε ή μετακινήθηκε από άλλον χρήστη;). Πατήστε «Ανανέωση».');
        }
        if (str_starts_with($raw, ImapMailbox::TOO_LARGE_HEADER.':')) {
            throw new ForwardRefused('Το e-mail είναι πολύ μεγάλο για προώθηση από εδώ. Προωθήστε το από το webmail.');
        }
    }

    public function render()
    {
        $to = Recipients::of($this->pick);
        $this->seen = self::who($to);
        $before = collect();
        $mayAssign = false;
        if ($this->mode === self::PROTOCOL) {
            $p = $this->protocol();
            $before = Outbox::before('', $p->id);
            $mayAssign = $this->mayAssign($p);
        } elseif ($this->mode !== '' && is_array($box = session('inbox'))) {
            $before = ($key = EmailInbox::sourceKey((string) $box['mailbox'], (string) $box['uidValidity'], $this->id)) === null ? $before : Outbox::before($key);
            $mayAssign = $this->mode === self::REGISTER && ProtocolAccess::for(Auth::user(), new Protocol())->canAssign;
        }

        return view('livewire.forward-box', [
            'to' => $to,
            'found' => $found = Recipients::find($this->find),
            'offered' => $this->mode === '' ? ['groups' => collect(), 'contacts' => collect()] : Recipients::offered(Auth::user()),
            'typedAddress' => $found['contacts']->isEmpty() && Directory::isAddress(mb_strtolower(trim($this->find))) ? mb_strtolower(trim($this->find)) : null,
            'groupMembers' => $this->members > 0 ? ContactGroup::with('contacts')->find($this->members)?->contacts ?? collect() : collect(),
            'before' => $before,
            'assignable' => $mayAssign ? $to->users : [],
            'nobody' => $this->mode !== '' && Contact::doesntExist(),
            'isAdmin' => Roles::of(Auth::user()) === Roles::ADMIN,
            'receiptChoice' => $this->mode === self::REGISTER && ! \App\Models\Config::getConfigValueOf('alwaysSendReceitForEmails'),
        ]);
    }
}
