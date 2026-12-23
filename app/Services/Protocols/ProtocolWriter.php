<?php

namespace App\Services\Protocols;

use App\Models\Attachment;
use App\Models\Config;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Mail\ReceiptRetries;
use App\Services\Mail\SendFailure;
use App\Services\OutgoingMail;
use App\Services\ProtocolNumberTaken;
use App\Services\ProtocolNumbering;
use App\Support\Assignments;
use App\Support\FolderRules;
use App\Support\DateInput;
use App\Support\FileNames;
use App\Support\TextInput;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * R1a: saving a protocol, in one place for every screen (legacy form now, the rebuilt form in R1b).
 *
 * Input: the form's fields (dates as typed: "9/4/25", "09/04/2025" …; assignments as ["d14", "e10"] or "d14,e10").
 * What it does, in order: cleans every text (TextInput), applies who may change what (ProtocolAccess: locked parts
 * keep their stored value whatever is posted), validates, takes the number (B03/B08 rules, ΕΛΕΥΘΕΡΟ placeholder),
 * saves the protocol and its assignments, stores new attachments (unstamped since R4f; size/hash), moves files when the folder
 * changes, links related numbers both ways, and sends the assignment / receipt e-mails.
 *
 * Errors the user can fix come back as a ValidationException with field keys, never as an SQL error.
 */
final class ProtocolWriter
{
    /** Thema of a protocol that only keeps a number free (created by hand); a manual number may replace it. */
    public const PLACEHOLDER = 'ΕΛΕΥΘΕΡΟ';

    public const SINGLE_LINE = ['fakelos', 'thema', 'in_num', 'in_topos_ekdosis', 'in_arxi_ekdosis', 'in_paraliptis', 'out_to'];
    public const MULTI_LINE = ['in_perilipsi', 'out_perilipsi', 'paratiriseis'];
    public const LISTS = ['keywords', 'sxetiko'];
    public const DATES = ['protocoldate', 'in_date', 'out_date', 'diekp_eos', 'diekp_date'];

    /**
     * R1t (owner, 2026-12-02): a protocol with «Διεκπεραιώθηκε την» has a folder. Without one it may wait (pending, a
     * placeholder), but a completed protocol is filed: its folder is where it is found and where its files go
     * (arxeio/<folder>/). Shown under «Φάκελος»; DONE_NEEDS_FOLDER_SHORT under the date.
     */
    public const DONE_NEEDS_FOLDER = 'Το πρωτόκολλο δεν μπορεί να αποθηκευτεί χωρίς φάκελο, γιατί έχει ημερομηνία στο «Διεκπεραιώθηκε την»: '
        . 'ένα διεκπεραιωμένο πρωτόκολλο αρχειοθετείται στον φάκελό του (εκεί βρίσκεται και εκεί πηγαίνουν τα συνημμένα του). '
        . 'Επιλέξτε φάκελο ή σβήστε την ημερομηνία διεκπεραίωσης.';
    /** R1u: a new protocol without a subject */
    public const SUBJECT_REQUIRED = 'Συμπληρώστε το θέμα: χωρίς θέμα δεν καταχωρίζεται νέο πρωτόκολλο. Για να κρατήσετε αριθμό, γράψτε «ΕΛΕΥΘΕΡΟ».';
    public const DONE_NEEDS_FOLDER_SHORT = 'Χρειάζεται φάκελος (Γενικά → Φάκελος) για να καταχωριστεί η διεκπεραίωση.';

    /**
     * R1t / R1w: a done date needs a folder when it is set or changed now ($stored: the saved one, d/m/Y) by a user who
     * can choose the folder ($head)
     */
    public static function doneNeedsFolder(?string $folder, ?string $doneDate, ?string $stored, bool $head): bool
    {
        $doneDate = trim((string) $doneDate);

        return $head && $doneDate !== '' && $doneDate !== self::INVALID && trim((string) $folder) === ''
            && $doneDate !== trim((string) $stored);
    }

    /** Fields of each part of the form (see ProtocolAccess) */
    public const SECTIONS = [
        'head' => ['fakelos', 'thema', 'sxetiko', 'keywords', 'paratiriseis'],
        'in' => ['in_num', 'in_date', 'in_topos_ekdosis', 'in_arxi_ekdosis', 'in_paraliptis', 'in_perilipsi'],
        'out' => ['out_to', 'out_date', 'out_perilipsi'],
        'doneDate' => ['diekp_date'],
    ];

    /** VARCHAR(255) columns; the TEXT ones take Protocol::LONG_TEXT_MAX, paratiriseis (MEDIUMTEXT) more */
    private const SHORT = ['fakelos', 'in_num', 'in_topos_ekdosis', 'in_paraliptis', 'out_to', 'sxetiko', 'keywords'];
    private const LONG = ['thema', 'in_arxi_ekdosis', 'in_perilipsi', 'out_perilipsi'];

    public function __construct(
        private ProtocolNumbering $numbering,
        private AssignmentMail $assignmentMail,
        private OutgoingMail $outgoing,
    ) {}

    /**
     * @param list<array{file?: ?UploadedFile, ada?: ?string, content?: string, name?: string, mime?: string, stamp?: bool, dir?: string, prefix?: string}> $attachments
     *        a row is an uploaded file, a ΑΔΑ, or (R5c, e-mail registration) a file's content with its name and type
     * @param bool $allOrNothing R5c (e-mail registration, R5a rule): if a file cannot be stored, nothing is kept (files,
     *        attachment rows, the protocol itself) and AttachmentsNotSaved is thrown, so the e-mail can be registered
     *        again; otherwise a file that fails is a warning on the saved protocol
     * @throws ValidationException
     * @throws AttachmentsNotSaved
     */
    /**
     * @param bool $askFolder R1t: the form's first save: a new protocol that normally has a folder and has none is not
     *        saved; FolderNotChosen is thrown once everything else is valid (the user then chooses, see asksForFolder())
     * @param \App\Services\Mail\InboxTicket|null $ticket R5zk: the e-mail registered without the mail server; with
     *        $allOrNothing: claimed in the protocol's transaction, released to the mover once the files are stored
     * @throws \App\Services\Mail\EmailAlreadyRegistered nothing was saved
     */
    public function create(User $user, array $input, array $attachments = [], bool $allOrNothing = false, bool $askFolder = false, ?\App\Services\Mail\InboxTicket $ticket = null): SaveResult
    {
        $access = ProtocolAccess::for($user, new Protocol());
        // readers may not register protocols (review of R1b: the form's save could be called directly; the old POST
        // route had the writer middleware)
        if (! $access->canSave) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Δεν επιτρέπεται η καταχώριση πρωτοκόλλου.');
        }
        $v = $this->clean($input);
        $record = $this->pick($v, $access, null);
        $assignments = $access->canAssign ? $v['assignments'] : [];
        $record['diekp_eos'] = $access->canAssign ? $v['diekp_eos'] : null;

        $etos = $access->number ? $v['etos'] : (int) (Config::getConfigValueOf('yearInUse') ?: Carbon::now()->year);
        $record['protocoldate'] = $access->date ? $v['protocoldate'] : Carbon::today()->format(DateInput::FORMAT);

        $manual = $access->number && $this->numbering->isManual($input['protocolnum'] ?? null, $input['protocolnum_proposed'] ?? null);
        $posted = (int) ($input['protocolnum'] ?? 0);
        // R6d: only an administrator with "Έλεγχοι καταχώρισης" off chooses the number; for everyone else it is given
        // on save (was: with safeNewProtocolNum off, any posted number was taken, from any user)
        $chosen = $manual ? $posted : null;

        $raw = $this->rawNumberErrors($input, $access->number, $manual);
        $this->validate($v, $record, $assignments, $assignments, $access, null, $etos, $manual ? $posted : null, $raw, $attachments);
        if ($askFolder && $access->head && self::asksForFolder($record['fakelos'], self::addsAttachments($attachments), $record['diekp_date'])) {
            throw new FolderNotChosen();
        }
        // R1d: the folder's automatic assignments, whoever registers (after the checks: they are not the user's doing)
        [$assignments, $auto] = FolderRules::merge($assignments, FolderRules::for($record['fakelos'] ?? null));

        $data = $this->toColumns($record) + ['user_id' => $user->id, 'etos' => $etos];
        $replaced = false;
        // FS03: the folder suggested while registering (the inbox or the form say which), counted in the save's own
        // transaction: taken or another folder
        $counted = function (Protocol $protocol) use ($input, $record, $ticket): Protocol {
            $ticket?->claim($protocol);
            \App\Services\Folders\Suggestions\FolderSuggestion::count($input['folder_suggested'] ?? null, $record['fakelos'] ?? null);
            return $protocol;
        };
        try {
            if ($chosen === null) {
                $protocol = $this->numbering->create($etos, null, fn (int $num) => $counted($this->insert($data + ['protocolnum' => $num], $assignments)));
            } else {
                $protocol = $this->numbering->locked(function () use ($etos, $chosen, $data, $assignments, $v, &$replaced, $counted) {
                    $holder = Protocol::where('etos', $etos)->where('protocolnum', $chosen)->lockForUpdate()->first();
                    if (! $holder) {
                        return $counted($this->insert($data + ['protocolnum' => $chosen], $assignments));
                    }
                    $this->assertReplaceable($holder, $v['replace_placeholder']);
                    // the placeholder becomes the new protocol: same row, number and year; everything else replaced
                    $holder->forceFill($data);
                    $holder->diekperaiosi = Assignments::asText($assignments);
                    $holder->created_at = Carbon::now();
                    $holder->save();
                    $replaced = true;
                    return $counted($holder);
                });
            }
        } catch (\App\Services\ProtocolNumberingBusy|\App\Services\ProtocolNumbersExhausted $e) {
            throw ValidationException::withMessages(['protocolnum' => $e->getMessage()]);   // Z49, Z50: nothing saved, the form kept
        } catch (ProtocolNumberTaken|\Illuminate\Database\UniqueConstraintViolationException) {
            // Z33 (C32): no number chosen, the numbering found none free: its own message (it said «αριθμός 0 υπάρχει ήδη»)
            throw ValidationException::withMessages(['protocolnum' => $chosen === null ? self::NO_FREE_NUMBER : $this->takenMessage($chosen, $etos)]);
        }

        $result = new SaveResult($protocol->fresh(), $replaced);
        if ($replaced) {
            $result->messages[] = "Αντικαταστάθηκε το «" . self::PLACEHOLDER . "» πρωτόκολλο {$protocol->protocolnum}/{$protocol->etos}.";
        }
        if ($auto) {
            $result->messages[] = FolderRules::describe((string) $record['fakelos'], $auto);
        }
        if ($allOrNothing) {
            $written = [];
            try {
                $this->storeAttachments($result, $attachments, $v, $written);
            } catch (\Throwable $e) {
                report($e);
                throw new AttachmentsNotSaved(previous: $e, undone: $this->undoCreate($result->protocol, $written, $ticket));
            }
            if ($ticket !== null) {
                // before the e-mails below: a request cut off while they are sent left a complete protocol
                try {
                    $ticket->stored();
                } catch (\Throwable $e) {
                    report($e);   // stays «saving»: an administrator is asked, nothing is lost
                }
            }
            $attachments = [];
        }
        // the protocol is saved: from here on a failure is a warning on the saved protocol, never a reason to register
        // it again (review of R1a: a retry created a second protocol)
        $this->afterCommit($result, fn () => $this->afterSave($result, $v, [], $assignments, $attachments, $user));
        // FS02: with «Εκμάθηση σε κάθε καταχώριση» on, its words go into the folder suggestion (never fails the save)
        \App\Services\Folders\Suggestions\FolderSuggester::learnOne($result->protocol);
        $this->afterCommit($result, fn () => $this->receiptOnSave($result, $user, $v['reply_to_email'], $v['email_date']));

        return $result;
    }

    private function afterCommit(SaveResult $result, callable $step): void
    {
        try {
            $step();
        } catch (\Throwable $e) {
            report($e);
            $result->warnings[] = 'Το πρωτόκολλο αποθηκεύτηκε, αλλά κάτι από τα υπόλοιπα (συνημμένα, email) απέτυχε: ελέγξτε το και επαναλάβετε μόνο ό,τι λείπει.';
        }
    }

    /**
     * Number and year as typed, before they become integers (review of R1a: "12.5" or "2026x" were cast to 12 / 2026).
     * @return array<string, string>
     */
    private function rawNumberErrors(array $input, bool $mayChoose, bool $numberChosen): array
    {
        $errors = [];
        if ($numberChosen && ! preg_match('/^\d+$/', trim((string) ($input['protocolnum'] ?? '')))) {
            $errors['protocolnum'] = 'Ο Αρ. Πρωτοκόλλου πρέπει να είναι θετικός ακέραιος.';
        }
        if ($mayChoose && ! preg_match('/^\d{4}$/', trim((string) ($input['etos'] ?? '')))) {
            $errors['etos'] = 'Το έτος πρέπει να είναι τετραψήφιος αριθμός.';
        }
        return $errors;
    }

    /**
     * @param list<array{file?: ?UploadedFile, ada?: ?string}> $attachments
     * @throws ValidationException
     * @throws \Illuminate\Auth\Access\AuthorizationException when the user may not change this protocol at all
     */
    /**
     * @param array<string, mixed>|null $loaded Z33 (C31): what the form started from: fingerprints() of the values
     *        formValues() gave when the page opened (the same keys as $input). With them only what the user changed is written: a field
     *        posted as it was loaded keeps what the protocol holds now, so a change made meanwhile by someone else (the
     *        done date and its note, an assignment, a receipt's note) is not undone; a field both changed is refused
     *        (ProtocolChanged). Without them (the tests' saveProtocol(), scripts) every posted field is written.
     */
    public function update(User $user, Protocol $protocol, array $input, array $attachments = [], ?array $loaded = null): SaveResult
    {
        $s = $this->prepareUpdate($user, $protocol, $input, $attachments, $loaded);
        try {
            // Z49 (Codex review R02): the merge above read the protocol before the lock. Two saves of the same protocol
            // at the same moment both merged against the row as it was, and the second wrote its answer over the
            // first's: its assignments, computed before, removed one the first had just added. Under the lock the row
            // is locked and read again; when it changed in between, everything is worked out again against it.
            $this->numbering->locked(function () use ($user, &$protocol, $input, $attachments, $loaded, &$s) {
                $fresh = Protocol::whereKey($protocol->getKey())->lockForUpdate()->first();
                if ($fresh === null) {
                    throw new \Illuminate\Database\Eloquent\ModelNotFoundException('protocol '.$protocol->getKey().' is gone');
                }
                if (self::formValues($fresh) !== $s['basis']) {
                    $protocol = $fresh;
                    $s = $this->prepareUpdate($user, $fresh, $input, $attachments, $loaded);
                }
                if (Protocol::where('etos', $s['etos'])->where('protocolnum', $s['num'])->where('id', '!=', $protocol->id)->exists()) {
                    throw new ProtocolNumberTaken($s['num'], $s['etos']);
                }
                $protocol->forceFill($s['data']);
                $protocol->diekperaiosi = Assignments::asText($s['assignments']);
                $protocol->save();
            });
        } catch (\App\Services\ProtocolNumberingBusy|\App\Services\ProtocolNumbersExhausted $e) {
            throw ValidationException::withMessages(['protocolnum' => $e->getMessage()]);   // Z49, Z50: nothing saved, the form kept
        } catch (ProtocolNumberTaken|\Illuminate\Database\UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['protocolnum' => $this->takenMessage($s['num'], $s['etos'])]);
        }

        $result = new SaveResult($protocol->fresh());
        if ($s['auto']) {
            $result->messages[] = FolderRules::describe((string) $s['record']['fakelos'], $s['auto']);
        }
        if ($s['oldFolder'] !== (string) $result->protocol->fakelos) {
            $oldFolder = $s['oldFolder'];
            $this->afterCommit($result, fn () => $this->moveFiles($result, $oldFolder));
        }
        $this->afterCommit($result, fn () => $this->afterSave($result, $s['v'], $s['before'], $s['assignments'], $attachments, $user));

        return $result;
    }

    /**
     * What update() writes, worked out from the protocol as given: the access check, the merge with what the form
     * started from, the checks. Z49: also called again under the lock when the protocol changed meanwhile.
     *
     * @return array{basis: array<string, mixed>, v: array<string, mixed>, record: array<string, mixed>, before: list<array{user_id:int, type:string}>,
     *               assignments: list<array{user_id:int, type:string}>, auto: array, oldFolder: string, data: array<string, mixed>, etos: int, num: int}
     */
    private function prepareUpdate(User $user, Protocol $protocol, array $input, array $attachments, ?array $loaded): array
    {
        $basis = self::formValues($protocol);
        $access = ProtocolAccess::for($user, $protocol);
        if (! $access->canSave || \Illuminate\Support\Facades\Gate::forUser($user)->denies('update', $protocol)) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Δεν επιτρέπεται η αλλαγή αυτού του πρωτοκόλλου.');
        }
        if ($loaded !== null) {
            $input = $this->merge($input, $loaded, $protocol, $access);
        }
        $v = $this->clean($input);
        $record = $this->pick($v, $access, $protocol);
        $before = $protocol->assignments->map(fn ($a) => ['user_id' => (int) $a->user_id, 'type' => $a->type])->all();
        // only administrators and assigners change assignments and the deadline (the form disables both for the
        // others, so nothing was posted and the old update emptied them: review of R1a)
        $assignments = $access->canAssign ? $v['assignments'] : $before;
        $record['diekp_eos'] = $access->canAssign ? $v['diekp_eos'] : $this->stored($protocol, 'diekp_eos');
        $record['protocoldate'] = $access->date ? $v['protocoldate'] : $this->stored($protocol, 'protocoldate');
        $etos = $access->number ? $v['etos'] : (int) $protocol->etos;
        $num = $access->number ? (int) ($input['protocolnum'] ?? 0) : (int) $protocol->protocolnum;

        $key = fn ($a) => $a['type'] . $a['user_id'];
        $added = array_values(array_filter($assignments, fn ($a) => ! in_array($key($a), array_map($key, $before), true)));
        $raw = $this->rawNumberErrors($input, $access->number, $access->number);
        $this->validate($v, $record, $assignments, $added, $access, $protocol, $etos, $access->number ? $num : null, $raw, $attachments);
        if ($protocol->attachments()->exists() && ! $record['fakelos']) {
            throw ValidationException::withMessages(['fakelos' => 'Ο Φάκελος πρωτοκόλλου με συνημμένα αρχεία δεν μπορεί να είναι κενός. Για να γίνει αυτό, διαγράψτε πρώτα τα συνημμένα.']);
        }

        $oldFolder = (string) $protocol->fakelos;
        // R1d: moved into a folder with automatic assignments: its users are added (the same folder again adds nothing,
        // so a user an assigner removed by hand stays removed)
        $auto = [];
        if (trim((string) ($record['fakelos'] ?? '')) !== trim($oldFolder)) {
            [$assignments, $auto] = FolderRules::merge($assignments, FolderRules::for($record['fakelos'] ?? null));
        }
        // Z03 (security review): user_id stays the one who registered it (it decides «own entries» and what a limited
        // user sees); it used to become whoever saved last, which handed the protocol, and its rights, to the saver.
        // Who changed what is in the audit log (X01).
        $data = $this->toColumns($record) + ['etos' => $etos, 'protocolnum' => $num];

        return compact('basis', 'v', 'record', 'before', 'assignments', 'auto', 'oldFolder', 'data', 'etos', 'num');
    }

    /**
     * Z33 (C31): a protocol's values in the form's shape (the keys of ProtocolForm's fields that are columns, dates
     * d/m/Y, the assignments as ["d14", "e10"]): what a form starts from, and what merge() compares with.
     *
     * @return array<string, mixed>
     */
    public static function formValues(Protocol $protocol): array
    {
        $values = [];
        foreach ([...self::SINGLE_LINE, ...self::MULTI_LINE, ...self::LISTS] as $f) {
            $values[$f] = (string) $protocol->getAttribute($f);
        }
        foreach (self::DATES as $f) {
            $values[$f] = (string) $protocol->dateOf($f)?->format(DateInput::FORMAT);
        }
        $values['etos'] = (string) $protocol->etos;
        $values['protocolnum'] = (string) $protocol->protocolnum;
        $values['diekperaiosi'] = $protocol->assignments->map(fn ($a) => $a->type . $a->user_id)->values()->all();

        return $values;
    }

    /**
     * Z33 review (R12): what a form keeps of the values it started from (formValues()): a fingerprint per field, not a
     * second copy. The browser sends the form's snapshot back with every request and Livewire refuses one over 1 MB,
     * so a copy of Παρατηρήσεις (up to 1,000,000 characters) halved how long the notes could grow before every request
     * of the form failed. Texts and dates as clean() makes them (merge() compared those), the number as typed and
     * trimmed, the assignments as they are (merge() applies their additions and removals). Only the keys given.
     *
     * @param array<string, mixed> $values the form's shape
     * @return array<string, mixed>
     */
    public function fingerprints(array $values): array
    {
        $clean = $this->clean($values);
        $prints = [];
        foreach ([...self::SINGLE_LINE, ...self::MULTI_LINE, ...self::LISTS, ...self::DATES, 'etos', 'protocolnum', 'diekperaiosi'] as $f) {
            if (! array_key_exists($f, $values)) {
                continue;
            }
            $prints[$f] = match ($f) {
                'diekperaiosi' => array_values((array) $values[$f]),
                'protocolnum' => self::print(trim(is_scalar($values[$f]) ? (string) $values[$f] : '')),
                default => self::print($clean[$f]),
            };
        }

        return $prints;
    }

    private static function print(mixed $value): string
    {
        return hash('xxh128', serialize($value));
    }

    /**
     * Z33 review (R10): a starting value no fingerprint matches: the form does not know what it showed before the user
     * typed (a receipt's note added while someone else had changed the notes), so a change both sides made is refused
     * once at the save, as when both typed (merge())
     */
    public const UNKNOWN_START = 'unknown';

    /** Z33 (C31): the fields merge() compares, each with the part of ProtocolAccess that may change it */
    private const MERGED = ['etos' => 'number', 'protocolnum' => 'number', 'protocoldate' => 'date', 'diekp_eos' => 'canAssign'];

    /**
     * Z33 (C31): three-way merge of a save from a form opened earlier. For each field: posted as loaded → what the
     * protocol holds now; changed by this user only → the posted value; changed by both, differently → refused
     * (ProtocolChanged, with the values now). Assignments: this user's additions and removals applied to the ones now.
     *
     * @throws ProtocolChanged
     */
    private function merge(array $input, array $loaded, Protocol $protocol, ProtocolAccess $access): array
    {
        $now = self::formValues($protocol);
        $fields = self::MERGED;
        foreach (self::SECTIONS as $section => $names) {
            $fields += array_fill_keys($names, $section);
        }
        // R12: compared as fingerprints (the form keeps no copy of the values)
        $current = $this->fingerprints($now);
        [$posted, $before] = [$this->fingerprints($input), $loaded + $current];
        $conflicts = $values = [];
        foreach ($fields as $f => $part) {
            if (! $access->{$part} || ! array_key_exists($f, $input)) {
                continue;   // not this user's to change: the writer keeps the stored value anyway (pick())
            }
            [$mine, $was, $is] = [$posted[$f], $before[$f], $current[$f]];
            if ($mine === $was) {
                $input[$f] = $now[$f];   // not changed here: what it holds now
            } elseif ($is !== $was && $is !== $mine) {
                $conflicts[$f] = self::changedMessage($now[$f], is_string($input[$f]) ? $input[$f] : '');
                $values[$f] = $now[$f];
            }
        }
        if ($conflicts) {
            throw ProtocolChanged::fields($conflicts, $values);
        }
        if ($access->canAssign && array_key_exists('diekperaiosi', $input)) {
            $key = fn (array $a) => $a['type'] . $a['user_id'];
            $mine = array_map($key, $this->clean($input)['assignments']);
            $was = array_map($key, Assignments::parse(implode(',', (array) ($loaded['diekperaiosi'] ?? $now['diekperaiosi']))));
            $is = array_map($key, Assignments::parse(implode(',', $now['diekperaiosi'])));
            $input['diekperaiosi'] = array_values(array_unique([...array_diff($is, array_diff($was, $mine)), ...array_diff($mine, $was)]));
        }

        return $input;
    }

    /** How much of a value a refusal shows */
    private const SHOWN = 150;

    /**
     * @param string $mine the user's value: Z33 review (R11), of a long value the refusal shows the part where it starts
     *        to differ from it, not its beginning: what others add to Παρατηρήσεις (done, receipt and assignment
     *        notes) is appended at the end, and the beginning was what the user had seen already
     */
    private static function changedMessage(?string $now, string $mine): string
    {
        $now = trim((string) $now);
        $length = mb_strlen($now);
        if ($length > self::SHOWN) {
            // the common start in bytes (strspn over the XOR), cut back to a whole character
            $same = mb_strlen(mb_strcut($now, 0, strspn($now ^ $mine, "\0")));
            $from = max(0, min($same - 20, $length - self::SHOWN));   // a little of what comes before, for orientation
            $part = ($from > 0 ? '…' : '') . mb_substr($now, $from, self::SHOWN) . ($from + self::SHOWN < $length ? '…' : '');
        }
        $shown = $now === '' ? 'κενό' : '«' . ($part ?? $now) . '»';

        return "Άλλος χρήστης το άλλαξε αφού ανοίξατε τη σελίδα· τώρα έχει: $shown. Με νέα «Αποθήκευση» κρατιέται η δική σας τιμή· "
            . 'για να δείτε τις αλλαγές του, ανοίξτε ξανά το πρωτόκολλο (αντιγράψτε πρώτα ό,τι γράψατε).';
    }

    /**
     * R1b: "Διεκπεραιώθηκε": the done date, by anyone the policy allows (also a reader assigned for διεκπεραίωση,
     * who can't save the form). Noted in Παρατηρήσεις, as the legacy button did.
     */
    public function markDone(User $user, Protocol $protocol, string $date): void
    {
        \App\Services\Archive\DetachedYears::assertProtocolWritable($protocol);   // AR01c
        \Illuminate\Support\Facades\Gate::forUser($user)->authorize('complete', $protocol);
        // Z03 (security review): the same rule as the form's button (setting «nobody may edit», the time limit): the
        // button was hidden, the action could still be called
        if (! ProtocolAccess::for($user, $protocol)->doneDate) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Δεν επιτρέπεται πια η αλλαγή της ημερομηνίας διεκπεραίωσης.');
        }
        $day = DateInput::expand($date);
        if (! $day) {
            throw ValidationException::withMessages(['diekp_date' => 'Η ημερομηνία δεν είναι έγκυρη (ηη/μμ/εεεε).']);
        }
        // R1w (owner, 2026-12-02, question 7c): the button marks a protocol done also without a folder: its users cannot
        // choose one; the list flags it (⚠) until someone who can edit the protocol files it
        $note = Carbon::now()->format('d/m/Y H:i:s') . ' διεκπεραιώθηκε από ' . $user->name;
        $protocol->forceFill([
            'diekp_date' => CarbonImmutable::createFromFormat('!' . DateInput::FORMAT, $day)->format('Y-m-d'),
            'paratiriseis' => ($protocol->paratiriseis ? $protocol->paratiriseis . ', ' : '') . $note,
        ])->save();
    }

    /**
     * R1b: change only the assignments and the deadline ("Ανάθεση"), for administrators and assigners also when the
     * rest of the protocol is locked for them. The done date is cleared, as the legacy button did.
     *
     * @param list<string>|string $assignments  ["d14", "e10"] or "d14,e10"
     * @param bool $notify FR08: false: they get the e-mail itself (forwarded), so no second one, unless the save setting asks for it
     */
    public function assign(User $user, Protocol $protocol, array|string $assignments, ?string $deadline, bool $notify = true): SaveResult
    {
        \App\Services\Archive\DetachedYears::assertProtocolWritable($protocol);   // AR01c
        \Illuminate\Support\Facades\Gate::forUser($user)->authorize('assign', $protocol);
        $rows = Assignments::parse(is_array($assignments) ? implode(',', $assignments) : $assignments);
        if (! $rows) {
            throw ValidationException::withMessages(['diekperaiosi' => 'Επιλέξτε σε ποιον ανατίθεται.']);
        }
        if (User::whereIn('id', array_column($rows, 'user_id'))->count() < count(array_unique(array_column($rows, 'user_id')))) {
            throw ValidationException::withMessages(['diekperaiosi' => 'Άγνωστος χρήστης στην ανάθεση.']);
        }
        $raw = TextInput::clean($deadline);
        $day = $raw === null ? null : DateInput::expand($raw);
        if ($raw !== null && ! $day) {
            throw ValidationException::withMessages(['diekp_eos' => 'Η ημερομηνία δεν είναι έγκυρη (ηη/μμ/εεεε).']);
        }
        $before = $protocol->assignments->map(fn ($a) => ['user_id' => (int) $a->user_id, 'type' => $a->type])->all();
        $protocol->forceFill([
            'diekp_eos' => $day ? CarbonImmutable::createFromFormat('!' . DateInput::FORMAT, $day)->format('Y-m-d') : null,
            'diekp_date' => null,
        ]);
        $protocol->diekperaiosi = Assignments::asText($rows);
        $protocol->save();

        // the explicit "Ανάθεση" always notifies the users it adds (legacy button), whatever the save setting
        $result = new SaveResult($protocol->fresh());
        $old = array_map(fn ($a) => $a['type'] . $a['user_id'], $before);
        foreach ($rows as $a) {
            if ($notify && ! in_array($a['type'] . $a['user_id'], $old, true) && ($line = $this->assignmentMail->send($result->protocol, $a['user_id'], $a['type'], $user))) {
                $result->messages[] = $line;
            }
        }
        return $result;
    }

    /**
     * R1b: delete a protocol (administrators; the form offers it with "Έλεγχοι καταχώρισης" OFF). R4h: to the trash
     * (ProtocolTrash): its number is free again, it can be restored; its attachments go to the trash with it (R4b).
     */
    public function delete(User $user, Protocol $protocol): \App\Models\TrashedProtocol
    {
        \App\Services\Archive\DetachedYears::assertProtocolWritable($protocol);   // AR01c
        \Illuminate\Support\Facades\Gate::forUser($user)->authorize('delete', $protocol);
        return app(ProtocolTrash::class)->trash($user, $protocol);
    }

    /** R1b/R4b: an attachment to the trash (restorable for the retention days, see Attachments\Trash). */
    public function removeAttachment(User $user, Attachment $attachment): void
    {
        \App\Services\Archive\DetachedYears::assertAttachmentWritable($attachment);   // AR01c
        $protocol = $attachment->protocol;
        if (! $protocol || ! ProtocolAccess::for($user, $protocol)->canSave || \Illuminate\Support\Facades\Gate::forUser($user)->denies('update', $protocol)) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Δεν επιτρέπεται η διαγραφή αυτού του συνημμένου.');
        }
        app(\App\Services\Attachments\Trash::class)->trash($attachment, $user);
    }

    /**
     * R4d: rename an attachment. Only the name shown (attachments.name) changes; the file keeps its path. The extension
     * stays the one the attachment has (typed again, it is not doubled); characters not allowed in file names are
     * replaced as on upload (FileNames::clean). Same rule as removing one: whoever may save the protocol.
     *
     * @return string the new name
     * @throws \Illuminate\Auth\Access\AuthorizationException
     * @throws \InvalidArgumentException when nothing usable is typed
     */
    public function renameAttachment(User $user, Attachment $attachment, string $typed): string
    {
        \App\Services\Archive\DetachedYears::assertAttachmentWritable($attachment);   // AR01c
        $protocol = $attachment->protocol;
        if (! $protocol || ! ProtocolAccess::for($user, $protocol)->canSave || \Illuminate\Support\Facades\Gate::forUser($user)->denies('update', $protocol)) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Δεν επιτρέπεται η μετονομασία αυτού του συνημμένου.');
        }
        if ($attachment->trashed() || (string) $attachment->savedPath === '') {
            throw new \InvalidArgumentException('Μόνο συνημμένα με αρχείο μετονομάζονται.');
        }
        $extension = self::extensionOf($attachment);
        $base = trim(TextInput::clean($typed) ?? '');
        if ($extension !== '' && mb_strtolower(mb_substr($base, -mb_strlen($extension) - 1)) === '.' . mb_strtolower($extension)) {
            $base = mb_substr($base, 0, -mb_strlen($extension) - 1);   // typed with its extension
        }
        $base = rtrim($base, ' .');
        if (trim($base, ' .-') === '') {
            throw new \InvalidArgumentException('Γράψτε το νέο όνομα.');
        }
        // cleaned with a dummy extension, so a dot in the base is never read as the extension
        $clean = \App\Support\FileNames::clean($base . '.' . ($extension !== '' ? $extension : 'x'));
        $name = $extension !== '' ? $clean : substr($clean, 0, -2);
        if ($name !== $attachment->name) {
            $attachment->name = $name;
            $attachment->save();
        }
        return $name;
    }

    /** R4d: the extension a renamed attachment keeps: its name's, or else its stored file's */
    public static function extensionOf(Attachment $attachment): string
    {
        $extension = pathinfo((string) $attachment->name, PATHINFO_EXTENSION);
        return $extension !== '' ? $extension : pathinfo((string) $attachment->savedPath, PATHINFO_EXTENSION);
    }

    /**
     * R1t (owner, 2026-12-02): a protocol is normally filed in a folder. R1u (owner, 2026-12-02): the question is asked
     * when the new protocol has attachments (files, or an ΑΔΑ): they are what is filed (arxeio/<folder>/). Without
     * attachments and without «Διεκπεραιώθηκε την» it may wait without a folder, whatever its subject (a pending one,
     * an «ΕΛΕΥΘΕΡΟ» placeholder). With «Διεκπεραιώθηκε την» a folder is a must (validate()), not a question.
     */
    public static function asksForFolder(?string $folder, bool $hasAttachments, ?string $doneDate): bool
    {
        return $hasAttachments && trim((string) $folder) === '' && trim((string) $doneDate) === '';
    }

    /** R1u: the attachment rows of a save that add something (a file, an e-mail's content or an ΑΔΑ) */
    private static function addsAttachments(array $attachments): bool
    {
        foreach ($attachments as $row) {
            if (($row['file'] ?? null) || ($row['content'] ?? null) !== null || TextInput::clean($row['ada'] ?? null) !== null) {
                return true;
            }
        }
        return false;
    }

    public static function isPlaceholder(Protocol $p): bool
    {
        $t = mb_strtoupper(trim((string) $p->thema, " \t\n.!-*"));
        return strtr($t, ['Έ' => 'Ε']) === self::PLACEHOLDER;
    }

    /**
     * Cleaned values of everything the form may send: texts (TextInput), dates as dd/mm/yyyy (or the marker
     * INVALID), assignments as rows.
     */
    public function clean(array $input): array
    {
        $v = [];
        foreach (self::SINGLE_LINE as $f) {
            $v[$f] = TextInput::clean($input[$f] ?? null);
        }
        foreach (self::MULTI_LINE as $f) {
            $v[$f] = TextInput::clean($input[$f] ?? null, multiline: true);
        }
        foreach (self::LISTS as $f) {
            $v[$f] = TextInput::list($input[$f] ?? null);
        }
        foreach (self::DATES as $f) {
            $raw = TextInput::clean($input[$f] ?? null);
            $v[$f] = $raw === null ? null : (DateInput::expand($raw) ?? self::INVALID);
        }
        $a = $input['diekperaiosi'] ?? [];
        $v['assignments'] = Assignments::parse(is_array($a) ? implode(',', $a) : (string) $a);
        $v['etos'] = (int) ($input['etos'] ?? 0);
        $v['keep'] = TextInput::clean($input['keep'] ?? null);
        $v['reply_to_email'] = TextInput::clean($input['reply_to_email'] ?? null);
        // R5c: registering an e-mail: its date ("the message you sent on …") and the e-mail form of the receipt
        $v['email_date'] = TextInput::clean($input['email_date'] ?? null);
        $v['replace_placeholder'] = filter_var($input['replace_placeholder'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return $v;
    }

    public const INVALID = "\0invalid";

    /** The values to store for the parts the user may change; the stored ones for the rest. */
    private function pick(array $v, ProtocolAccess $access, ?Protocol $stored): array
    {
        $record = [];
        foreach (self::SECTIONS as $section => $fields) {
            foreach ($fields as $f) {
                $record[$f] = ($stored === null || $access->{$section}) ? $v[$f] : $this->stored($stored, $f);
            }
        }
        return $record;
    }

    /** A stored value in the form's shape (dates dd/mm/yyyy) */
    private function stored(Protocol $p, string $field): ?string
    {
        if (in_array($field, self::DATES, true)) {
            return $p->dateOf($field)?->format(DateInput::FORMAT);
        }
        $value = $p->getAttribute($field);
        return $value === null ? null : (string) $value;
    }

    /** @param int|null $num the number the user chose (null: given by the application) */
    /**
     * @param list<array{user_id:int, type:string}> $newAssignments  the ones this save adds: only they must be
     *        existing users (an old assignment to a user deleted since is kept, D02; review of R1a)
     * @param array<string, string> $errors  found before (number/year as typed)
     */
    private function validate(array $v, array $record, array $assignments, array $newAssignments, ProtocolAccess $access, ?Protocol $protocol, int $etos, ?int $num, array $errors = [], array $attachments = []): void
    {
        foreach (self::DATES as $f) {
            if (($record[$f] ?? null) === self::INVALID) {
                $errors[$f] = 'Η ημερομηνία δεν είναι έγκυρη (ηη/μμ/εεεε).';
            }
        }
        if (! $record['protocoldate']) {
            $errors['protocoldate'] = 'Συμπληρώστε την ημερομηνία πρωτοκόλλου.';
        }
        if ($access->number && ($etos < 1000 || $etos > 9999) && ! isset($errors['etos'])) {
            $errors['etos'] = 'Το έτος πρέπει να είναι τετραψήφιος αριθμός.';
        }
        if ($num !== null && $num < 1 && ! isset($errors['protocolnum'])) {
            $errors['protocolnum'] = 'Ο Αρ. Πρωτοκόλλου πρέπει να είναι θετικός ακέραιος.';
        }
        // Z17c (second security review): a typo like 99999999 made the next numbers follow it and the gap check list
        // every number before it (memory: the list failed for everybody)
        if ($num !== null && $num > self::MAX_NUMBER && ! isset($errors['protocolnum'])) {
            $errors['protocolnum'] = self::tooLargeMessage();
        }
        foreach (self::SHORT as $f) {
            if (mb_strlen((string) $record[$f]) > 255) {
                $errors[$f] = 'Έως 255 χαρακτήρες.';
            }
        }
        foreach (self::LONG as $f) {
            if (mb_strlen((string) $record[$f]) > Protocol::LONG_TEXT_MAX) {
                $errors[$f] = 'Έως ' . Protocol::LONG_TEXT_MAX . ' χαρακτήρες.';
            }
        }
        if (mb_strlen((string) $record['paratiriseis']) > 1_000_000) {
            $errors['paratiriseis'] = 'Πολύ μεγάλο κείμενο.';
        }
        // the folder becomes part of the attachments' path (arxeio/<folder>/…): no way out of it
        if ($record['fakelos'] !== null && preg_match('~(^|/)\.\.(/|$)|^/|\\\\|\x00~', $record['fakelos'])) {
            $errors['fakelos'] = 'Μη έγκυρος φάκελος.';
        }
        // Z03 (security review): arxeio/backups holds the database copies (DatabaseBackup::DIR): a protocol's files
        // there would show in the administrator's Backup list (and could be taken for a copy, or deleted from there)
        // Z17b (second security review): compared after the path is normalized as the disk does it («./backups»,
        // «.//backups» are arxeio/backups too)
        $segments = array_values(array_filter(array_map('trim', explode('/', (string) $record['fakelos'])), fn (string $s) => $s !== '' && $s !== '.'));
        if ($record['fakelos'] !== null && strtolower($segments[0] ?? '') === basename(\App\Services\DatabaseBackup::DIR)) {
            $errors['fakelos'] = 'Ο φάκελος «backups» κρατά τα αντίγραφα ασφαλείας: επιλέξτε άλλον φάκελο.';
        }
        // R1u (owner, 2026-12-02): a new protocol has at least a subject, whatever the settings («the bare minimum»);
        // a number is reserved with the subject «ΕΛΕΥΘΕΡΟ». R1v: the setting allowEmptyProtocol is gone (owner, 2026-12-02).
        if ($protocol === null && trim((string) $record['thema']) === '') {
            $errors['thema'] = self::SUBJECT_REQUIRED;
        }
        // R1t: completed means filed: no «Διεκπεραιώθηκε την» without a folder. R1w (owner, 2026-12-02, question 7 b–c):
        // only when the date is set or changed in this save (an old protocol completed without a folder saves as it is),
        // and only for a user who can choose the folder (as the «Διεκπεραιώθηκε» button)
        if (self::doneNeedsFolder($record['fakelos'], $record['diekp_date'], $protocol?->dateOf('diekp_date')?->format(DateInput::FORMAT), $access->head)) {
            $errors['fakelos'] ??= self::DONE_NEEDS_FOLDER;
            $errors['diekp_date'] ??= self::DONE_NEEDS_FOLDER_SHORT;
        }
        if ($v['reply_to_email'] !== null && ! filter_var($v['reply_to_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['reply_to_email'] = 'Μη έγκυρη διεύθυνση email.';
        }
        $refused = [];
        foreach ($attachments as $row) {
            if (mb_strlen((string) TextInput::clean($row['ada'] ?? null)) > 255) {
                $errors['ada'] = 'Ο ΑΔΑ είναι έως 255 χαρακτήρες.';
            }
            // R4a: size and type of every new file, whichever screen sent it
            if (($row['file'] ?? null) instanceof UploadedFile && ($why = \App\Support\SafeFile::refuse($row['file']))) {
                $refused[] = $why;
            }
        }
        if ($refused) {
            $errors['uploads'] = implode(' ', $refused);
        }
        if ($newAssignments && User::whereIn('id', array_column($newAssignments, 'user_id'))->count() < count(array_unique(array_column($newAssignments, 'user_id')))) {
            $errors['diekperaiosi'] = 'Άγνωστος χρήστης στην ανάθεση.';
        }

        if (Config::getConfigValueOf('protocolValidate')) {
            $currentYear = (int) Carbon::now()->year;
            if ($protocol === null && $etos !== $currentYear) {
                $when = $etos < $currentYear ? 'παρελθόν' : 'μέλλον';
                $errors['etos'] = "Δεν μπορείτε να καταχωρίσετε Νέο Πρωτόκολλο στο $when έτος $etos. Αλλάξτε στις ρυθμίσεις το «Ενεργό έτος πρωτοκόλλησης» σε $currentYear (αρίθμηση από το 1) ή κενό (επόμενος αριθμός).";
            }
            $filled = fn (string $f) => ($record[$f] ?? null) !== null && $record[$f] !== '';
            // R1v (owner, 2026-12-02): «Επιτρέπεται πρωτόκολλο χωρίς θέμα» was removed; a saved protocol without a subject
            // gets one at its next save, as with the setting off (its default)
            if (! $filled('thema')) {
                $errors['thema'] ??= 'Συμπληρώστε το θέμα.';
            }
            $in = ['in_num', 'in_date', 'in_topos_ekdosis', 'in_arxi_ekdosis'];
            $need = [
                'in_date' => [['in_num', 'in_topos_ekdosis', 'in_arxi_ekdosis'], 'Συμπληρώστε την ημερομηνία έκδοσης.'],
                'in_topos_ekdosis' => [['in_num', 'in_date', 'in_arxi_ekdosis'], 'Συμπληρώστε τον τόπο έκδοσης.'],
                'in_arxi_ekdosis' => [['in_num', 'in_date', 'in_topos_ekdosis'], 'Συμπληρώστε την αρχή έκδοσης.'],
                'in_paraliptis' => [$in, 'Συμπληρώστε τον παραλήπτη.'],
                'out_date' => [['out_to', 'out_perilipsi'], 'Συμπληρώστε την ημερομηνία εξερχομένου.'],
                'out_to' => [['out_date', 'out_perilipsi'], 'Συμπληρώστε σε ποιον απευθύνεται.'],
            ];
            if ($v['email_date'] !== null) {
                unset($need['in_topos_ekdosis']);   // an e-mail has no place of issue (the old inbox did not ask for it)
            }
            foreach ($need as $f => [$with, $message]) {
                if (! $filled($f) && collect($with)->contains($filled)) {
                    $errors[$f] ??= $message;
                }
            }
            $handled = collect($assignments)->contains(fn ($a) => $a['type'] === Assignments::HANDLE);
            if ($handled && ! $filled('diekp_date') && collect(['out_to', 'out_date', 'out_perilipsi'])->contains($filled)) {
                $errors['diekp_date'] ??= 'Συμπληρώστε την ημερομηνία διεκπεραίωσης.';
            }
        }
        // AR01c: never into, out of or inside a year locked or detached to ΑΡΙΑΔΝΗ, for every role and whatever
        // «Έλεγχοι καταχώρισης» say (outside their block); the stored year is read again (a form loaded before the lock)
        foreach (array_unique(array_filter([$etos, $protocol ? (int) $protocol->getOriginal('etos') : null])) as $year) {
            if (\App\Services\Archive\DetachedYears::isFrozen((int) $year)) {
                $errors['etos'] = \App\Services\Archive\DetachedYears::message((int) $year);
                break;
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Form values (dates dd/mm/yyyy) → column values (dates Y-m-d). */
    private function toColumns(array $record): array
    {
        $out = [];
        foreach ($record as $f => $value) {
            $out[$f] = in_array($f, self::DATES, true) && $value !== null
                ? CarbonImmutable::createFromFormat('!' . DateInput::FORMAT, $value)->format('Y-m-d')
                : $value;
        }
        return $out;
    }

    private function insert(array $data, array $assignments): Protocol
    {
        $protocol = new Protocol();
        $protocol->forceFill($data);
        $protocol->diekperaiosi = Assignments::asText($assignments);
        $protocol->save();
        return $protocol;
    }

    private function assertReplaceable(Protocol $holder, bool $confirmed): void
    {
        $label = "{$holder->protocolnum}/{$holder->etos}";
        if (! self::isPlaceholder($holder)) {
            throw ValidationException::withMessages(['protocolnum' => $this->takenMessage($holder->protocolnum, $holder->etos)]);
        }
        if (Attachment::withTrashed()->where('protocol_id', $holder->id)->exists()) {
            throw ValidationException::withMessages(['protocolnum' => "Ο Αρ. Πρωτοκόλλου $label είναι «" . self::PLACEHOLDER . "» αλλά έχει συνημμένα: δεν αντικαθίσταται αυτόματα."]);
        }
        if (! $confirmed) {
            throw ValidationException::withMessages([
                'protocolnum' => "Ο Αρ. Πρωτοκόλλου $label είναι κρατημένος ως «" . self::PLACEHOLDER . "».",
                'replace_placeholder' => 'Επιβεβαιώστε ότι το νέο πρωτόκολλο παίρνει τη θέση του.',
            ]);
        }
    }

    /** Z17c; R5zn: the form says the same while the number is typed */
    public static function tooLargeMessage(): string
    {
        return 'Ο Αρ. Πρωτοκόλλου είναι έως '.number_format(self::MAX_NUMBER, 0, ',', '.').'.';
    }

    private function takenMessage(int $num, int $etos): string
    {
        return "Ο Αρ. Πρωτοκόλλου $num υπάρχει ήδη για το έτος $etos. Επιλέξτε άλλον αριθμό.";
    }

    /** Attachments, related numbers both ways, assignment e-mails. */
    private function afterSave(SaveResult $result, array $v, array $before, array $after, array $attachments, User $by): void
    {
        $protocol = $result->protocol;
        $this->storeAttachments($result, $attachments, $v);

        if (Config::getConfigValueOf('saveCycleSxetiko') && $protocol->sxetiko) {
            (new RelatedNumbers)->linkOnSave($protocol, $by);   // docs/RELATED-NUMBERS.md
        }

        if (Config::getConfigValueOf('sendEmailOnDiekperaiosiChange')) {
            $key = fn ($a) => $a['type'] . $a['user_id'];
            $old = array_map($key, $before);
            foreach ($after as $a) {
                if (! in_array($key($a), $old, true) && ($line = $this->assignmentMail->send($protocol, $a['user_id'], $a['type'], $by))) {
                    $result->messages[] = $line;
                }
            }
        }
    }

    /**
     * @param list<array{file?: ?UploadedFile, ada?: ?string, content?: string, name?: string, mime?: string, stamp?: bool, dir?: string, prefix?: string}> $attachments
     * @param list<string>|null $written strict mode (all or nothing): the paths stored so far; a file that fails throws
     */
    private function storeAttachments(SaveResult $result, array $attachments, array $v, ?array &$written = null): void
    {
        $protocol = $result->protocol;
        $strict = $written !== null;
        $date = $protocol->dateOf('protocoldate');
        // R6d: unless "Ελεύθερη επιλογή χρόνου διατήρησης" is on, the retention is the folder's, whatever was sent
        $keep = Config::getConfigValueOf('allowUserChangeKeepSelect') ? $v['keep'] : (Keepvalue::retentionOf($protocol->fakelos) ?: null);
        $expires = ($keep !== null && is_numeric($keep) && $date) ? $date->addYears((int) $keep)->format('Y-m-d') : null;

        $stored = [];   // review of R1r: the paths stored by this save
        foreach ($attachments as $row) {
            $file = $row['file'] ?? null;
            $content = $row['content'] ?? null;
            $ada = TextInput::clean($row['ada'] ?? null);
            if (! $file && $content === null && $ada === null) {
                continue;
            }
            // "dir": where the file goes when the protocol has no folder (the e-mail's own copy: arxeio/emails)
            $dir = $protocol->fakelos === null && isset($row['dir']) ? $row['dir'] : self::folderPath($protocol->fakelos);
            $name = $mime = $path = null;
            if ($file || $content !== null) {
                $name = $file
                    ? FileNames::clean($file->getClientOriginalName(), $file->getClientMimeType())
                    : FileNames::clean((string) ($row['name'] ?? ''), $row['mime'] ?? null);
                $mime = $file ? $file->getMimeType() : ($row['mime'] ?? null);
                if ($file && $mime === 'text/html' && \App\Support\SafeFile::sniff($file) === 'message/rfc822') {
                    $mime = 'message/rfc822';   // R1y: an e-mail saved by Thunderbird, not a page
                }
                $prefix = $protocol->protocolnum . '-' . $date?->format('Ymd') . '_' . ($row['prefix'] ?? '');
                $storeAs = $this->storedName($protocol, $dir, $name, FileNames::fit($prefix, $name, $dir), $stored);
                try {
                    $path = $file
                        ? ($file->isValid() ? $file->storeAs($dir, $storeAs) : false)
                        : (Storage::put("$dir/$storeAs", $content) ? "$dir/$storeAs" : false);
                } catch (\Throwable $e) {
                    if ($strict) {
                        throw $e;
                    }
                    report($e);
                    $path = false;
                }
                if (! $path) {
                    if ($strict) {
                        throw new \RuntimeException("file not written: $dir/$storeAs");
                    }
                    // before R1a the row was saved anyway, with an empty path, and the save reported success
                    $result->warnings[] = "Το αρχείο «{$name}» δεν αποθηκεύτηκε. Επισυνάψτε το ξανά.";
                    continue;
                }
                $stored[$path] = true;
                if ($strict) {
                    $written[] = $path;
                }
            }
            // R4f review: a file uploaded again over an old one is stored unstamped, whatever the old one carried
            $values = ['keep' => $keep, 'expires' => $expires] + ($path ? ['stamp_in_file' => false, 'from_email' => (bool) ($row['from_email'] ?? false)] : []);   // FR08: a file put over the e-mail's is not the e-mail's
            // Z33 (C7): stored again at the path of one of this protocol's own rows (the same name replaces the file,
            // R4f): that row takes the new file, its name and type, and the ΑΔΑ typed now (none typed: it keeps its
            // own). Before Z33 a different ΑΔΑ or sniffed type made a second row on the same file, and deleting that
            // «duplicate» moved the file away from the first one.
            $own = $path ? Attachment::where('protocol_id', $protocol->id)->where('savedPath', $path)->orderBy('id')->first() : null;
            if ($own !== null) {
                $own->fill(['name' => $name, 'mimeType' => $mime] + ($ada !== null ? ['ada' => $ada] : []) + $values)->save();
            } else {
                Attachment::updateOrCreate(
                    ['protocol_id' => $protocol->id, 'ada' => $ada, 'name' => $name, 'mimeType' => $mime, 'savedPath' => $path],
                    $values,
                );
            }
            $result->attachmentsAdded++;
        }
    }

    /**
     * The name a file of this save is stored under in $dir ($fitted: FileNames::fit()).
     *
     * R4f: a file uploaded again replaces the protocol's own file: the one stored under that name, or else (Codex review
     * on #353, Z41) the one whose name, as shown, is this file's. Names compared as Windows does (capitals, Unicode form:
     * FileNames::windowsKey()). So a file stored under an older rule is still found: a longer path (before Z41's 160
     * characters), a name with a dot at its end or decomposed (a Mac's) that is cleaned now, its «(2)» shortened to fit,
     * or a «(2)» because another protocol has the name (Z17b; in other capitals, Z41). Never a file of this save (two files
     * of one name in one save are both kept, review of R1r), and never a file another protocol's row points to too (old
     * rows of 5/2025 and 5/2026 of one date and folder, Z17b).
     *
     * Otherwise a name already taken by a row (also another protocol's, also trashed) or by this save, also
     * in other capitals (Z41: one file on Windows), becomes «name (2).ext» (FileNames::available()).
     *
     * @param  array<string, true>  $stored  the paths this save has written so far
     */
    private function storedName(Protocol $protocol, string $dir, string $name, string $fitted, array $stored): string
    {
        $target = "$dir/$fitted";
        $key = FileNames::windowsKey($target);
        $nameKey = FileNames::windowsKey($name);
        $mine = Attachment::where('protocol_id', $protocol->id)->orderBy('id')->get(['id', 'name', 'savedPath'])
            ->filter(fn ($a) => dirname((string) $a->savedPath) === $dir && ! isset($stored[(string) $a->savedPath]));
        $own = $mine->first(fn ($a) => FileNames::windowsKey((string) $a->savedPath) === $key)
            ?? $mine->first(fn ($a) => FileNames::windowsKey(FileNames::clean((string) $a->name)) === $nameKey);
        if ($own !== null) {
            $path = (string) $own->savedPath;
            $shared = Attachment::withTrashed()->where('savedPath', $path)->where('protocol_id', '!=', $protocol->id)->pluck('savedPath')
                ->contains(fn ($p) => FileNames::windowsKey((string) $p) === FileNames::windowsKey($path));
            if (! $shared) {
                return basename($path);
            }
        }
        // the rows say what is taken (a file on the disk that no row points to is written over, as before)
        $taken = isset($stored[$target]) || FileNames::sameOnWindows($target, array_keys($stored)) !== null
            || Attachment::withTrashed()->where('savedPath', $target)->exists();

        return $taken ? basename(FileNames::available($target, array_keys($stored))) : $fitted;
    }

    /** R5c: remove a protocol whose files could not all be stored: its files, attachment rows, assignments, the row. */
    private function undoCreate(Protocol $protocol, array $written, ?\App\Services\Mail\InboxTicket $ticket = null): bool
    {
        try {
            // R5zk: all or none (a protocol left without its e-mail's row could be registered twice), the files after it
            DB::transaction(function () use ($protocol, $ticket) {
                // Attachment has SoftDeletes: delete for good, or "ghosts" stay in the trash
                Attachment::withTrashed()->where('protocol_id', $protocol->id)->forceDelete();
                $protocol->assignments()->delete();
                $protocol->delete();
                $ticket?->undo();
            });
            foreach ($written as $path) {
                Storage::delete($path);
            }

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** arxeio/<folder> (arxeio/ when there is no folder), as the legacy code built it */
    public static function folderPath(?string $folder): string
    {
        return rtrim('arxeio/' . $folder, '/');
    }

    /** The folder changed: move the files that are directly in the old folder's directory. */
    private function moveFiles(SaveResult $result, string $oldFolder): void
    {
        $from = self::folderPath($oldFolder) . '/';
        $to = self::folderPath($result->protocol->fakelos) . '/';
        // Z33 (R9): by file, so that rows of this protocol on one file (old duplicates, C7) all follow it
        $byFile = $result->protocol->attachments->filter(function ($attachment) use ($from) {
            $path = (string) $attachment->savedPath;
            return str_starts_with($path, $from) && ! str_contains(substr($path, strlen($from)), '/');
        })->groupBy(fn ($attachment) => (string) $attachment->savedPath);
        foreach ($byFile as $path => $rows) {
            $path = (string) $path;
            $newPath = $to . substr($path, strlen($from));
            $names = $rows->pluck('name')->unique();
            // Z33 (C35): a row changes only once its file has moved, as FolderMerge does. A file not found keeps its
            // path (the new one could be another protocol's file); a failed move leaves the row where the file is.
            if (! Storage::exists($path)) {
                continue;
            }
            if (Storage::exists($newPath) || FileNames::sameOnWindows($newPath) !== null) {   // Z41: also in other capitals
                foreach ($names as $name) {
                    $result->warnings[] = "Το αρχείο «{$name}» έμεινε στον παλιό φάκελο: υπάρχει ήδη αρχείο με το ίδιο όνομα στον νέο.";
                }
                continue;
            }
            // Z33 (R9): a file another protocol's live row also points to (old rows of 5/2025 and 5/2026 of one date
            // and folder, before Z17b: C33, as in the trash) is copied, not moved, so that row keeps its file
            $shared = Attachment::where('savedPath', $path)->whereNotIn('id', $rows->pluck('id')->all())->exists();
            try {
                $moved = $shared ? Storage::copy($path, $newPath) : Storage::move($path, $newPath);   // false, or a throw when the new folder can not be made
            } catch (\Throwable $e) {
                report($e);
                $moved = false;
            }
            if (! $moved) {
                foreach ($names as $name) {
                    $result->warnings[] = "Το αρχείο «{$name}» έμεινε στον παλιό φάκελο: δεν μετακινήθηκε.";
                }
                continue;
            }
            foreach ($rows as $attachment) {
                $attachment->savedPath = $newPath;
                $attachment->save();
            }
        }
    }

    /**
     * R1b: send (or send again) the receipt of an existing protocol by e-mail, as the old form's button did. Users who
     * may see the protocol, except readers (the old route had the writer middleware).
     */
    public function emailReceipt(User $user, Protocol $protocol, ?string $to, bool $again = false): SaveResult
    {
        \App\Services\Archive\DetachedYears::assertProtocolWritable($protocol);   // AR01c: it writes Παρατηρήσεις
        if (\App\Policies\ProtocolPolicy::role($user) === \App\Policies\ProtocolPolicy::READER || \Illuminate\Support\Facades\Gate::forUser($user)->denies('view', $protocol)) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Δεν επιτρέπεται η αποστολή απόδειξης.');
        }
        // Z17c (second security review): at most RECEIPTS_PER_HOUR an hour per user: it mails any address through the
        // school's server. (Who may send stays as R1b: anyone but a reader who may see the protocol; the note it adds
        // to Παρατηρήσεις is a fixed record line, «<date> απόδειξη παραλαβής σε <address>», not the user's text.)
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts('receipt:'.$user->id, self::RECEIPTS_PER_HOUR)) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Πολλές αποδείξεις σε λίγο χρόνο. Δοκιμάστε ξανά αργότερα.');
        }
        \Illuminate\Support\Facades\RateLimiter::hit('receipt:'.$user->id, 3600);
        $to = TextInput::clean($to);
        if ($to === null || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['receipt_email' => 'Μη έγκυρη διεύθυνση email.']);
        }
        $result = new SaveResult($protocol);
        $this->sendReceipt($result, $to, again: $again);
        return $result;
    }

    public const RECEIPTS_PER_HOUR = 30;

    /** Z33 (C32): the automatic number could not be given (every attempt clashed) */
    public const NO_FREE_NUMBER = 'Δεν δόθηκε αριθμός πρωτοκόλλου: οι αριθμοί που δοκιμάστηκαν υπάρχουν ήδη. Δοκιμάστε ξανά την αποθήκευση· αν επαναληφθεί, ενημερώστε τον διαχειριστή.';

    public const MAX_NUMBER = \App\Services\ProtocolNumbering::MAX_NUMBER;

    /**
     * Z33 (C17): the receipt asked for with a save (a new protocol's «Αποστολή απόδειξης στο email», the inbox's
     * «Καταχώριση και απόδειξη») went to any address with no limit, only the button had one (Z17c). It has its own
     * hourly limit per user, higher than the button's: the inbox may require a receipt for every e-mail
     * (alwaysSendReceitForEmails), and a busy hour of registering must not lose them. Over it the protocol stays
     * saved and the receipt is not sent: a warning says to send it later with the button.
     */
    private function receiptOnSave(SaveResult $result, User $user, ?string $to, ?string $emaildate): void
    {
        if ($to === null) {
            return;
        }
        $key = 'receipt-save:'.$user->id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, self::RECEIPTS_ON_SAVE_PER_HOUR)) {
            $result->warnings[] = self::RECEIPT_ON_SAVE_LIMITED;
            return;
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 3600);
        $this->sendReceipt($result, $to, $emaildate);
        if ($result->receiptLater !== null) {
            $result->messages[] = $result->receiptLater;
        }
    }

    public const RECEIPTS_ON_SAVE_PER_HOUR = 120;

    public const RECEIPT_ON_SAVE_LIMITED = 'Η απόδειξη παραλαβής δεν στάλθηκε: πολλές αποδείξεις σε λίγο χρόνο. Στείλτε την αργότερα από το πρωτόκολλο («Απόδειξη παραλαβής με email» → «Αποστολή»).';

    /**
     * Z33 (C34): a note or link another action adds to a protocol (a receipt, an assignment e-mail, a related number)
     * is saved without moving «updated_at»: the writers' edit time limit counts from the last edit (ProtocolAccess),
     * and a receipt sent to oneself reopened a protocol past the limit, as often as one liked. Still in the audit log.
     */
    public static function saveNote(Protocol $protocol): void
    {
        $protocol->timestamps = false;
        try {
            $protocol->save();
        } finally {
            $protocol->timestamps = true;
        }
    }

    /** "Απόδειξη παραλαβής" to the sender's e-mail, noted in Παρατηρήσεις (legacy rule). */
    private function sendReceipt(SaveResult $result, ?string $to, ?string $emaildate = null, bool $again = false): void
    {
        if ($to === null) {
            return;
        }
        // R5zl: one at a time for this protocol and address: never a colleague, or the scheduler, at the same moment
        $done = ReceiptRetries::alone($result->protocol->id, $to, function () use ($result, $to, $emaildate, $again): bool {
            $this->sendReceiptAlone($result, $to, $emaildate, $again);

            return true;
        });
        if ($done === null) {
            $result->receiptLater = self::receiptBeingSent($to);
        }
    }

    private static function receiptBeingSent(string $to): string
    {
        return "Η απόδειξη παραλαβής σε $to στέλνεται αυτή τη στιγμή.";
    }

    private function sendReceiptAlone(SaveResult $result, string $to, ?string $emaildate, bool $again): void
    {
        $protocol = $result->protocol;
        ReceiptRetries::cutOff();
        // the application sent it, or may have, since the user's page was opened: asked first
        if (! $again && ($sent = ReceiptRetries::alreadySent($protocol->id, $to)) !== null) {
            $result->warnings[] = $sent;
            $result->receiptAgain = true;
            return;
        }
        // R5zl: the server was found silent a moment ago: the user does not wait for it again
        if (ReceiptRetries::holding() && ReceiptRetries::add($protocol, $to, $emaildate, \Illuminate\Support\Facades\Auth::user())) {
            $result->receiptLater = ReceiptRetries::later($to);
            return;
        }
        $claim = ReceiptRetries::claim($protocol, $to);
        if ($claim === false) {
            $result->receiptLater = self::receiptBeingSent($to);
            return;
        }
        // R7a: laid out as the printable receipt, with the stamp; an e-mail registered from the inbox gets its own
        // heading and lead (as before R5c)
        try {
            $mail = ReceiptMail::build($protocol, $emaildate, \Illuminate\Support\Facades\Auth::user()?->name);
        } catch (\Throwable $e) {
            ReceiptRetries::giveBack($claim);
            throw $e;
        }
        if ($this->outgoing->sendHtml($to, $mail['subject'], $mail['html'], null, $mail['inline'])) {
            ReceiptRetries::sentByHand($claim, $protocol, $to);   // before the note: it was sent, whatever follows
            $note = Carbon::now()->format('d/m/Y H:i:s') . " απόδειξη παραλαβής σε $to";
            $protocol->paratiriseis = ($protocol->paratiriseis ? $protocol->paratiriseis . ', ' : '') . $note;
            self::saveNote($protocol);
            $result->messages[] = $note;
        } elseif (ReceiptRetries::failed($this->outgoing, $claim, $protocol, $to, $emaildate, \Illuminate\Support\Facades\Auth::user())) {
            $result->receiptLater = ReceiptRetries::later($to);
        } elseif ($this->outgoing->lastFailure === SendFailure::UNSURE && ($claim !== null || ReceiptRetries::enabled())) {
            $result->warnings[] = "Δεν είναι βέβαιο αν στάλθηκε η απόδειξη παραλαβής σε $to: ο διακομιστής αλληλογραφίας δεν το επιβεβαίωσε. Δεν στέλνεται ξανά μόνη της.";
        } else {
            $result->warnings[] = "Μη δυνατή αποστολή βεβαίωσης καταχώρισης με email σε $to.";
        }
    }
}
