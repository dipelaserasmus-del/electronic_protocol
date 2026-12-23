<?php

namespace App\Livewire;

use App\Models\Attachment;
use App\Models\Config;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\ProtocolNumbering;
use App\Services\Protocols\ProtocolAccess;
use App\Services\Protocols\ProtocolWriter;
use App\Services\Protocols\SaveResult;
use App\Support\DateInput;
use App\Support\UserPreferences;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * R1b: the protocol form (new, edit, copy as new) on the rebuilt layout. Everything it saves goes through
 * ProtocolWriter (R1a), which applies the same rules again: this screen only shows them.
 *
 * Owner's requests built in: the number shows at once whether it is free or "Δεσμευμένος"; TAB from the number goes
 * to the date; date fields with ◀ ▶, "Σήμερα" and a calendar; an existing subject or incoming number is shown as a
 * notice next to the field instead of the old YES/NO dialog; actions as pills.
 */
class ProtocolForm extends Component
{
    use WithFileUploads {
        _startUpload as private traitStartUpload;
        _uploadErrored as private traitUploadErrored;
    }

    /**
     * Z17b (second security review): readers never save a protocol, so they do not upload either (the upload endpoint
     * took their files into the temporary folder all the same, 64 MB each).
     */
    public function _startUpload($name, $fileInfo, $isMultiple)
    {
        abort_if(\App\Policies\ProtocolPolicy::role(Auth::user()) === \App\Policies\ProtocolPolicy::READER, 403);

        return $this->traitStartUpload($name, $fileInfo, $isMultiple);
    }

    public const FIELDS = ['etos', 'protocolnum', 'protocoldate', 'fakelos', 'thema', 'in_num', 'in_date', 'in_topos_ekdosis',
        'in_arxi_ekdosis', 'in_paraliptis', 'in_perilipsi', 'diekp_eos', 'diekp_date', 'sxetiko', 'out_to', 'out_date',
        'out_perilipsi', 'keywords', 'paratiriseis', 'keep', 'reply_to_email'];

    /** R1k: the fields' names, for the list of unsaved changes */
    public const LABELS = ['etos' => 'Έτος', 'protocolnum' => 'Αριθμός πρωτοκόλλου', 'protocoldate' => 'Ημερομηνία παραλαβής',
        'fakelos' => 'Φάκελος', 'thema' => 'Θέμα', 'in_num' => 'Αριθμός εισερχομένου', 'in_date' => 'Ημ/νία εισερχομένου',
        'in_topos_ekdosis' => 'Τόπος έκδοσης', 'in_arxi_ekdosis' => 'Αρχή έκδοσης', 'in_paraliptis' => 'Παραλήπτης',
        'in_perilipsi' => 'Περίληψη εισερχομένου', 'diekp_eos' => 'Διεκπεραίωση έως', 'diekp_date' => 'Διεκπεραιώθηκε την',
        'sxetiko' => 'Σχετικοί αριθμοί', 'out_to' => 'Απευθύνεται σε', 'out_date' => 'Ημ/νία εξερχομένου',
        'out_perilipsi' => 'Περίληψη εξερχομένου', 'keywords' => 'Λέξεις κλειδιά', 'paratiriseis' => 'Παρατηρήσεις',
        'keep' => 'Διατήρηση', 'reply_to_email' => 'Αποστολή απόδειξης στο email', 'handle' => 'Διεκπεραίωση',
        'inform' => 'Ενημέρωση', 'uploads' => 'Νέα συνημμένα', 'ada' => 'ΑΔΑ'];

    /** Locked: the browser can't point the form at another protocol (it would show it without the access check) */
    #[Locked]
    public ?int $protocolId = null;
    #[Locked]
    public ?int $copyOf = null;
    /** R1zb: the copied protocol's number (N/YYYY), offered under «Σχετικοί αριθμοί» */
    #[Locked]
    public string $copyOfNumber = '';

    /** @var array<string, string> the form's fields, as typed */
    public array $form = [];

    /** @var list<string> user ids for διεκπεραίωση / ενημέρωση */
    public array $handle = [];
    public array $inform = [];

    public bool $replacePlaceholder = false;
    /**
     * R1t (owner, 2026-12-02): a new protocol saved without a folder is stopped once: a warning under «Φάκελος» (next to
     * the suggestion); the user chooses a folder or «Καταχώριση χωρίς φάκελο». R1u: only when it has attachments.
     */
    public bool $noFolderWarned = false;
    /** Codex review on #222: where the leave dialog's «Αποθήκευση» was going (save($then)), kept for the answer */
    #[Locked]
    public ?string $thenAfterFolder = null;
    /** R1g: the user changed the number or year (or came from a missing-number row): only then "✔ Ελεύθερος" is said. */
    public bool $numberTouched = false;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> new files, saved with the protocol */
    public $uploads = [];
    /** @var array<int, string> ΑΔΑ of each new file (same index as $uploads) */
    public array $uploadAdas = [];
    /** R1c: files just chosen or dropped on the window; added to $uploads (choosing again never drops earlier ones) */
    public $picked = [];
    public string $newAda = '';
    /** R1b: receipt by e-mail for a protocol already saved */
    public string $receiptEmail = '';
    /**
     * R1r: a new protocol filled in from an e-mail file (.eml): its date (sent with the save while the .eml is among the
     * new files, as the inbox does), the reply address offered for the receipt, and what the page says it filled in
     */
    #[Locked]
    public ?string $emailDate = null;
    #[Locked]
    public string $emailReplyTo = '';
    #[Locked]
    public string $emailNotice = '';
    /** review of R1r: the new file (its temporary name) whose e-mail filled the form in; date and reply address are its own */
    #[Locked]
    public string $emailSource = '';
    /** FR11: its sender as it came, when it filled Αρχή έκδοσης in (partials/sender-corrected) */
    #[Locked]
    public string $emailSender = '';

    /**
     * R7f: an e-mail file dropped on the list (ListEmailDrop), the name of its temporary file; the page takes it right
     * after it opens (takeListEmail()), so that it fills the form as a drop here does and counts as a change not saved.
     * Not named like mount()'s $listEmail: Livewire would copy that parameter into it unchecked.
     */
    #[Locked]
    public string $listEmailFile = '';

    /**
     * Z33 (C31): the saved protocol's values when the page opened (ProtocolWriter::formValues()): a save writes only what
     * the user changed from them, so what someone else changed meanwhile stays. A field both changed is refused once;
     * its value now then becomes the starting point, so saving again keeps the user's. Z33 review (R12): their
     * fingerprints (ProtocolWriter::fingerprints()), not a second copy of the texts in every request.
     */
    #[Locked]
    public array $loaded = [];

    /** R1w: the saved «Διεκπεραιώθηκε την» (d/m/Y): only a new or changed one needs a folder */
    #[Locked]
    public string $storedDoneDate = '';

    public function mount(?Protocol $protocol = null, bool $copy = false, ?int $prefillNum = null, ?string $listEmail = null): void
    {
        $protocol ??= new Protocol();
        if ($protocol->exists) {
            abort_if(Auth::user()->cannot('view', $protocol), 404);
        }
        $this->form = array_fill_keys(self::FIELDS, '');
        foreach (self::FIELDS as $f) {
            if (in_array($f, ProtocolWriter::DATES, true)) {
                $this->form[$f] = (string) $protocol->dateOf($f)?->format(DateInput::FORMAT);
            } elseif ($protocol->exists && $protocol->getAttribute($f) !== null && ! in_array($f, ['keep', 'reply_to_email'], true)) {
                $this->form[$f] = (string) $protocol->getAttribute($f);
            }
        }
        foreach ($protocol->exists ? $protocol->assignments : [] as $a) {
            $a->type === 'd' ? $this->handle[] = (string) $a->user_id : $this->inform[] = (string) $a->user_id;
        }
        // R6d review: without free choice the field shows the folder's retention, which is what new files get
        $this->form['keep'] = Config::getConfigValueOf('allowUserChangeKeepSelect')
            ? ((string) ($protocol->exists ? $protocol->attachments()->value('keep') : '') ?: $this->keepFor($this->form['fakelos']))
            : $this->keepFor($this->form['fakelos']);

        if ($protocol->exists && ! $copy) {
            $this->protocolId = $protocol->id;
            $this->loaded = app(ProtocolWriter::class)->fingerprints(ProtocolWriter::formValues($protocol));   // Z33 (C31, R12)
            $this->storedDoneDate = $this->form['diekp_date'];
            return;
        }
        // new, or a copy: number and year are given on save; the copy keeps its date when the user may set it (R1a)
        $access = ProtocolAccess::for(Auth::user(), new Protocol());
        $this->copyOf = $copy && $protocol->exists ? $protocol->id : null;
        $this->copyOfNumber = $this->copyOf ? $protocol->protocolnum.'/'.$protocol->etos : '';
        if ($listEmail !== null && ! $this->copyOf && $access->canSave && ListEmailDrop::safeName($listEmail)) {
            $this->listEmailFile = $listEmail;
        }
        $this->form['etos'] = (string) $this->activeYear();
        $this->form['protocolnum'] = $prefillNum && $access->number ? (string) $prefillNum : '';
        $this->numberTouched = $this->form['protocolnum'] !== '';
        if (! $this->copyOf || ! $access->date || $this->form['protocoldate'] === '') {
            $this->form['protocoldate'] = Carbon::today()->format(DateInput::FORMAT);
        }
        $this->form['diekp_date'] = '';
        // R7b (owner, 2026-12-04): Παραλήπτης is the user who registers it, as the inbox and a dropped .eml already
        // fill it in (EmailRegistration::defaults()); a copy too (it is a new protocol received now); the user may change it
        if ($access->in) {
            $this->form['in_paraliptis'] = (string) Auth::user()->name;
        }
        if (! $access->canAssign) {
            $this->handle = $this->inform = [];
            $this->form['diekp_eos'] = '';
        }
    }

    /** R1zd: the protocol being drawn (this request only): its number and date are checked against it, not read again each time */
    private ?Protocol $drawn = null;

    private function protocol(): Protocol
    {
        if (! $this->protocolId) {
            return new Protocol();
        }
        $protocol = Protocol::with('assignments', 'attachments')->findOrFail($this->protocolId);
        abort_if(Auth::user()->cannot('view', $protocol), 404);   // on every request, not only when the page opened
        return $protocol;
    }

    private function activeYear(): int
    {
        return \App\Support\ProtocolNumber::currentYear();
    }

    private function keepFor(?string $folder): string
    {
        return Keepvalue::retentionOf($folder);
    }

    /** A different folder suggests its retention ("Διατήρηση"), as the old form did. */
    public function updatedFormFakelos(string $value): void
    {
        $this->form['keep'] = $this->keepFor($value);
    }

    public function updatedFormEtos(): void
    {
        $this->numberTouched = true;
    }

    public function updatedFormProtocolnum(): void
    {
        $this->numberTouched = true;
        $this->replacePlaceholder = false;
    }

    /**
     * R1e/R1f: "Σχετικοί αριθμοί" and "Λέξεις κλειδιά" as tags. Enter, a comma or leaving the box adds what was typed;
     * a click on a tag edits it in place; ✕ removes it. The stored value stays the same text (App\Support\TagList).
     */
    public function addTag(string $field, string $typed): void
    {
        $this->form[$this->tagField($field)] = $this->tags($field)->add($this->form[$field], $typed);
    }

    public function editTag(string $field, int $index, string $typed): void
    {
        $this->form[$this->tagField($field)] = $this->tags($field)->replace($this->form[$field], $index, $typed);
    }

    public function removeTag(string $field, int $index): void
    {
        $this->form[$this->tagField($field)] = $this->tags($field)->remove($this->form[$field], $index);
    }

    private function tagField(string $field): string
    {
        abort_unless(in_array($field, ['sxetiko', 'keywords'], true), 400);
        return $field;
    }

    private function tags(string $field): \App\Support\TagList
    {
        return \App\Support\TagList::for($this->tagField($field), (int) ($this->form['etos'] ?: $this->activeYear()));
    }

    /**
     * @param ?string $then R1k: after the save, go there (a page of this application) instead of the protocol
     * @param bool $withoutFolder R1t: the user saw the warning and keeps the new protocol without a folder
     */
    public function save(?string $then = null, bool $withoutFolder = false)
    {
        if ($withoutFolder && $then === null) {
            $then = $this->thenAfterFolder;   // the answer to the folder question goes where the first save was going
        }
        $result = $this->persist($then, $withoutFolder);

        return $result ? $this->done($result, $this->protocolId ? 'Οι αλλαγές αποθηκεύτηκαν.' : "Καταχωρίστηκε με αριθμό {$result->protocol->protocolnum}/{$result->protocol->etos}.", $then) : null;
    }

    /**
     * R7b (owner, 2026-12-04): «Αποστολή» of the receipt with changes not saved: the receipt is made from the saved
     * protocol, so the form is saved first (the browser asked the user, resources/modern/unsaved.js) and the receipt
     * then sent with what the form showed. A wrong address refuses before anything is saved; a save refused (errors)
     * sends nothing. The page reloads with both outcomes in its notice.
     */
    public function saveAndSendReceipt()
    {
        if (! $this->protocolId) {
            return null;
        }
        $to = trim($this->receiptEmail);
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->addError('receipt_email', 'Μη έγκυρη διεύθυνση email.');
            return null;
        }
        $again = $this->secondReceiptAsked();
        if (! $again && ($sent = \App\Services\Mail\ReceiptRetries::alreadySent((int) $this->protocolId, $to)) !== null) {
            $this->receiptAgain = $to;   // asked here, before the save takes the page away
            $this->dispatch('toast', message: $sent, type: 'error');
            return null;
        }
        $result = $this->persist();
        if (! $result) {
            return null;
        }
        try {
            $sent = app(ProtocolWriter::class)->emailReceipt(Auth::user(), $result->protocol->fresh(), $to, $again);
            array_push($result->messages, ...array_map(fn ($note) => "Στάλθηκε η απόδειξη: $note", $sent->messages));
            array_push($result->warnings, ...$sent->warnings);
            if ($sent->receiptLater !== null) {
                $result->messages[] = $sent->receiptLater;   // R5zl
            }
        } catch (AuthorizationException|\Illuminate\Validation\ValidationException $e) {
            $result->warnings[] = 'Η απόδειξη δεν στάλθηκε: ' . ($e instanceof AuthorizationException ? $e->getMessage() : $e->validator->errors()->first());
        }

        return $this->done($result, 'Οι αλλαγές αποθηκεύτηκαν.');
    }

    /** The save itself (ProtocolWriter), or null when refused: errors, the folder question or not allowed. */
    private function persist(?string $then = null, bool $withoutFolder = false): ?SaveResult
    {
        $writer = app(ProtocolWriter::class);   // not injected: Livewire would fill it with the browser's argument
        // Z33 (C6): only the form's own fields: $form is the browser's to change, and a key it added (email_date,
        // protocolnum_proposed, diekperaiosi …) won over the component's own below
        $input = array_intersect_key($this->form, array_flip(self::FIELDS)) + [
            'diekperaiosi' => array_merge(array_map(fn ($id) => "d$id", $this->handle), array_map(fn ($id) => "e$id", $this->inform)),
            'replace_placeholder' => $this->replacePlaceholder,
            'protocolnum_proposed' => '',   // any number typed in the new form is the user's choice (B03)
        ];
        // R1c: an empty subject takes the attachment's name (shown greyed in the field before saving)
        if (trim((string) $this->form['thema']) === '' && ($guess = $this->suggestedSubject())) {
            $input['thema'] = $guess;
        }
        // R1r: filled in from an e-mail file still among the new files: its date, as when registering from the inbox
        if (! $this->protocolId && $this->emailDate !== null && $this->emailSourceIndex() !== null) {
            $input['email_date'] = $this->emailDate;
        }
        // FS03: the folder suggested for it (as shown under «Φάκελος»), counted with the save
        $input['folder_suggested'] = $this->folderSuggestion()['fakelos'] ?? null;
        $adas = array_values($this->uploadAdas);
        $files = array_map(fn ($f, $i) => ['file' => $f, 'ada' => $adas[$i] ?? null], array_values((array) $this->uploads), array_keys(array_values((array) $this->uploads)));
        if (trim($this->newAda) !== '') {
            $files[] = ['file' => null, 'ada' => $this->newAda];
        }
        try {
            $result = $this->protocolId
                ? $writer->update(Auth::user(), $this->protocol(), $input, $files, $this->loaded)
                : $writer->create(Auth::user(), $input, $files, askFolder: ! $withoutFolder);
        } catch (\App\Services\Protocols\ProtocolChanged $e) {
            // Z33 (C31): changed meanwhile by someone else too: said at the field once; its value now is the new starting
            // point, so «Αποθήκευση» again keeps what the user typed
            $this->loaded = array_merge($this->loaded, $writer->fingerprints($e->current));
            $this->setErrorBag(new \Illuminate\Support\MessageBag($e->errors()));
            $this->dispatch('form-refused');
            return null;
        } catch (AuthorizationException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
            return null;
        } catch (\Illuminate\Validation\ValidationException $e) {
            // R1l (owner, 2026-11-25): refused: the errors at their fields as before, and the browser brings the first one
            // into view (the field can be far from the floating «Αποθήκευση»; resources/modern/app.js)
            $this->setErrorBag(new \Illuminate\Support\MessageBag($e->errors()));
            $this->noFolderWarned = ! $withoutFolder;   // R1t: the folder warning with the errors, not after them
            $this->thenAfterFolder = $then;
            $this->dispatch('form-refused');
            return null;
        } catch (\App\Services\Protocols\FolderNotChosen) {
            // R1t: nothing else wrong, but no folder: the warning under «Φάκελος», brought into view as an error is
            $this->resetErrorBag();
            $this->noFolderWarned = true;
            $this->thenAfterFolder = $then;
            $this->dispatch('form-refused');
            return null;
        }
        return $result;
    }

    /** R5zl: the address the user was told about: a receipt went there already, or may have. The next press sends a second one */
    public string $receiptAgain = '';

    /** @return bool this press is the answer to that */
    private function secondReceiptAsked(): bool
    {
        $asked = $this->receiptAgain !== '' && $this->receiptAgain === trim($this->receiptEmail);
        $this->receiptAgain = '';

        return $asked;
    }

    public function sendReceipt(ProtocolWriter $writer): void
    {
        $protocol = $this->protocol();
        $before = (string) $protocol->paratiriseis;
        try {
            $result = $writer->emailReceipt(Auth::user(), $protocol, $this->receiptEmail, $this->secondReceiptAsked());
        } catch (AuthorizationException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
            return;
        }
        if ($result->warnings) {
            $this->receiptAgain = $result->receiptAgain ? trim($this->receiptEmail) : '';
            $this->dispatch('toast', message: $result->warnings[0], type: 'error');
            return;
        }
        $this->receiptEmail = '';
        if ($result->receiptLater !== null) {   // R5zl: no note yet: it is written when it is sent
            $this->dispatch('toast', message: $result->receiptLater, type: 'info');
            return;
        }
        // R1x (owner, 2026-12-03): the note the writer stored in Παρατηρήσεις shows in the field at once, appended to
        // what the field holds (text typed and not yet saved stays); before, the field kept its old text and a later
        // save wrote it back over the note
        if ($note = $result->messages[0] ?? null) {
            $current = $this->form['paratiriseis'];
            $this->form['paratiriseis'] = ($current !== '' ? $current . ', ' : '') . $note;
            // Z33 (C31): the note is saved: Παρατηρήσεις starts from what it showed before the user typed plus the note
            // (text typed and not saved is still a change). Review (R10): not simply the notes saved now: a note
            // someone else added since the page opened is in them, and the save, seeing the field differ, wrote over it
            $print = fn (string $v) => $writer->fingerprints(['paratiriseis' => $v])['paratiriseis'];
            $was = $this->loaded['paratiriseis'] ?? null;
            $this->loaded['paratiriseis'] = match ($was) {
                $print($current) => $print($this->form['paratiriseis']),            // nothing typed: the field as it shows now
                $print($before) => $print((string) $result->protocol->paratiriseis),  // nobody else: the notes saved now
                default => ProtocolWriter::UNKNOWN_START,   // typed here and changed elsewhere: refused once at the save
            };
            $this->dispatch('saved-note', field: 'paratiriseis', note: $note);   // already saved: not an unsaved change
        }
        $this->dispatch('toast', message: 'Στάλθηκε η απόδειξη: ' . ($result->messages[0] ?? ''), type: 'success');
    }

    public function assignOnly(ProtocolWriter $writer)
    {
        $result = $writer->assign(Auth::user(), $this->protocol(),
            array_merge(array_map(fn ($id) => "d$id", $this->handle), array_map(fn ($id) => "e$id", $this->inform)), $this->form['diekp_eos']);
        return $this->done($result, 'Η ανάθεση αποθηκεύτηκε.');
    }

    public function markDone(ProtocolWriter $writer)
    {
        $protocol = $this->protocol();
        $writer->markDone(Auth::user(), $protocol, $this->form['diekp_date'] ?: Carbon::today()->format(DateInput::FORMAT));
        session()->flash('notification', ['message' => 'Καταχωρίστηκε η ημερομηνία διεκπεραίωσης.', 'alert-type' => 'success']);
        return $this->redirect(url("/home/{$protocol->id}"));
    }

    public function removeAttachment(int $attachmentId, ProtocolWriter $writer): void
    {
        $attachment = Attachment::where('protocol_id', $this->protocolId)->findOrFail($attachmentId);
        try {
            $writer->removeAttachment(Auth::user(), $attachment);
            // R4s: the notice opens the trash's files, where the one who deleted it finds it
            $this->dispatch('toast', message: "Το «{$attachment->name}» μεταφέρθηκε στον κάδο.", type: 'success',
                url: url('/trash?tab=files'), label: 'Άνοιγμα κάδου');
        } catch (AuthorizationException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    /** R4d: rename an attachment (the name shown; the file keeps its path) */
    public function renameAttachment(int $attachmentId, string $name, ProtocolWriter $writer): void
    {
        $attachment = Attachment::where('protocol_id', $this->protocolId)->findOrFail($attachmentId);
        $before = $attachment->name;
        try {
            $after = $writer->renameAttachment(Auth::user(), $attachment, mb_substr($name, 0, 1000));
            if ($after !== $before) {
                $this->dispatch('toast', message: "Μετονομάστηκε σε «{$after}».", type: 'success');
            }
        } catch (AuthorizationException|\InvalidArgumentException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    /**
     * Z17e review: the browser sends a selection in several requests (batches of at most the per-file limit); the
     * refusals of all of them are shown together, so they are cleared once, here, when a selection starts.
     */
    #[\Livewire\Attributes\Locked]
    public bool $pickedBatches = false;

    public function newSelection(): void
    {
        $this->resetErrorBag('picked');
        $this->pickedBatches = true;
    }

    /**
     * Z33 (C44): the upload endpoint takes 20 requests a minute per user (config/livewire.php, Z17b), and a file over half
     * the size limit goes up alone. A batch the throttle refused came back as «ίσως είναι πολύ μεγάλο ή διακόπηκε η
     * σύνδεση», which was wrong, and its files were missing. Now the page asks how long to wait (uploadWait()), waits and
     * sends that batch again; nothing is said here meanwhile. Any other failure keeps Livewire's message.
     */
    public function _uploadErrored($name, $errorsInJson, $isMultiple)
    {
        if ($errorsInJson === null && self::uploadWaitFor(Auth::user()) > 0) {
            $this->dispatch('upload:errored', name: $name)->self();
            return;
        }

        return $this->traitUploadErrored($name, $errorsInJson, $isMultiple);
    }

    /** Z33 (C44): seconds until the upload throttle takes this user's files again (0: now) */
    public function uploadWait(): int
    {
        return self::uploadWaitFor(Auth::user());
    }

    /** Z33 (C44): the files the page gave up on after waiting for the upload throttle, named under the drop zone */
    public function uploadGaveUp(array $names): void
    {
        $names = array_map(fn ($n) => '«' . mb_substr((string) $n, 0, 200) . '»', array_slice(array_filter($names, 'is_string'), 0, 50));
        if ($names) {
            $this->addError('picked', 'Δεν ανέβηκαν, γιατί στάλθηκαν πολλά αρχεία σε λίγο χρόνο: ' . implode(', ', $names)
                . '. Επιλέξτε τα ξανά σε ένα λεπτό.');
        }
    }

    /**
     * Z33 (C44): the upload throttle's state for $user, read from its own middleware («throttle:N,M,prefix»): its key is
     * the prefix and the hashed user id, as Laravel's ThrottleRequests makes it
     */
    public static function uploadWaitFor(?User $user): int
    {
        foreach ((array) config('livewire.temporary_file_upload.middleware') as $middleware) {
            if ($user && preg_match('/^throttle:(\d+),\d+,(.+)$/', (string) $middleware, $m)) {
                $key = $m[2] . sha1((string) $user->getAuthIdentifier());

                return \Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, (int) $m[1])
                    ? max(1, \Illuminate\Support\Facades\RateLimiter::availableIn($key)) : 0;
            }
        }

        return 0;
    }

    public function updatedPicked(): void
    {
        if (! $this->pickedBatches) {
            $this->resetErrorBag('picked');
        }
        $refused = [];
        $picked = (array) $this->picked;
        foreach ($picked as $file) {
            // R4a: refused at once (size, types that run code), the others are added
            if ($why = \App\Support\SafeFile::refuse($file)) {
                $refused[] = $why;
                continue;
            }
            $this->uploads[] = $file;
            $this->uploadAdas[] = '';
            // R1r: an e-mail file in a new protocol fills the form in, and its attachments become new files
            // review of R1r: one e-mail fills the form; another .eml while it is there is only attached (no mixing of two
            // e-mails' fields, date or receipt address)
            if (! $this->protocolId && \App\Services\Mail\EmailUpload::is($file)) {
                if ($this->emailSourceIndex() === null) {
                    $refused = [...$refused, ...$this->fillFromEmail($file)];
                } else {
                    $this->emailNotice = "Η φόρμα έχει ήδη συμπληρωθεί από άλλο email: το «{$file->getClientOriginalName()}» "
                        .'επισυνάφθηκε χωρίς να αλλάξει η φόρμα. Για να συμπληρωθεί από αυτό, αφαιρέστε πρώτα το προηγούμενο.';
                }
            }
        }
        $this->picked = [];
        // R1s: the browser brings the e-mail's note at the top of the form into view
        if ($this->emailNotice !== '' && ! $this->protocolId && collect((array) $picked)->contains(fn ($f) => \App\Services\Mail\EmailUpload::is($f))) {
            $this->dispatch('form-email-filled');
        }
        if ($refused) {
            $this->addError('picked', implode(' ', $refused));
        }
    }

    /**
     * R7f: the e-mail dropped on the list, taken as if it had been dropped here (the same checks, fields, attachments and
     * note); once: the page asks for it right after it opens.
     */
    public function takeListEmail(): void
    {
        $name = $this->listEmailFile;
        $this->listEmailFile = '';
        if ($name === '' || $this->protocolId || $this->copyOf) {
            return;
        }
        $file = ListEmailDrop::stored($name);
        if ($file === null) {
            $this->emailNotice = 'Το email που ρίξατε στη λίστα δεν βρέθηκε πια. Ρίξτε το ξανά εδώ, στα Συνημμένα.';
            return;
        }
        $this->newSelection();
        $this->picked = [$file];
        $this->updatedPicked();
    }

    /**
     * R1r (owner, 2026-12-01): the fields the e-mail fills in, only those still empty (what the user typed stays) and only
     * those the user may change; then the user checks the form and saves it.
     *
     * @return list<string> attachments refused (SafeFile)
     */
    private function fillFromEmail(\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file): array
    {
        $mail = \App\Services\Mail\EmailUpload::read($file, Auth::user());
        if ($mail === null) {
            $this->emailNotice = "Το «{$file->getClientOriginalName()}» δεν διαβάστηκε ως email: επισυνάφθηκε χωρίς να συμπληρωθεί η φόρμα.";
            return [];
        }
        $access = ProtocolAccess::for(Auth::user(), new Protocol());
        $filled = [];
        foreach (\App\Services\Mail\EmailUpload::FIELDS as $field => $part) {
            $value = $mail['fields'][$field] ?? '';
            if ($value !== '' && $access->{$part} && trim((string) $this->form[$field]) === '') {
                $this->form[$field] = $value;
                $filled[] = self::LABELS[$field];
            }
        }
        $this->emailSource = $file->getFilename();
        $this->emailSender = in_array(self::LABELS['in_arxi_ekdosis'], $filled, true) ? $mail['sender'] : '';
        $this->emailDate = $mail['email_date'];
        $this->emailReplyTo = $mail['reply_to'];

        $refused = [];
        $added = 0;
        foreach ($mail['files'] as $part) {
            if ($why = \App\Support\SafeFile::refuse($part)) {
                $refused[] = $why;
                $part->delete();
                continue;
            }
            $this->uploads[] = $part;
            $this->uploadAdas[] = '';
            $added++;
        }

        $subject = $mail['subject'] !== '' ? "«{$mail['subject']}»" : 'χωρίς θέμα';
        $this->emailNotice = "Από το email $subject "
            .($filled ? 'συμπληρώθηκαν: '.implode(', ', $filled).'.' : 'δεν συμπληρώθηκε κανένα πεδίο: όσα συμπληρώνει είχαν ήδη τιμή.')
            .($added ? ' '.($added === 1 ? 'Προστέθηκε 1 συνημμένο του.' : "Προστέθηκαν $added συνημμένα του.") : '')
            .' Ελέγξτε τη φόρμα και πατήστε Αποθήκευση.';

        return $refused;
    }

    /** R1r: where the e-mail that filled the form is among the new files (its date goes with the save only then), or null */
    private function emailSourceIndex(): ?int
    {
        if ($this->emailSource === '') {
            return null;
        }
        foreach (array_values((array) $this->uploads) as $i => $file) {
            if ($file->getFilename() === $this->emailSource) {
                return $i;
            }
        }
        return null;
    }

    /** R1r: the receipt goes to the e-mail's sender only when the user asks (a click), never by itself */
    public function useEmailReplyTo(): void
    {
        $this->form['reply_to_email'] = $this->emailReplyTo;
    }

    public function removeUpload(int $index): void
    {
        // review of R1r: the e-mail that filled the form removed: its date and reply address go with it (the fields stay)
        if ($this->emailSourceIndex() === $index) {
            $this->emailSource = $this->emailSender = $this->emailReplyTo = $this->emailNotice = '';
            $this->emailDate = null;
        }
        $uploads = array_values((array) $this->uploads);
        $adas = array_values($this->uploadAdas);
        unset($uploads[$index], $adas[$index]);
        $this->uploads = array_values($uploads);
        $this->uploadAdas = array_values($adas);
    }

    /** R1c: subject offered from the first new file's name while the subject is empty. */
    /**
     * R1p (owner, 2026-11-26): keywords offered from the subject (once the user leaves Θέμα: it is sent on blur) and the
     * names of the files (just added, and those saved), as in the inbox (R5d/R5e: App\Support\KeywordSuggestions):
     * keywords already in use first, then new significant words; those in the field are left out. Only while the field
     * can be changed.
     *
     * @return list<array{0: string, 1: bool}> [keyword, already in use]
     */
    private function suggestedKeywords(ProtocolAccess $access, \Illuminate\Support\Collection $attachments): array
    {
        $names = array_merge(
            array_map(fn ($f) => (string) $f->getClientOriginalName(), array_values((array) $this->uploads)),
            $attachments->pluck('name')->filter()->all(),
        );
        $subject = trim((string) $this->form['thema']);
        if (! $access->canSave || ! $access->head || ($subject === '' && $names === [])) {
            return [];
        }
        $user = Auth::user();
        // the same caches as the inbox (keywords in use: a minute; spellings of words in subjects: ten minutes)
        $known = \Illuminate\Support\Facades\Cache::remember('inbox-keywords:'.$user->id, 60, fn () => \App\Support\Suggestions::keywords($user));
        $spellings = \Illuminate\Support\Facades\Cache::remember('inbox-spellings:'.$user->id, 600, fn () => \App\Support\Suggestions::spellings($user));
        return \App\Support\KeywordSuggestions::for($subject, '', $known,
            \App\Support\TagList::keywords()->tokens($this->form['keywords']), $names, $spellings);
    }

    /**
     * R1zb (owner, 2026-12-09): a copy offers the original's number for «Σχετικοί αριθμοί», as the keywords are offered:
     * one click adds it; nothing is added unasked. Gone once the field has that number (however it was written).
     */
    private function suggestedRelated(): ?string
    {
        if ($this->copyOfNumber === '') {
            return null;
        }
        $year = (int) ($this->form['etos'] ?: $this->activeYear());
        $have = \App\Services\Protocols\RelatedNumbers::numbers(implode(', ', \App\Support\TagList::related($year)->tokens($this->form['sxetiko'])));
        return in_array($this->copyOfNumber, $have, true) ? null : $this->copyOfNumber;
    }

    /**
     * FS03: the folder suggested for a new protocol, from its subject (or the one its file gives), Αρχή έκδοσης and the
     * files being added; none while editing a saved one.
     *
     * @return array{fakelos: string, describe: string, because: string}|null
     */
    private function folderSuggestion(): ?array
    {
        if ($this->protocolId) {
            return null;
        }
        $subject = trim((string) $this->form['thema']) !== '' ? (string) $this->form['thema'] : $this->suggestedSubject();

        return \App\Services\Folders\Suggestions\FolderSuggestion::for($subject, (string) ($this->form['in_arxi_ekdosis'] ?? ''),
            array_map(fn ($file) => (string) $file->getClientOriginalName(), array_values((array) $this->uploads)));
    }

    /** R1t/R1u: a new protocol with attachments (new files or an ΑΔΑ) and no folder (ProtocolWriter::asksForFolder()) */
    private function asksForFolder(): bool
    {
        $attachments = count((array) $this->uploads) > 0 || trim($this->newAda) !== '';

        return ! $this->protocolId && ProtocolWriter::asksForFolder($this->form['fakelos'], $attachments, $this->form['diekp_date']);
    }

    private function suggestedSubject(): ?string
    {
        foreach ((array) $this->uploads as $file) {
            if ($guess = \App\Support\SubjectFromFile::guess($file->getClientOriginalName())) {
                return $guess;
            }
        }
        return null;
    }

    public function deleteProtocol(ProtocolWriter $writer)
    {
        $protocol = $this->protocol();
        // Z17c: the button's own rule (number unlocked: protocolValidate off), not only the policy (it was callable)
        abort_unless(ProtocolAccess::for(Auth::user(), $protocol)->canDelete, 403);
        $label = "{$protocol->protocolnum}/{$protocol->etos}";
        $writer->delete(Auth::user(), $protocol);
        // R4h: to the trash. R4l (owner, 2026-11-25): only that, with «κάδο» a link to the trash's protocols
        session()->flash('notification', ['message' => "Το πρωτόκολλο $label μεταφέρθηκε στον :link.", 'link' => ['κάδο', '/trash?tab=protocols'],
            'alert-type' => 'success']);
        return $this->redirect(url('/home/list'));
    }

    private function done(SaveResult $result, string $headline, ?string $then = null)
    {
        $lines = '';
        foreach ($result->messages as $line) {
            $lines .= '<li>' . e($line) . '</li>';
        }
        foreach ($result->warnings as $line) {
            $lines .= '<li><strong>' . e($line) . '</strong></li>';
        }
        session()->flash('notification', [
            'message' => e($headline) . ($lines ? "<ul>$lines</ul>" : ''),
            'html' => true,   // Z33 (C20): escaped here, line by line; the layout shows it as it is
            'alert-type' => $result->warnings ? 'warning' : 'success',
        ]);
        return $this->redirect(self::sameSite($then) ?? url("/home/{$result->protocol->id}"));
    }

    /**
     * R1k: a path of this application ("/home/list?x=1"), or null. Only a path is accepted, never a whole address,
     * so a save can never lead to another site.
     */
    public static function sameSite(?string $path): ?string
    {
        $path = trim((string) $path);
        return preg_match('~^/(?![/\\\\])[^\s\\\\]*$~', $path) ? $path : null;
    }

    /**
     * The number field's state: null (not editable), ['auto'], ['free'], ['ahead', [next, typed, empty]], ['taken', Protocol],
     * ['placeholder', Protocol], ['invalid'] or ['too-large']. "Δεσμευμένος" = used by another protocol (owner's term).
     */
    private function numberStatus(ProtocolAccess $access): ?array
    {
        if (! $access->number) {
            return null;
        }
        $status = $this->checkNumber();
        // R1g (owner, 2026-11-18): nothing to say about a number the user did not touch, unless it is a problem
        return ! $this->numberTouched && in_array($status[0], ['free', 'auto'], true) ? ['quiet'] : $status;
    }

    /**
     * R2f (owner, 2026-11-19): a date out of order with the numbers around this one, or after today. A warning, as for a
     * number that exists: the user may still save. Said only to whoever can change the date.
     */
    private function dateWarning(ProtocolAccess $access): ?string
    {
        $typed = trim((string) $this->form['protocoldate']);
        $text = $access->date && $typed !== '' ? DateInput::expand($typed) : null;
        if ($text === null || $text === '' || ! ctype_digit(trim((string) $this->form['etos']))) {
            return null;
        }
        $num = trim((string) $this->form['protocolnum']);
        $number = ctype_digit($num) && (int) $num > 0 ? (int) $num
            : ($this->protocolId ? (int) ($this->drawn ?? $this->protocol())->protocolnum : null);   // a new one numbered on save: after the last
        $date = Carbon::createFromFormat(DateInput::FORMAT, $text)->startOfDay();
        $flag = app(\App\Services\DateOrder::class)->check($date, (int) $this->form['etos'], $number, $this->protocolId);

        return $flag ? \App\Services\DateOrder::message($flag, Auth::user()) : null;
    }

    /**
     * R5zo (owner, 2026-12-17): «Ενεργό έτος πρωτοκόλλησης» still holds a past year (in January, not yet changed by the
     * administrator): said as the new protocol's form opens, to everyone who registers, not only after Αποθήκευση. Red
     * when the save will be refused (Έλεγχοι-περιορισμοί on: ProtocolWriter's own rule), amber when it would be saved
     * in that year. An empty setting follows the calendar year by itself: nothing to say.
     *
     * @return array{active: int, now: int, refused: bool, admin: bool}|null
     */
    private function yearBehind(?User $user): ?array
    {
        $active = (int) Config::getConfigValueOf('yearInUse');
        $now = (int) Carbon::now()->year;
        if ($active === 0 || $active >= $now) {
            return null;
        }

        return ['active' => $active, 'now' => $now, 'refused' => (bool) Config::getConfigValueOf('protocolValidate'),
            'admin' => \App\Support\Roles::of($user) === \App\Support\Roles::ADMIN];
    }

    /** AR01c: a change refused because the year is locked or in ΑΡΙΑΔΝΗ: a message, not an error page */
    public function exception($e, $stopPropagation): void
    {
        if ($e instanceof \App\Services\Archive\YearDetached) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
            $stopPropagation();
        }
    }

    private function checkNumber(): array
    {
        $num = trim($this->form['protocolnum']);
        if ($num === '') {
            return $this->protocolId ? ['invalid'] : ['auto'];
        }
        if (! ctype_digit($num) || (int) $num < 1 || ! ctype_digit(trim($this->form['etos']))) {
            return ['invalid'];
        }
        if ((int) $num > ProtocolNumbering::MAX_NUMBER) {
            return ['too-large'];   // R5zn: said while typing, as the save says it (it said «✔ Ελεύθερος»)
        }
        // AR01c: a year locked or detached to ΑΡΙΑΔΝΗ: never «free» (its numbers are not given again)
        if (\App\Services\Archive\DetachedYears::isFrozen((int) $this->form['etos'])) {
            return ['detached', \App\Services\Archive\DetachedYears::state((int) $this->form['etos'])];
        }
        $other = Protocol::allYears()->where('etos', (int) $this->form['etos'])->where('protocolnum', (int) $num)
            ->when($this->protocolId, fn ($q) => $q->where('id', '!=', $this->protocolId))->first();
        if (! $other) {
            // R5zn (owner, 2026-12-17): free but above the next number (a copy-paste, a key pressed twice): every
            // automatic number would continue after it. A warning, it can be saved; also when a saved one's number changes
            // a saved protocol's own number and year never warn (Codex review of #424: in the legacy mode an older year's)
            $saved = $this->protocolId ? ($this->drawn ?? $this->protocol()) : null;
            $own = $saved && (int) $num === (int) $saved->protocolnum && (int) $this->form['etos'] === (int) $saved->etos;
            $next = $own ? null : app(ProtocolNumbering::class)->nextMovedBy((int) $this->form['etos']);
            return $next !== null && (int) $num > $next ? ['ahead', ['next' => $next, 'typed' => (int) $num, 'empty' => (int) $num - $next]] : ['free'];
        }
        return [ProtocolWriter::isPlaceholder($other) ? 'placeholder' : 'taken', $other];
    }

    /** Other protocols the user may see with the same subject / incoming number + date (were YES/NO dialogs). */
    private function similar(string $field): array
    {
        return $field === 'thema'
            ? \App\Support\SimilarProtocols::sameSubject(Auth::user(), $this->form['thema'], $this->protocolId)
            : \App\Support\SimilarProtocols::sameIncoming(Auth::user(), $this->form['in_num'], $this->form['in_date'], $this->protocolId);
    }

    /*
     * R1i (owner, 2026-11-18): each user arranges the page's sections: drag a section by its handle to another place
     * (two columns and a row below them), collapse it, one or two columns. Saved with the account (UserPreferences).
     */

    /** wire:sort: $id was dropped at $position of $zone */
    public function moveSection(string $id, int $position, string $zone): void
    {
        $layout = UserPreferences::formLayout(Auth::user());
        if (! isset(UserPreferences::FORM_SECTIONS[$id]) || ! in_array($zone, UserPreferences::FORM_ZONES, true)) {
            return;
        }
        foreach ($layout['zones'] as $z => $ids) {
            $layout['zones'][$z] = array_values(array_diff($ids, [$id]));
        }
        array_splice($layout['zones'][$zone], max(0, min($position, count($layout['zones'][$zone]))), 0, [$id]);
        UserPreferences::setFormLayout(Auth::user(), $layout);
    }

    public function toggleSection(string $id): void
    {
        $layout = UserPreferences::formLayout(Auth::user());
        $layout['collapsed'] = in_array($id, $layout['collapsed'], true)
            ? array_values(array_diff($layout['collapsed'], [$id]))
            : [...$layout['collapsed'], $id];
        UserPreferences::setFormLayout(Auth::user(), $layout);
    }

    public function setColumns(int $columns): void
    {
        $layout = UserPreferences::formLayout(Auth::user());
        $layout['columns'] = $columns;
        UserPreferences::setFormLayout(Auth::user(), $layout);
        $this->dispatch('form-columns', columns: UserPreferences::formLayout(Auth::user())['columns']);   // R1za: the ⚙ menu's check
    }

    public function resetLayout(): void
    {
        UserPreferences::resetFormLayout(Auth::user());
        $this->dispatch('form-columns', columns: UserPreferences::FORM_DEFAULT['columns']);   // R1za
    }

    public function render()
    {
        $protocol = $this->drawn = $this->protocol();   // read after the request's action, so it shows what was just saved
        $user = Auth::user();
        $access = ProtocolAccess::for($user, $protocol);
        $isReader = ProtocolPolicy::role($user) === ProtocolPolicy::READER;

        return view('livewire.protocol-form', [
            'layout' => UserPreferences::formLayout($user),
            'protocol' => $protocol,
            'access' => $access,
            'title' => match (true) {
                $this->copyOf !== null => 'Αντιγραφή ως νέο πρωτόκολλο',
                ! $protocol->exists => 'Νέο πρωτόκολλο',
                $access->canSave => 'Επεξεργασία πρωτοκόλλου',
                default => 'Πρωτόκολλο',
            },
            'numberStatus' => $this->numberStatus($access),
            'dateWarning' => $this->dateWarning($access),
            'yearBehind' => $protocol->exists ? null : $this->yearBehind($user),
            'nextNumber' => $protocol->exists ? null : app(ProtocolNumbering::class)->next((int) ($this->form['etos'] ?: $this->activeYear())),
            'sameSubject' => $this->similar('thema'),
            'sameIncoming' => $this->similar('in_num'),
            'related' => \App\Support\RelatedNumbers::resolve($this->form['sxetiko'], (int) ($this->form['etos'] ?: $this->activeYear())),
            'keywords' => \App\Support\TagList::keywords()->tokens($this->form['keywords']),
            'folder' => $this->form['fakelos'] !== '' ? Keepvalue::where('fakelos', $this->form['fakelos'])->first(['fakelos', 'describe']) : null,
            // R1d: the folder's automatic assignments, when this save will apply them (new protocol, or a new folder)
            'autoAssign' => (! $protocol->exists || trim((string) $protocol->fakelos) !== trim($this->form['fakelos']))
                && ($rules = \App\Support\FolderRules::for($this->form['fakelos'])) ? \App\Support\FolderRules::describe($this->form['fakelos'], $rules) : null,
            'mayChangeKeep' => (bool) Config::getConfigValueOf('allowUserChangeKeepSelect'),   // R6d
            'keepYears' => Keepvalue::whereNotNull('keep')->distinct()->orderBy('keep')->pluck('keep'),
            'keepWords' => Keepvalue::whereNotNull('keep_alt')->distinct()->orderBy('keep_alt')->pluck('keep_alt'),
            'users' => User::get_writers_and_admins(),
            'creator' => $protocol->exists ? User::find($protocol->user_id) : null,
            // Z34: «Τελευταία αλλαγή» names who changed it last (the history's newest entry by a user), not the registrant;
            // without one (older than the history, or its entries cleaned up) only the time and who registered it
            'lastEditor' => $protocol->exists ? $this->lastEditor($protocol) : null,
            'historyPopover' => $protocol->exists && \App\Support\Roles::managesProtocols($user),   // X03 (ProtocolHistoryController checks it again)
            'attachments' => $attachments = ($protocol->exists ? $protocol->attachments : collect()),
            'suggestedKeywords' => $this->suggestedKeywords($access, $attachments),   // R1p
            'suggestedRelated' => $this->suggestedRelated(),   // R1zb
            'canComplete' => $protocol->exists && ! $access->canSave && $access->doneDate && $user->can('complete', $protocol),
            'isReader' => $isReader,
            'canEmailReceipt' => $protocol->exists && ! $isReader,
            'diavgeiaUrl' => Config::getConfigValueOf('diavgeiaUrl'),
            'suggestedSubject' => trim((string) $this->form['thema']) === '' ? $this->suggestedSubject() : null,
            'folderSuggestion' => $access->head ? $this->folderSuggestion() : null,   // FS03
            // R1t: the warning stays while the folder is empty; a folder chosen (or a completion date typed) ends it
            'noFolderWarning' => $this->noFolderWarned && $access->head && $this->asksForFolder(),
            'doneNeedsFolder' => ProtocolWriter::doneNeedsFolder($this->form['fakelos'], DateInput::expand((string) $this->form['diekp_date']) ?? $this->form['diekp_date'],
                $this->storedDoneDate, $access->head),
        ]);
    }

    /** Z34: the name of who changed $protocol last, from the history (Ιστορικό ενεργειών); null when it has no such entry */
    private function lastEditor(Protocol $protocol): ?string
    {
        $entry = \App\Models\AuditEntry::where('protocol_id', $protocol->id)->where('entity_type', 'protocol')
            ->whereNotNull('username')->orderByDesc('id')->first(['user_id', 'username']);
        if (! $entry) {
            return null;
        }

        return User::whereKey($entry->user_id)->value('name') ?? $entry->username;
    }
}
