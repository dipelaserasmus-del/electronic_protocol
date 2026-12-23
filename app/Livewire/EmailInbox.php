<?php

namespace App\Livewire;

use App\Models\Config;
use App\Models\Keepvalue;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\Folders\Suggestions\FolderSuggestion;
use App\Services\Mail\EmailRegistration;
use App\Services\Mail\Inbox;
use App\Services\Mail\InboxMoves;
use App\Services\Mail\InboxSync;
use App\Services\Mail\Mailbox;
use App\Services\Mail\MailboxConnector;
use App\Services\Mail\MailFolders;
use App\Services\Protocols\AttachmentsNotSaved;
use App\Services\Protocols\ProtocolAccess;
use App\Support\InboxAccess;
use App\Support\KeywordSuggestions;
use App\Support\SimilarProtocols;
use App\Support\SubjectFromFile;
use App\Support\Suggestions;
use App\Support\TagList;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * R5c: "Εισερχόμενα" (was the old viewEmails page). The messages of one page, each with the form that registers it;
 * a list of the page's messages on the left (a click scrolls to the message); text and HTML of each e-mail in sections
 * that open and close (remembered by the browser); the attachments with type and size; actions as pills.
 *
 * Registering happens on the page (no reload): an error appears at the field it is about and the e-mail stays as it
 * was; a registered (or read) e-mail shows what happened in its place until the page is opened again.
 * The mail server is asked only when the page is opened, changed or refreshed; clicks read the cached messages.
 *
 * R5n: the page is drawn without the mail server: the e-mails of the last check (Inbox::snapshot, shared by all users,
 * from the cache) or, with none yet, only the waiting banner; the browser then calls connect() (wire:init) and the
 * fresh list replaces it. Registering still needs the server, and InboxClaims keeps it to once per e-mail.
 * Config imap.deferred_inbox false (tests of the loaded page): mount() asks the server itself, as before.
 *
 * R5zj: with the background download on (InboxSync), opening the page and changing pages read what was downloaded and
 * never ask the mail server; «Ανανέωση» does.
 *
 * R5zk: with «Καταχώριση χωρίς αναμονή» on, registering and «Αναγνωσμένο» do not ask the mail server either: a row of
 * inbox_moves, unique per e-mail, is written with the protocol and the scheduler moves the e-mail later (InboxMover).
 *
 * R5m: the page arrives at once with «Σύνδεση με τον διακομιστή email…» and a seconds counter (placeholder);
 * the component then connects in a second request. The organisation's server is often slow in the mornings: the
 * page says so, and a failure says whether the server did not answer in time, refused the login, or something else.
 */
class EmailInbox extends Component
{
    use Concerns\ForwardsEmails;   // FR08

    /** The fields each e-mail's form shows (errors about anything else go above the form) */
    public const FIELDS = ['fakelos', 'thema', 'in_num', 'in_date', 'in_topos_ekdosis', 'in_arxi_ekdosis', 'in_paraliptis',
        'in_perilipsi', 'out_to', 'out_date', 'out_perilipsi', 'diekp_date', 'sxetiko', 'keywords', 'keep', 'handle', 'diekp_eos', 'reply_to_email'];

    #[Url(as: 'page', except: 1)]
    public int $page = 1;

    #[Locked]
    public string $mailboxId = '';

    #[Locked]
    public string $uidValidity = '';

    /** @var list<int> UIDs of the page, in the order shown */
    #[Locked]
    public array $uids = [];

    #[Locked]
    public int $total = 0;

    /** R5zi: the newest e-mail (UID) when this list was read, on any page of it, and its mailbox (InboxCount::box) */
    #[Locked]
    public int $newest = 0;

    #[Locked]
    public string $box = '';

    #[Locked]
    public int $perPage = 1;

    /** Reference code when the mail server could not be reached (shown instead of the messages); R7g: «folder» when the folder is gone (nothing logged, no code) */
    public ?string $failure = null;

    /** R5m: App\Support\Mail\MailboxFailure::SLOW / LOGIN / OTHER, and how long the attempt took */
    #[Locked]
    public string $failureKind = '';

    #[Locked]
    public int $failureSeconds = 0;

    /** R5m (owner, 2026-11-23): time the e-mails last came from the mail server («Τελευταία ανανέωση: 10:42») */
    #[Locked]
    public ?string $checkedAt = null;

    /** R5n: the mail server is still to be asked (connect() runs once the page is in the browser) */
    #[Locked]
    public bool $connecting = false;

    /** R5n: the e-mails shown are those of the last check (snapshot), not yet confirmed by the server */
    #[Locked]
    public bool $stale = false;

    /** R5zj: e-mails of this page the background download has not brought yet (the page says so) */
    #[Locked]
    public int $missing = 0;

    /** @var array<int, array<string, mixed>> the form of each message, by UID */
    public array $forms = [];

    /** @var array<int, bool> R5d: e-mails waiting for "register anyway" (similar protocols found), with the receipt choice */
    #[Locked]
    public array $confirming = [];

    /** @var array<int, array{type: string, protocol_id?: int, label?: string, messages?: list<string>, warnings?: list<string>}> done, by UID */
    #[Locked]
    public array $done = [];

    /**
     * Z17c (second security review): every request, not only mount() and the actions: a page left open after the
     * user lost the inbox (removed from allowedEmailUsers, made a reader) still re-rendered the e-mails' summaries
     */
    public function boot(): void
    {
        $this->allowed();
    }

    public function mount(): void
    {
        $this->allowed();
        if (! config('imap.deferred_inbox', true)) {
            $this->load();

            return;
        }
        // R5zj: downloaded in the background: what is there is current, the mail server is not asked
        if ($this->showDownloaded()) {
            return;
        }
        $this->connecting = true;
        $this->showSnapshot();
    }

    /** R5n: called by the page once it is shown (wire:init): now ask the mail server */
    public function connect(): void
    {
        $this->allowed();
        if (! $this->connecting) {
            return;
        }
        $this->connecting = false;
        $this->done = [];   // the fresh list decides (a registered e-mail whose move failed is workable again)
        $this->load();
    }

    /**
     * R5n: the e-mails of the last check, from the cache only. E-mails registered or read since then (InboxClaims) show
     * as done, so nobody starts on them.
     */
    private function showSnapshot(): void
    {
        $inbox = app(Inbox::class);
        $snapshot = $inbox->snapshot((string) Config::getConfigValueOf('defaultImapEmail'), MailFolders::source());
        if ($snapshot === null) {
            return;
        }
        $perPage = max(1, (int) (Config::getConfigValueOf('emailNumFetch') ?: 1));
        $newest = \App\Support\UserPreferences::inboxNewestFirst(auth()->user());
        // the page asked for, even if the cache has nothing for it: only the server's answer may change the page
        $page = $inbox->cachedPage($snapshot, $this->page, $perPage, $newest);
        $this->stale = true;
        $this->checkedAt = \Carbon\Carbon::parse($snapshot['at'])->setTimezone(EmailRegistration::zone())->format('H:i');
        $this->show($page);
        foreach ($this->uids as $uid) {
            $this->doneByOther($uid);   // done since the snapshot: shown as done (connect() then shows the fresh list)
        }
    }

    /**
     * R5zj: a page of the e-mails downloaded in the background (InboxSync), without the mail server. False: not turned on,
     * not running, or nothing downloaded yet: the server is asked, as before.
     */
    private function showDownloaded(): bool
    {
        if (! InboxSync::active() || ($snapshot = InboxSync::snapshot()) === null) {
            return false;
        }
        $perPage = max(1, (int) (Config::getConfigValueOf('emailNumFetch') ?: 1));
        $this->page = max(1, min($this->page, (int) ceil(count($snapshot['all']) / $perPage) ?: 1));
        $missing = 0;
        $page = app(Inbox::class)->cachedPage($snapshot, $this->page, $perPage, \App\Support\UserPreferences::inboxNewestFirst(auth()->user()), $missing);
        $this->connecting = false;
        $this->stale = false;
        $this->failure = null;
        $this->failureKind = '';
        $this->failureSeconds = 0;
        $this->checkedAt = self::when($snapshot['at']);
        $this->done = [];
        $this->show($page);
        $this->missing = $missing;
        foreach ($this->uids as $uid) {
            $this->doneByOther($uid);   // registered or read since the list was made
        }
        $this->dispatch('inbox-count', count: \App\Services\Mail\InboxCount::cached() ?? $page->total);
        $this->dispatch('inbox-newest', newest: $this->newest, box: $this->box);

        return true;
    }

    /** «10:42»; with the date when it was not today (an outage over the night) */
    private static function when(string $at): string
    {
        $t = Carbon::parse($at)->setTimezone(EmailRegistration::zone());

        return $t->format($t->isToday() ? 'H:i' : 'd/m H:i');
    }

    /** The mail server again (new e-mails); the forms of messages still shown keep what was typed. */
    public function refresh(): void
    {
        $this->allowed();
        $this->connecting = false;
        $this->done = [];
        $this->load();
        // R5zj: the server does not answer, but e-mails were downloaded after this list was made: those, with the reason
        if ($this->failure !== null && $this->failureKind !== \App\Support\Mail\MailboxFailure::FOLDER) {
            [$failure, $kind, $seconds] = [$this->failure, $this->failureKind, $this->failureSeconds];
            if ($this->showDownloaded()) {
                [$this->failure, $this->failureKind, $this->failureSeconds, $this->stale] = [$failure, $kind, $seconds, true];
            }
        }
    }

    /** A page of the inbox; also the list pager's gotoPage(n, 'page'); past the last page: the last (R5g) */
    public function gotoPage(int $page, string $name = 'page'): void
    {
        $this->allowed();
        $this->connecting = false;
        $before = $this->page;
        $this->page = max(1, min($page, (int) ceil($this->total / max(1, $this->perPage)) ?: 1));
        if ($this->showDownloaded()) {
            return;   // R5zj: another page never waits for the mail server
        }
        $this->done = [];
        $this->load();
        if ($this->failure !== null && $this->uids !== []) {
            $this->page = $before;   // R5n: the e-mails still shown are those of the page before
        }
    }

    /**
     * R5v (owner, 2026-11-26): «νεότερα / παλαιότερα πρώτα», each user's own choice (the setting emailFetchOrderDesc is
     * the default). R3m (owner, 2026-12-02): chosen under ⚙ (resources/modern/preferences.js saves it, then this event):
     * the list again from the first page
     */
    #[On('inbox-order-changed')]
    public function orderChanged(): void
    {
        $this->allowed();
        $this->gotoPage(1);
    }

    /** R5g: the list pager's previous / next (x-list-pager, as on the other paged screens) */
    public function previousPage(string $name = 'page'): void
    {
        $this->gotoPage($this->page - 1);
    }

    public function nextPage(string $name = 'page'): void
    {
        $this->gotoPage($this->page + 1);
    }

    /** The retention follows the folder, as in the protocol form (setting allowUserChangeKeepSelect decides the rest). */
    public function updatedForms(mixed $value, string $key): void
    {
        if (preg_match('/^(\d+)\.fakelos$/', $key, $m) && isset($this->forms[(int) $m[1]])) {
            $this->forms[(int) $m[1]]['keep'] = self::keepFor((string) $value);
        }
    }

    /**
     * R5d: Λέξεις κλειδιά as tags (as in the protocol form): add what was typed or a suggestion, edit in place, remove.
     * Called by tagBox('keywords', true, [uid]). R5zt: Σχετικοί αριθμοί too (tagBox('sxetiko', false, [uid])).
     */
    public function addTag(string $field, string $typed, int $uid): void
    {
        $this->tagged($field, $uid, fn (TagList $list, string $value) => $list->add($value, $typed));
    }

    public function editTag(string $field, int $index, string $typed, int $uid): void
    {
        $this->tagged($field, $uid, fn (TagList $list, string $value) => $list->replace($value, $index, $typed));
    }

    public function removeTag(string $field, int $index, int $uid): void
    {
        $this->tagged($field, $uid, fn (TagList $list, string $value) => $list->remove($value, $index));
    }

    private function tagged(string $field, int $uid, \Closure $change): void
    {
        abort_unless(in_array($field, ['keywords', 'sxetiko'], true) && isset($this->forms[$uid]), 400);
        $this->forms[$uid][$field] = $change(TagList::for($field, self::year()), (string) ($this->forms[$uid][$field] ?? ''));
    }

    /** The year a registered e-mail gets (as EmailRegistration): a bare related number is of this year */
    private static function year(): int
    {
        return \App\Support\ProtocolNumber::currentYear();
    }

    /**
     * @param bool $confirmed R5d: the user saw the protocols with the same subject / incoming number and still wants
     *        it registered (was a YES/NO dialog)
     */
    public function register(int $uid, bool $receipt = false, bool $confirmed = false): void
    {
        $before = isset($this->done[$uid]);
        $this->registerChecked($uid, $receipt, $confirmed);
        // R5zm (owner, 2026-12-16): someone else was first, by a moment: this user's form was not saved. The card says so
        // apart from a save of their own (amber, by whom), with what they had filled in that the protocol does not have
        if (! $before && ($this->done[$uid]['by_whom'] ?? false) && ($this->done[$uid]['type'] ?? null) === 'registered') {
            $this->done[$uid]['lost'] = $this->lostEntries($uid, (int) $this->done[$uid]['protocol_id']);
        }
        // R5r (owner, 2026-11-25): refused (a field to fill, the same document registered before, …): the browser brings
        // the reason into view, since the field can be far above the button (resources/modern/inbox.js)
        if (collect($this->getErrorBag()->keys())->contains(fn ($k) => str_starts_with($k, "forms.$uid."))) {
            $this->dispatch('inbox-register-refused', uid: $uid);
        }
    }

    private function registerChecked(int $uid, bool $receipt, bool $confirmed): void
    {
        $this->allowed();
        // R6m: «Αποστολή απόδειξης για κάθε e-mail» is a rule, not only a hidden button: a receipt always goes out
        if ((string) Config::getConfigValueOf('alwaysSendReceitForEmails') === '1') {
            $receipt = true;
        }
        if (! in_array($uid, $this->uids, true) || isset($this->done[$uid]) || $this->doneMeanwhile($uid)) {
            return;
        }
        $raw = app(Inbox::class)->raw($this->mailboxId, $this->uidValidity, $uid);
        if ($raw === null) {
            $this->addError("forms.$uid.form", 'Το email δεν είναι πια διαθέσιμο (καταχωρίστηκε ή μετακινήθηκε από άλλον χρήστη;). Πατήστε «Ανανέωση».');
            return;
        }
        // Z17b: an e-mail too large to download is only its headers here (ImapMailbox::tooLarge): never registered as it
        if (str_starts_with($raw, \App\Services\Mail\ImapMailbox::TOO_LARGE_HEADER.':')) {
            $this->addError("forms.$uid.form", 'Το e-mail είναι πολύ μεγάλο για καταχώριση από εδώ. Ανοίξτε το στο webmail και καταχωρίστε τα συνημμένα του από τη φόρμα «Νέο».');
            return;
        }
        $form = $this->forms[$uid] ?? [];
        $user = Auth::user();
        $access = ProtocolAccess::for($user, new \App\Models\Protocol());
        if (! $access->canAssign) {
            $form['handle'] = $form['inform'] = [];
            $form['diekp_eos'] = '';
        }
        if (! Config::getConfigValueOf('allowUserChangeKeepSelect')) {
            $form['keep'] = self::keepFor((string) ($form['fakelos'] ?? ''));
        }
        if (! $access->out) {
            $form['out_to'] = $form['out_date'] = $form['out_perilipsi'] = '';
        }
        if (! $access->doneDate) {
            $form['diekp_date'] = '';
        }
        $input = array_intersect_key($form, array_flip(['fakelos', 'thema', 'in_num', 'in_date', 'in_topos_ekdosis', 'in_arxi_ekdosis',
            'in_paraliptis', 'in_perilipsi', 'out_to', 'out_date', 'out_perilipsi', 'diekp_date', 'sxetiko', 'keywords', 'keep', 'diekp_eos']))
            + ['diekperaiosi' => array_merge(array_map(fn ($id) => "d$id", (array) ($form['handle'] ?? [])), array_map(fn ($id) => "e$id", (array) ($form['inform'] ?? [])))];
        $keys = array_map('strval', array_keys(array_filter((array) ($form['files'] ?? []))));
        $to = $receipt ? (trim((string) ($form['reply_to_email'] ?? '')) ?: null) : null;
        if ($receipt && $to === null) {
            $this->addError("forms.$uid.reply_to_email", 'Συμπληρώστε τη διεύθυνση για την απόδειξη παραλαβής.');
            return;
        }

        $this->resetErrorBag();
        try {
            EmailRegistration::checkFolder($input, $keys);   // what the user must fix comes first
        } catch (ValidationException $e) {
            $this->addError("forms.$uid.fakelos", $e->errors()['fakelos'][0]);
            return;
        }
        // R5d: an e-mail without a subject takes its attachment's name, as offered in the field
        $input['thema'] = $this->subject($uid);
        // FS03: the folder suggested for it (as shown under «Φάκελος»), counted with the save
        $input['folder_suggested'] = $this->folderSuggestion($uid)['fakelos'] ?? null;
        // R5d: the same document registered before (by the subject it will have)? Said next to the button; a second,
        // explicit click registers it
        if (! $confirmed && $this->similar($uid) !== [[], []]) {
            $this->confirming[$uid] = $receipt;
            $this->addError("forms.$uid.similar", 'Υπάρχει ήδη πρωτόκολλο που μοιάζει με αυτό το email (δείτε παραπάνω).');
            return;
        }
        unset($this->confirming[$uid]);
        $this->claimed($uid, fn () => $this->registerNow($uid, $user, $raw, $input, $keys, $to));
    }

    /** register(), once this user holds the e-mail (R5m: claimed) */
    private function registerNow(int $uid, User $user, string $raw, array $input, array $keys, ?string $to): void
    {
        if ($this->later()) {
            $this->registerLater($uid, $user, $raw, $input, $keys, $to);

            return;
        }
        try {
            $mailbox = $this->mailbox();
            $other = $this->otherMailbox($mailbox);
        } catch (\App\Services\Mail\MailFolderMissing) {
            $this->folderMissing();   // R7g: gone since the list was shown; said as the refresh says it, not logged
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->addError("forms.$uid.form", 'Η σύνδεση με τον λογαριασμό email απέτυχε: το email δεν καταχωρίστηκε. Κωδικός σφάλματος: '.\App\Exceptions\Handler::errorId());
            return;
        }
        if ($other !== null) {
            $this->addError("forms.$uid.form", $other);
            return;
        }
        try {
            // Z33 (C18): «registered» is recorded for everybody as soon as the protocol is saved, before the e-mail is
            // moved (claimed() records it again, with the move's warning, once all is done)
            $result = app(EmailRegistration::class)->register($user, $raw, $input, $keys, $to, $mailbox, $uid,
                fn (\App\Services\Protocols\SaveResult $saved) => app(\App\Services\Mail\InboxClaims::class)
                    ->remember($this->mailboxId, $this->uidValidity, $uid, $this->registered($saved) + ['user' => (string) $user->name]));
        } catch (ValidationException|AttachmentsNotSaved|AuthorizationException $e) {
            $this->notRegistered($uid, $e);

            return;
        }
        $this->leftInbox($result->emailMoved ? $uid : null);
        $this->done[$uid] = $this->registered($result) + ['moved' => $result->emailMoved];
        $this->dispatch('inbox-done', uid: $uid);   // R5y: the page follows the e-mail, now much shorter
    }

    /** Why an e-mail was not registered, at the field it is about */
    private function notRegistered(int $uid, ValidationException|AttachmentsNotSaved|AuthorizationException $e): void
    {
        if ($e instanceof ValidationException) {
            foreach ($e->errors() as $field => $messages) {
                $field = $field === 'diekperaiosi' ? 'handle' : $field;
                // an error about something the page has no field for is said above the form, never lost (review of R5c)
                $this->addError('forms.'.$uid.'.'.(in_array($field, self::FIELDS, true) ? $field : 'form'), $messages[0]);
            }
        } elseif ($e instanceof AttachmentsNotSaved) {
            $this->addError("forms.$uid.form", ($e->undone
                ? 'Δεν ήταν δυνατή η αποθήκευση των συνημμένων αρχείων: το email δεν καταχωρίστηκε και παραμένει στα εισερχόμενα.'
                : 'Δεν ήταν δυνατή η αποθήκευση των συνημμένων αρχείων και το πρωτόκολλο μπορεί να έμεινε χωρίς αυτά: μην το καταχωρίσετε ξανά, ενημερώστε τον διαχειριστή.')
                .' Κωδικός σφάλματος: '.\App\Exceptions\Handler::errorId());
        } else {
            $this->addError("forms.$uid.form", $e->getMessage());
        }
    }

    /** R5zk: this e-mail is done without the mail server (the setting, a mailbox whose numbering can be trusted) */
    private function later(): bool
    {
        return InboxMoves::enabled() && InboxMoves::usable($this->mailboxId, $this->uidValidity);
    }

    private function ticket(int $uid, ?string $raw): \App\Services\Mail\InboxTicket
    {
        $subject = app(Inbox::class)->summary($this->mailboxId, $this->uidValidity, $uid)['subject'] ?? null;

        return InboxMoves::ticket($this->mailboxId, $this->uidValidity, $uid, $raw, $subject, Auth::user());
    }

    /** R5zk: saved now, moved later by the scheduler; nothing here asks the mail server */
    private function registerLater(int $uid, User $user, string $raw, array $input, array $keys, ?string $to): void
    {
        try {
            $result = app(EmailRegistration::class)->register($user, $raw, $input, $keys, $to, ticket: $this->ticket($uid, $raw));
        } catch (\App\Services\Mail\EmailAlreadyRegistered $e) {
            $this->alreadyDone($uid, $e);

            return;
        } catch (ValidationException|AttachmentsNotSaved|AuthorizationException $e) {
            $this->notRegistered($uid, $e);

            return;
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            try {
                $row = InboxMoves::of($this->mailboxId, $this->uidValidity, [$uid])->get($uid);
            } catch (\Illuminate\Database\QueryException) {
                $this->addError("forms.$uid.form", 'Η βάση δεδομένων δεν απαντά: δεν είναι βέβαιο αν το email καταχωρίστηκε. Πατήστε «Ανανέωση» πριν δοκιμάσετε ξανά.');

                return;
            }
            if ($row !== null) {   // the database was lost right after the protocol was saved
                $this->done[$uid] = ['warnings' => ['Η καταχώριση διακόπηκε: ελέγξτε τα συνημμένα του πρωτοκόλλου.']] + InboxMoves::state($row);

                return;
            }
            // before the protocol was saved: two saves in each other's way
            $this->addError("forms.$uid.form", 'Η καταχώριση δεν ολοκληρώθηκε: το email δεν καταχωρίστηκε. Δοκιμάστε ξανά. Κωδικός σφάλματος: '.\App\Exceptions\Handler::errorId());

            return;
        }
        $this->done[$uid] = $this->registered($result) + ['move' => \App\Models\InboxMove::PENDING];
        $this->dispatch('inbox-done', uid: $uid);
        $this->waits();
    }

    /** R5zk: «Αναγνωσμένο» without the mail server */
    private function readLater(int $uid): void
    {
        // registered before without its e-mail being moved: it keeps its protocol
        $registered = app(\App\Services\Mail\InboxClaims::class)->done($this->mailboxId, $this->uidValidity, $uid);
        try {
            $this->ticket($uid, app(Inbox::class)->raw($this->mailboxId, $this->uidValidity, $uid))->read($registered['protocol_id'] ?? null, $registered['label'] ?? null);
        } catch (\App\Services\Mail\EmailAlreadyRegistered $e) {
            $this->alreadyDone($uid, $e);

            return;
        }
        $this->done[$uid] = $registered === null ? ['type' => 'read', 'move' => \App\Models\InboxMove::PENDING]
            : ['messages' => ['Το email είχε ήδη καταχωριστεί: θα μεταφερθεί στα αναγνωσμένα μόλις απαντήσει ο διακομιστής email.'], 'warnings' => [], 'move' => \App\Models\InboxMove::PENDING]
                + array_diff_key($registered, ['moved' => 1]);
        $this->dispatch('inbox-done', uid: $uid);
        $this->waits();
    }

    /** R5zk: someone was first (the database said so) */
    private function alreadyDone(int $uid, \App\Services\Mail\EmailAlreadyRegistered $e): void
    {
        if ($e->move === null) {
            $this->addError("forms.$uid.form", 'Το email καταχωρίζεται αυτή τη στιγμή από άλλον χρήστη. Πατήστε «Ανανέωση» σε λίγο.');

            return;
        }
        $this->resetErrorBag("forms.$uid");
        $this->done[$uid] = InboxMoves::state($e->move) + ['by_whom' => true];
    }

    /**
     * R5zm: what this user had filled in that the protocol saved by someone else does not have (its field's name, what
     * was typed, what the protocol has), so that nothing typed is lost unseen. Only the fields the form shows.
     *
     * @return list<array{0: string, 1: string, 2: ?string}> null: the protocol is not this user's to see
     */
    private function lostEntries(int $uid, int $protocolId): array
    {
        $form = $this->forms[$uid] ?? [];
        if ($form === []) {
            return [];
        }
        $p = \App\Models\Protocol::allYears()->find($protocolId);
        $p = $p !== null && Auth::user()->can('view', $p) ? $p : null;   // what it has: only for whoever may see it
        // only what the user filled in: not what the form offered (the e-mail's subject, number, date; their own name)
        $summary = app(Inbox::class)->summary($this->mailboxId, $this->uidValidity, $uid);
        $offered = $summary !== null ? EmailRegistration::defaults($summary, Auth::user()) : [];
        $dates = ['in_date', 'out_date', 'diekp_eos', 'diekp_date'];
        $lost = [];
        foreach (['fakelos', 'thema', 'in_num', 'in_date', 'in_topos_ekdosis', 'in_arxi_ekdosis', 'in_paraliptis', 'in_perilipsi',
            'out_to', 'out_date', 'out_perilipsi', 'diekp_eos', 'diekp_date', 'sxetiko', 'keywords'] as $field) {
            $typed = trim((string) ($form[$field] ?? ''));
            $saved = $p === null ? null : (in_array($field, $dates, true) ? ($p->{$field}?->format('d/m/Y') ?? '') : trim((string) $p->getRawOriginal($field)));
            if ($typed === '' || $typed === trim((string) ($offered[$field] ?? ''))) {
                continue;
            }
            if ($saved === null || mb_strtolower($typed) !== mb_strtolower($saved)) {
                $lost[] = [ProtocolForm::LABELS[$field], $typed, $saved];
            }
        }
        // Διατήρηση, when users may choose it: only a choice other than the folder's own (Codex review on #409)
        $keep = trim((string) ($form['keep'] ?? ''));
        if (Config::getConfigValueOf('allowUserChangeKeepSelect') && $keep !== '' && $keep !== self::keepFor((string) ($form['fakelos'] ?? ''))) {
            // stored on the protocol's files, not on the protocol (ProtocolWriter::storeAttachments(); Codex review on #409)
            $kept = $p === null ? null : trim((string) \App\Models\Attachment::where('protocol_id', $p->id)->whereNotNull('keep')->orderBy('id')->value('keep'));
            if ($kept === null || mb_strtolower($keep) !== mb_strtolower($kept)) {
                $lost[] = [ProtocolForm::LABELS['keep'], $keep, $kept];
            }
        }
        // the e-mail's attachments ticked to be kept (Codex review on #409), by name: the protocol's files say which of them
        // it holds by the key in their stored name («<number>-<date>_<key>_<name>», as inbox-saved-files reads it)
        $all = collect($summary['attachments'] ?? [])->mapWithKeys(fn ($a) => [(string) $a['key'] => (string) $a['name']]);
        $ticked = array_map('strval', array_keys(array_filter((array) ($form['files'] ?? []))));
        sort($ticked);
        $held = $p === null ? null : \App\Models\Attachment::where('protocol_id', $p->id)->pluck('savedPath')
            ->map(fn ($path) => preg_match('~^\d+-\d{8}_(\d+(?:-\d+)*)_~', basename((string) $path), $m) ? $m[1] : null)
            ->reject(fn ($key) => $key === null)->unique()->sort()->values()->all();   // the key «0» kept (Codex review on #409)
        $offeredFiles = $all->keys()->map(fn ($k) => (string) $k)->sort()->values()->all();
        $listed = fn (array $keys) => $keys === [] ? 'κανένα' : collect($keys)->map(fn ($k) => $all[$k] ?? $k)->implode(', ');
        if ($all->isNotEmpty() && ($held === null ? $ticked !== $offeredFiles : $ticked !== $held)) {
            $lost[] = ['Συνημμένα', $listed($ticked), $held === null ? null : $listed($held)];
        }
        // the users chosen for Διεκπεραίωση / Ενημέρωση (Codex review on #409), as names
        $names = fn (array $ids) => \App\Models\User::whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ');
        foreach (['handle' => 'd', 'inform' => 'e'] as $field => $type) {
            $chosen = array_values(array_unique(array_map('intval', (array) ($form[$field] ?? []))));
            sort($chosen);
            if ($chosen === []) {
                continue;
            }
            $kept = $p === null ? null : array_values(array_unique(ProtocolPolicy::assignedIds($p, $type)));
            if ($kept !== null) {
                sort($kept);
            }
            if ($kept === null || $kept !== $chosen) {
                $lost[] = [ProtocolForm::LABELS[$field], $names($chosen), $kept === null ? null : $names($kept)];
            }
        }

        return $lost;
    }

    /** R5zk: one e-mail less to do, for the badge, without asking the server */
    private function waits(): void
    {
        $count = \App\Services\Mail\InboxCount::oneLess();
        if ($count !== null) {
            $this->dispatch('inbox-count', count: $count);
        }
    }

    /** @return array<string, mixed> what the page shows (and InboxClaims keeps) of a registered e-mail */
    private function registered(\App\Services\Protocols\SaveResult $result): array
    {
        $p = $result->protocol;

        return ['type' => 'registered', 'protocol_id' => $p->id, 'label' => "{$p->protocolnum}/{$p->etos}",
            'messages' => $result->messages, 'warnings' => $result->warnings, 'files' => $result->attachmentsAdded];
    }

    /** "Αναγνωσμένο": the e-mail leaves the inbox for the beenRead folder, without a protocol. */
    public function markRead(int $uid): void
    {
        $this->allowed();
        // R5zj: shown as done, but still in the inbox (its move failed): the card's own «Αναγνωσμένο» moves it out
        if (! in_array($uid, $this->uids, true) || (isset($this->done[$uid]) && ($this->done[$uid]['moved'] ?? null) !== false)) {
            return;
        }
        // review of R5m: registered, but its move failed (it stayed in the inbox on purpose): «Αναγνωσμένο» still moves
        // it out, as before; it is never registered again. Read already: nothing to do.
        if ($this->doneMeanwhile($uid, moveOnly: true)) {
            return;
        }
        $this->claimed($uid, fn () => $this->markReadNow($uid), moveOnly: true);
    }

    private function markReadNow(int $uid): void
    {
        if ($this->later()) {
            $this->readLater($uid);

            return;
        }
        try {
            $mailbox = $this->mailbox();
            if (($other = $this->otherMailbox($mailbox)) !== null) {
                $this->addError("forms.$uid.form", $other);
                return;
            }
            $mailbox->move($uid, MailFolders::read());
        } catch (\App\Services\Mail\MailFolderMissing) {
            $this->folderMissing();   // R7g
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->addError("forms.$uid.form", 'Το email δεν μεταφέρθηκε στα αναγνωσμένα. Κωδικός σφάλματος: '.\App\Exceptions\Handler::errorId());
            return;
        }
        $this->leftInbox($uid);
        $this->done[$uid] = ['type' => 'read'];
        $this->dispatch('inbox-done', uid: $uid);   // R5y
    }

    /**
     * R5m: $work runs while this user holds the e-mail (InboxClaims): another user's click on the same e-mail is told
     * to wait, and an e-mail done meanwhile by someone else shows that instead. What $work did is remembered for all.
     */
    private function claimed(int $uid, \Closure $work, bool $moveOnly = false): void
    {
        $claims = app(\App\Services\Mail\InboxClaims::class);
        $lock = $claims->lock($this->mailboxId, $this->uidValidity, $uid);
        if (! $lock->get()) {
            $this->addError("forms.$uid.form", 'Άλλος χρήστης καταχωρίζει αυτή τη στιγμή αυτό το email. Περιμένετε λίγο και πατήστε «Ανανέωση».');

            return;
        }
        try {
            if ($this->doneMeanwhile($uid, $moveOnly)) {
                return;
            }
            $registered = $claims->done($this->mailboxId, $this->uidValidity, $uid);   // only with $moveOnly: registered, not moved
            $work();
            if ($registered !== null && ($this->done[$uid]['type'] ?? null) === 'read') {
                // moved now: the page says what it was (number, by whom); the record stays "registered"
                $who = trim((string) ($registered['user'] ?? '')) ?: 'άλλος χρήστης';
                $this->done[$uid] = ['messages' => ["Το email είχε ήδη καταχωριστεί ($who): μεταφέρθηκε τώρα στα αναγνωσμένα."], 'warnings' => [], 'moved' => true] + $registered;
            } elseif (isset($this->done[$uid]) && ! isset($this->done[$uid]['move'])) {   // R5zk: those have their row
                $claims->remember($this->mailboxId, $this->uidValidity, $uid, $this->done[$uid] + ['user' => (string) Auth::user()->name]);
            }
        } finally {
            $lock->release();
        }
    }

    /** doneByOther() at a click: the badge too is one less, as for the one who did it (R5zk: without asking the server) */
    private function doneMeanwhile(int $uid, bool $moveOnly = false): bool
    {
        if (! $this->doneByOther($uid, $moveOnly)) {
            return false;
        }
        if (isset($this->done[$uid]['move']) && ($count = \App\Services\Mail\InboxCount::cached()) !== null) {
            $this->dispatch('inbox-count', count: $count);
        }

        return true;
    }

    /**
     * R5m: done by another user (or in another tab) meanwhile: the page shows that, and nothing is done again.
     * $moveOnly («Αναγνωσμένο»): a registered e-mail may still be moved out (its move had failed), so it is not "done".
     */
    private function doneByOther(int $uid, bool $moveOnly = false): bool
    {
        // R5zk: an e-mail with a row is the mover's, whatever the setting is now («Αναγνωσμένο» too)
        if (($row = InboxMoves::of($this->mailboxId, $this->uidValidity, [$uid])->get($uid)) !== null) {
            $this->done[$uid] = InboxMoves::state($row) + ['by_whom' => true];
            $this->resetErrorBag("forms.$uid");

            return true;
        }
        $state = app(\App\Services\Mail\InboxClaims::class)->done($this->mailboxId, $this->uidValidity, $uid);
        if ($state === null || ($moveOnly && ($state['type'] ?? null) === 'registered')) {
            return false;
        }
        $who = trim((string) ($state['user'] ?? '')) ?: 'άλλος χρήστης';
        // R5zm: a registered one says by whom in its first line («Καταχωρίστηκε από …»)
        $state['messages'] = ($state['type'] ?? '') === 'registered' ? [] : ["Το email είχε ήδη μεταφερθεί στα αναγνωσμένα ($who)."];
        $state['warnings'] = ($state['moved'] ?? null) === false && InboxSync::active()   // R5zj; else the server's list gives it back, workable
            ? ['Το email δεν είχε μεταφερθεί και παραμένει στα εισερχόμενα. Με το «Αναγνωσμένο» φεύγει από εδώ.'] : [];
        $this->done[$uid] = $state + ['by_whom' => true];
        $this->resetErrorBag("forms.$uid");

        return true;
    }

    /**
     * R5f: an e-mail was registered or read: count the inbox again for everybody, and show it here at once. Counted, not
     * worked out from this page (review of R5f): other users may have emptied it meanwhile, and a registered e-mail
     * whose move failed is still there ($uid null).
     */
    private function leftInbox(?int $uid): void
    {
        if ($uid !== null && InboxSync::enabled()) {
            app(\App\Services\Mail\MailCache::class)->left($this->mailboxId, $this->uidValidity, $uid);
            app(Inbox::class)->leftSnapshot((string) Config::getConfigValueOf('defaultImapEmail'), MailFolders::source(), $this->mailboxId, $this->uidValidity, $uid);
        }
        \App\Services\Mail\InboxCount::forget();
        $check = app(\App\Services\Mail\InboxCount::class)->check();
        if ($check !== null) {
            $this->dispatch('inbox-count', count: $check['count']);
            $this->dispatch('inbox-newest', newest: $check['newest'], box: $check['box']);   // R5zi: others arrived meanwhile?
        }
    }

    /**
     * R7c: the folder chosen in Ρυθμίσεις is gone from the server: said to everyone, never another folder shown instead
     * (nor its last e-mails: they cannot be registered or moved any more). An expected condition (R7g): nothing is
     * logged, so the page shows no error code either (one would lead nowhere in the log); $failure only marks the state.
     */
    private function folderMissing(): void
    {
        $this->failure = \App\Support\Mail\MailboxFailure::FOLDER;
        $this->failureKind = \App\Support\Mail\MailboxFailure::FOLDER;
        $this->failureSeconds = 0;
        $this->uids = [];
        $this->total = 0;
        $this->missing = 0;
        $this->stale = false;
        \App\Services\Mail\InboxCount::forget();
    }

    /** @return array{host: string, timeout: int} the mail server of the inbox and the seconds it is given */
    public static function serverFacts(): array
    {
        $account = (string) Config::getConfigValueOf('defaultImapEmail');

        return ['host' => (string) config("imap.accounts.$account.host", ''), 'timeout' => \App\Support\Mail\MailboxFailure::timeout()];
    }

    private function load(): void
    {
        $this->failure = null;
        $this->failureKind = '';
        $this->failureSeconds = 0;
        $started = microtime(true);
        $perPage = max(1, (int) (Config::getConfigValueOf('emailNumFetch') ?: 1));
        $days = (int) Config::getConfigValueOf('daysToCheckEmailBack');
        try {
            $mailbox = $this->mailbox();
            $inbox = app(Inbox::class);
            $since = \App\Services\Mail\InboxCount::since();
            $newest = \App\Support\UserPreferences::inboxNewestFirst(auth()->user());
            $page = $inbox->page($mailbox, $since, $this->page, $perPage, $newest);
            // a page left empty (its e-mails registered, by this user or others): back to the first page
            if ($page->messages === [] && $page->total > 0 && $this->page > 1) {
                $this->page = 1;
                $page = $inbox->page($mailbox, $since, 1, $perPage, $newest);
            }
        } catch (\App\Services\Mail\MailFolderMissing) {
            $this->folderMissing();

            return;
        } catch (\Throwable $e) {
            report($e);
            $this->failure = \App\Exceptions\Handler::errorId();
            $seconds = microtime(true) - $started;
            $this->failureSeconds = (int) round($seconds);
            $this->failureKind = \App\Support\Mail\MailboxFailure::kind($e, $seconds, self::serverFacts()['timeout']);
            // R5n: e-mails already shown stay (from the last check); the page says they may not be current
            if ($this->uids === []) {
                $this->total = 0;
            } else {
                $this->stale = true;
                $this->waiting();   // R5zk: refresh() and the others emptied $done
            }
            return;
        }
        $this->stale = false;
        $this->missing = 0;
        $this->checkedAt = now()->setTimezone(EmailRegistration::zone())->format('H:i');
        app(Inbox::class)->rememberSnapshot((string) Config::getConfigValueOf('defaultImapEmail'), MailFolders::source(), $page);
        // R5f: the top bar's badge, for everybody, and at once on this page
        $waiting = $page->total - InboxMoves::waitingAmong($page->mailboxId, $page->uidValidity, $page->all);   // R5zk: done, only not moved yet
        \App\Services\Mail\InboxCount::put($waiting, \App\Services\Mail\InboxCount::newest($page->all), \App\Services\Mail\InboxCount::box($page->mailboxId, $page->uidValidity));
        $this->dispatch('inbox-count', count: $waiting);
        $this->show($page);
        $this->dispatch('inbox-newest', newest: $this->newest, box: $this->box);   // R5zi: nothing newer now: no dot
        InboxSync::answered();   // R5zj: the page must not go on saying that the server is silent
    }

    /** The page's e-mails (from the server, or R5n: from the snapshot); forms keep what was typed */
    private function show(\App\Services\Mail\InboxPage $page): void
    {
        // review of R5n: another mailbox or UIDVALIDITY (the server renumbered it): a UID may now be another e-mail, so
        // nothing typed or done is kept for it (a form keeps its text only for the very same e-mail)
        if ($this->mailboxId !== $page->mailboxId || $this->uidValidity !== $page->uidValidity) {
            $this->forms = [];
            $this->done = [];
            $this->confirming = [];
        }
        $this->mailboxId = $page->mailboxId;
        $this->uidValidity = $page->uidValidity;
        $this->total = $page->total;
        $this->newest = \App\Services\Mail\InboxCount::newest($page->all);
        $this->box = \App\Services\Mail\InboxCount::box($page->mailboxId, $page->uidValidity);
        $this->perPage = $page->perPage;
        $this->uids = array_map(fn ($m) => $m->uid, $page->messages);
        // the attachment and HTML addresses read the messages this user's page shows (R5a)
        session()->put('inbox', ['mailbox' => $page->mailboxId, 'uidValidity' => $page->uidValidity]);

        $user = Auth::user();
        $forms = [];
        foreach ($page->messages as $m) {
            $forms[$m->uid] = $this->forms[$m->uid] ?? EmailRegistration::defaults($m->summary, $user);
        }
        $this->forms = $forms;
        $this->waiting();
    }

    /** R5zk: done with, still on the server: never offered again as new, also after «Ανανέωση» (whether it was answered or not) */
    private function waiting(): void
    {
        foreach (InboxMoves::of($this->mailboxId, $this->uidValidity, $this->uids) as $uid => $row) {
            $this->done[$uid] = InboxMoves::state($row) + ['by_whom' => true];   // R5zm: «Καταχωρίστηκε από …»
        }
    }

    private function mailbox(): Mailbox
    {
        return app(MailboxConnector::class)->open((string) Config::getConfigValueOf('defaultImapEmail'), MailFolders::source());
    }

    /**
     * Review of R7c: the mailbox an action works on must be the one this page shows. A UID means one e-mail only
     * within one folder and UIDVALIDITY: after an administrator chose another folder (or account), or the server
     * renumbered the folder, the page's UID could name another e-mail there, and registering would store this page's
     * e-mail while moving that one. Null: the same; else what to tell the user.
     */
    private function otherMailbox(Mailbox $mailbox): ?string
    {
        return $mailbox->id() === $this->mailboxId && $mailbox->uidValidity() === $this->uidValidity ? null
            : 'Ο φάκελος των Εισερχομένων άλλαξε από τότε που ανοίξατε τη σελίδα: το email δεν καταχωρίστηκε ούτε μετακινήθηκε. Πατήστε «Ανανέωση».';
    }

    /** Same rule as the page's route: writers and administrators with inbox access (every Livewire call checks it). */
    private function allowed(): void
    {
        $user = Auth::user();
        abort_unless($user && InboxAccess::allows($user) && ProtocolPolicy::role($user) !== ProtocolPolicy::READER, 403);
    }

    /** @return array{0: list<\App\Models\Protocol>, 1: list<\App\Models\Protocol>} same subject, same incoming number + date */
    private function similar(int $uid): array
    {
        $f = $this->forms[$uid] ?? [];

        return [SimilarProtocols::sameSubject(Auth::user(), $this->subject($uid)),
            SimilarProtocols::sameIncoming(Auth::user(), $f['in_num'] ?? '', $f['in_date'] ?? '')];
    }

    /**
     * FS03: the folder suggested for this e-mail: from the subject it will have, the sender (Αρχή έκδοσης) and its
     * attachments' names, the same words a saved protocol is learned from.
     *
     * @return array{fakelos: string, describe: string, because: string}|null
     */
    private function folderSuggestion(int $uid, ?array $summary = null): ?array
    {
        $summary ??= app(Inbox::class)->summary($this->mailboxId, $this->uidValidity, $uid) ?? [];

        return FolderSuggestion::for($this->subject($uid), (string) ($this->forms[$uid]['in_arxi_ekdosis'] ?? ''),
            array_map('strval', array_column($summary['attachments'] ?? [], 'name')));
    }

    /** The subject the protocol will have: as typed; empty, for an e-mail without one, its attachment's name (R5d) */
    private function subject(int $uid): string
    {
        $typed = (string) ($this->forms[$uid]['thema'] ?? '');

        return trim($typed) === '' ? ($this->subjectGuess($uid, onlyWithoutSubject: true) ?? $typed) : $typed;
    }

    /** R5d: the subject offered when the e-mail has none: from its first attachment's name (R1c rule) */
    private function subjectGuess(int $uid, bool $onlyWithoutSubject = false): ?string
    {
        $summary = app(Inbox::class)->summary($this->mailboxId, $this->uidValidity, $uid);
        if ($onlyWithoutSubject && trim((string) ($summary['subject'] ?? '')) !== '') {
            return null;   // the user emptied the subject: say so at the field instead of guessing
        }
        foreach ($summary['attachments'] ?? [] as $a) {
            if ($guess = SubjectFromFile::guess($a['name'])) {
                return $guess;
            }
        }

        return null;
    }

    public static function keepFor(?string $folder): string
    {
        return Keepvalue::retentionOf($folder);
    }

    /** R5q: the user chose another look in their menu: draw the page again (from the cache, not the mail server) */
    #[On('envelope-changed')]
    public function envelopeChanged(): void
    {
    }

    /** R5zb: the user chose the e-mail below or beside its form (⚙): draw the page again, with or without the pane */
    #[On('inbox-mail-changed')]
    public function mailPlaceChanged(): void
    {
    }

    public function render(Inbox $inbox)
    {
        $messages = [];
        foreach ($this->uids as $uid) {
            if (isset($this->done[$uid])) {
                $messages[$uid] = $inbox->summary($this->mailboxId, $this->uidValidity, $uid) ?? ['subject' => '', 'from_name' => null, 'from_email' => null, 'date' => null, 'attachments' => []];
                continue;
            }
            if (($summary = $inbox->summary($this->mailboxId, $this->uidValidity, $uid)) !== null) {
                $messages[$uid] = $summary;
            }
        }
        $user = Auth::user();
        // R5d: per e-mail still to register: similar protocols, keyword suggestions, the subject offered when it has none
        $known = \Illuminate\Support\Facades\Cache::remember('inbox-keywords:'.$user->id, 60, fn () => Suggestions::keywords($user));
        $spellings = \Illuminate\Support\Facades\Cache::remember('inbox-spellings:'.$user->id, 600, fn () => Suggestions::spellings($user));   // R5e
        // R5zt: Σχετικοί αριθμοί of every form, looked up together
        $related = \App\Support\RelatedNumbers::resolveMany(array_map(fn ($uid) => (string) ($this->forms[$uid]['sxetiko'] ?? ''),
            array_combine($open = array_keys(array_diff_key($messages, $this->done)), $open)), self::year());
        $extra = [];
        foreach ($messages as $uid => $m) {
            if (isset($this->done[$uid])) {
                continue;
            }
            $tags = TagList::keywords()->tokens($this->forms[$uid]['keywords'] ?? '');
            $extra[$uid] = [
                'similar' => $this->similar($uid),
                'keywords' => $tags,
                'related' => $related[$uid],
                // R5e: the attachments' names too
                'suggested' => KeywordSuggestions::for((string) ($m['subject'] ?? ''), (string) ($m['text'] ?? ''), $known, $tags,
                    array_column($m['attachments'] ?? [], 'name'), $spellings),
                'subjectGuess' => ($m['subject'] ?? '') === '' ? $this->subjectGuess($uid) : null,
                'folder' => $this->folderSuggestion($uid, $m),   // FS03
            ];
        }

        return view('livewire.email-inbox', [
            'messages' => $messages,
            'extra' => $extra,
            'account' => (string) Config::getConfigValueOf('defaultImapEmail'),
            // R7c (owner, 2026-12-05): the folder the administrator chose, shown to everyone
            'folder' => MailFolders::label(MailFolders::source()),
            'newestFirst' => \App\Support\UserPreferences::inboxNewestFirst(auth()->user()),
            // R5p: the envelope's look; R5q (owner, 2026-11-25): each user's own, the setting the default; «none» = a line
            'envelope' => \App\Support\UserPreferences::envelope($user),
            // HD01 (owner, 2026-12-02): a holiday period's small touch on the envelopes ('christmas'…), null = none
            'season' => $season = \App\Support\UserPreferences::season($user),
            // HD02: the line on the list and the pane (the forms have their envelope); «Καμία» stays without any decoration
            'seasonLine' => $season && \App\Support\UserPreferences::envelope($user) !== 'none' ? ' season-line-'.$season : '',
            // R5zb (owner, 2026-12-08): the e-mail beside its form, in a pane on the right (where the page is wide enough)
            'beside' => \App\Support\UserPreferences::inboxMailBeside($user),
            // R5zr (owner, 2026-12-18): Κείμενο or HTML, one switch in their place, the same for every e-mail
            'mailPart' => \App\Support\UserPreferences::inboxPart($user),
            // R5zt (owner, 2026-12-22): the forms' two folds, open or closed in every e-mail alike, per user
            'folds' => ['inboxExtra' => \App\Support\UserPreferences::get($user, 'inboxExtra') === 'open',
                'inboxAssign' => \App\Support\UserPreferences::get($user, 'inboxAssign') === 'open'],
            'lastPage' => max(1, (int) ceil($this->total / max(1, $this->perPage))),
            // R5g: for the list pager above and below the e-mails
            'paginator' => new \Illuminate\Pagination\LengthAwarePaginator(array_fill(0, count($this->uids), null), $this->total, max(1, $this->perPage), $this->page),
            'canAssign' => ProtocolAccess::for($user, new \App\Models\Protocol())->canAssign,
            'canOut' => ProtocolAccess::for($user, new \App\Models\Protocol())->out,   // R5o: the Εξερχόμενο fields
            // review of R5o: an outgoing document with Διεκπεραίωση needs «Διεκπεραιώθηκε την» (protocol checks)
            'canDone' => ProtocolAccess::for($user, new \App\Models\Protocol())->doneDate,
            'mayChangeKeep' => (bool) Config::getConfigValueOf('allowUserChangeKeepSelect'),
            'receiptOnly' => (bool) Config::getConfigValueOf('alwaysSendReceitForEmails'),
            'keepYears' => Keepvalue::whereNotNull('keep')->distinct()->orderBy('keep')->pluck('keep'),
            'keepWords' => Keepvalue::whereNotNull('keep_alt')->distinct()->orderBy('keep_alt')->pluck('keep_alt'),
            'users' => User::get_writers_and_admins(),
            // FR08: the buttons, and which e-mails were forwarded; what was not sent to everybody
            'mayForward' => $mayForward = self::mayForward(),
            'forwarded' => $this->forwardedOnes(),
            'forwardsNotSent' => $mayForward ? \App\Services\Forwarding\Outbox::attention() : 0,
            'zone' => EmailRegistration::zone(),
            'connecting' => $this->connecting,
            'stale' => $this->stale,
            // R5zj: the background download is in use; since when the mail server does not answer it (null: it does)
            'downloaded' => $downloaded = InboxSync::active(),
            'silentKind' => InboxSync::state()['kind'],
            'silentSince' => $downloaded && ($since = InboxSync::state()['failing_since']) !== null
                ? self::when(Carbon::createFromTimestamp($since)->toIso8601String()) : null,
        ] + self::serverFacts());
    }
}
