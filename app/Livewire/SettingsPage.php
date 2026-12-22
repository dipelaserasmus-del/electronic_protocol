<?php

namespace App\Livewire;

use App\Models\Config;
use App\Services\Mail\MailFolders;
use App\Services\Protocols\RelatedNumbers;
use App\Support\Roles;
use App\Support\SettingsCatalog;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * R6c: "Ρυθμίσεις" (administrators), each setting with its explanation (App\Support\SettingsCatalog). Only the
 * catalog's keys are saved, each checked; a wrong value is shown at its field and nothing is saved.
 * R6f (owner, 2026-11-25): as GitHub's settings: a menu of sections on the left, one section on the right
 * (?section=…; ?setting=<key> opens the section of that setting), saved on its own.
 * R6n (owner, 2026-12-02): «Λογότυπο και banner», «Έντυπη σφραγίδα» and the page «Προτεινόμενος φάκελος» are drawn in
 * their sections (SettingsCatalog::PAGES, their own Livewire components, which check the role themselves).
 */
class SettingsPage extends Component
{
    /** @var array<string, string> */
    public array $values = [];

    /** R6f: the section shown */
    #[Url(as: 'section')]
    public string $section = '';

    /**
     * R6f: ?setting=<key> opens the section of that setting; review of R6f: used once and cleared, so the address then
     * says the section shown (a reload or a shared link opens that one); a section already in the address wins
     */
    #[Url(as: 'setting', except: '')]
    public string $setting = '';

    /**
     * R6l (owner, 2026-11-26): «Σχετικοί αριθμοί και στα δύο πρωτόκολλα» also for the protocols saved before; what it
     * would change (App\Services\Protocols\RelatedNumbers::plan()), shown before it is applied; null: closed
     *
     * @var array{protocols: int, numbers: int, left_out: int}|null
     */
    public ?array $relatedPlan = null;

    /**
     * R7c: the folders «Φάκελος εισερχομένων» may name (path => label), read from the mail server when the section is
     * shown; null: not read yet
     *
     * @var array<string, string>|null
     */
    #[Locked]
    public ?array $mailFolders = null;

    /** R7c: why the folders could not be read (the select then offers only the folder saved) */
    #[Locked]
    public ?string $mailFoldersError = null;

    /**
     * FR04: forwarding is being turned off while e-mails wait to be forwarded: how many, for the question; null: not asked
     *
     * @var array{forwards: int, recipients: int}|null
     */
    #[Locked]
    public ?array $forwardsLeft = null;

    /** Z03 (security review): on every request, not only when the page opens (a demoted administrator's open page) */
    public function boot(): void
    {
        abort_unless(auth()->user()?->role?->role === Roles::ADMIN, 403);
    }

    public function mount(): void
    {
        self::authorizeAdmin();
        $this->values = SettingsCatalog::values();
        $wanted = SettingsCatalog::sectionOf($this->setting);
        $this->section = isset(SettingsCatalog::SECTIONS[$this->section]) ? $this->section
            : ($wanted ?? array_key_first(SettingsCatalog::SECTIONS));
        $this->setting = '';
    }

    /** R6f: another section; what was typed in this one and not saved is put back as stored */
    public function show(string $section): void
    {
        if (! isset(SettingsCatalog::SECTIONS[$section])) {
            return;
        }
        $this->resetErrorBag();
        $this->values = SettingsCatalog::values();
        $this->section = $section;
        $this->relatedPlan = null;
        $this->forwardsLeft = null;
    }

    private static function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->role?->role === Roles::ADMIN, 403);
    }

    /** FR04: the answer: «να σταλούν» (the scheduler sends them, though it is off) or «να ακυρωθούν» */
    public function turnForwardingOff(bool $cancel): void
    {
        self::authorizeAdmin();
        if ($this->forwardsLeft === null) {
            return;
        }
        $this->forwardsLeft = null;
        if ($cancel) {
            \App\Services\Forwarding\Outbox::cancelAll();
        }
        $this->store();
    }

    public function save(): void
    {
        self::authorizeAdmin();
        $this->forwardsLeft = null;
        if ($this->section === 'contacts' && \App\Support\ContactsMode::forwarding() && ($this->values[\App\Support\ContactsMode::SETTING] ?? '') !== \App\Support\ContactsMode::FORWARDING
            && ($left = \App\Services\Forwarding\Outbox::waiting())['forwards'] > 0) {
            $this->forwardsLeft = $left;

            return;
        }
        $this->store();
    }

    private function store(): void
    {
        // R6f: only this section's settings (the others are not on the page)
        $section = isset(SettingsCatalog::SECTIONS[$this->section]) ? $this->section : array_key_first(SettingsCatalog::SECTIONS);
        $keys = array_flip(SettingsCatalog::SECTIONS[$section][4]);
        $values = array_intersect_key(array_map(fn ($v) => is_string($v) ? trim($v) : (string) $v, $this->values), $keys);
        $rules = array_intersect_key(SettingsCatalog::rules(), array_flip(array_map(fn ($k) => 'values.'.$k, array_keys($keys))));
        $validator = Validator::make(['values' => $values], $rules, [
            'values.titleColor.regex' => 'Γράψτε ένα χρώμα όπως #1f4e79 ή το όνομά του στα αγγλικά (π.χ. teal).',
        ], SettingsCatalog::attributes());
        // A13, R1z: a number with a unit at most its 'unitMax' in that unit (e.g. 730 ημέρες, 104 εβδομάδες, 24 μήνες)
        $validator->after(function ($validator) use ($values) {
            $all = SettingsCatalog::all();
            foreach (array_keys($values) as $key) {
                $def = $all[$key] ?? [];
                if (! isset($def['unit'], $def['unitMax'])) {
                    continue;
                }
                $unit = $values[$def['unit']] ?? null;
                $amount = $values[$key] ?? '';
                $max = $def['unitMax'][$unit] ?? null;
                if ($max !== null && ctype_digit($amount) && (int) $amount > $max && ! $validator->errors()->has('values.'.$key)) {
                    $validator->errors()->add('values.'.$key, 'Έως '.$max.' '.$all[$def['unit']]['options'][$unit].'.');
                }
            }
        });
        // R6p: the backups' folder is tried now (exists or can be made, writable), not first at night
        $validator->after(function ($validator) use ($values) {
            $dir = $values['dailyBackupDir'] ?? '';
            if ($dir !== '' && ! $validator->errors()->has('values.dailyBackupDir')
                && ($problem = \App\Services\Backups\BackupDestination::problem($dir)) !== null) {
                $validator->errors()->add('values.dailyBackupDir', $problem);
            }
        });
        // R6u: encryption is turned on only with a usable key in .env (a key lost later: the backups fail and say why)
        $validator->after(function ($validator) use ($values) {
            if (($values['fullBackupEncrypt'] ?? '0') === '1' && (string) Config::getConfigValueOf('fullBackupEncrypt') !== '1'
                && ($problem = \App\Services\Backups\BackupKey::problem()) !== null) {
                $validator->errors()->add('values.fullBackupEncrypt', $problem.' Ζητήστε το από τον υπεύθυνο του διακομιστή.');
            }
        });
        // R7c: the inbox's folder must be one the mail server offers now (of the account chosen with it)
        $validator->after(function ($validator) use ($values) {
            $folder = $values[MailFolders::SETTING] ?? null;
            if ($folder === null || $folder === '' || $validator->errors()->has('values.'.MailFolders::SETTING)) {
                return;
            }
            $account = (string) ($values['defaultImapEmail'] ?? Config::getConfigValueOf('defaultImapEmail'));
            if ($folder === (string) Config::getConfigValueOf(MailFolders::SETTING) && $account === (string) Config::getConfigValueOf('defaultImapEmail')) {
                return;   // unchanged: saving the section's other settings never needs the mail server
            }
            if ($account === '') {
                $validator->errors()->add('values.'.MailFolders::SETTING, 'Χωρίς λογαριασμό εισερχομένων ο φάκελος μένει INBOX.');
                return;
            }
            try {
                $choices = MailFolders::choices($account, fresh: true);
            } catch (\Throwable $e) {
                report($e);
                $validator->errors()->add('values.'.MailFolders::SETTING, 'Ο διακομιστής email δεν απάντησε, οπότε ο φάκελος δεν ελέγχθηκε. Δοκιμάστε ξανά σε λίγο.');
                return;
            }
            if (! array_key_exists($folder, $choices)) {
                $validator->errors()->add('values.'.MailFolders::SETTING, 'Ο φάκελος «'.MailFolders::label($folder).'» δεν υπάρχει στον λογαριασμό ή δεν μπορεί να επιλεγεί.');
            }
        });
        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());
            $this->dispatch('toast', message: 'Δεν αποθηκεύτηκε: διορθώστε τα πεδία με κόκκινο.', type: 'error');
            return;
        }
        $this->resetErrorBag();
        $changed = 0;
        $stored = Config::getConfigValues();
        foreach ($values as $key => $value) {
            if ((string) ($stored[$key] ?? '') !== $value) {
                Config::setConfigValueOf($key, $value);
                $changed++;
                if ($key === 'dailyBackup' && $value === '1') {
                    // R6p: «not made» warnings only for backup times after it was turned on
                    Config::setConfigValueOf('dailyBackupSince', now()->toDateTimeString());
                }
                if ($key === 'fullBackup' && $value === '1') {
                    // R6r: the scheduled full backups count from now (no backup «missed» before it was turned on)
                    Config::setConfigValueOf('fullBackupSince', now()->toDateTimeString());
                }
                if ($key === 'restoreTest' && $value === '1') {
                    // R6v: the monthly test restores count from now
                    Config::setConfigValueOf('restoreTestSince', now()->toDateTimeString());
                }
            }
        }
        if (array_key_exists(MailFolders::SETTING, $values) && ((string) ($stored[MailFolders::SETTING] ?? '') !== $values[MailFolders::SETTING]
                || (string) ($stored['defaultImapEmail'] ?? '') !== ($values['defaultImapEmail'] ?? ''))) {
            // R7c: another folder (or account): the top bar's count is of the old one; the list of the new account
            \App\Services\Mail\InboxCount::forget();
            $this->mailFolders = null;
            $this->mailFoldersError = null;
        }
        // R5zj: the background download turned on, or another folder: not at the next usual check
        $differs = fn (string $key) => array_key_exists($key, $values) && (string) ($stored[$key] ?? '') !== $values[$key];
        if ($differs(\App\Services\Mail\InboxSync::SETTING) || $differs('defaultImapEmail') || $differs(MailFolders::SETTING)) {
            \App\Services\Mail\InboxSync::reset();
        } elseif ($differs('daysToCheckEmailBack')) {
            \App\Services\Mail\InboxSync::askNow();
        }
        $this->values = SettingsCatalog::values();
        $this->dispatch('settings-saved');   // R6n: a section's own page (FolderSuggestions' state) shows the saved settings
        $this->dispatch('toast', message: $changed ? "Αποθηκεύτηκαν ($changed ".($changed === 1 ? 'αλλαγή' : 'αλλαγές').').' : 'Καμία αλλαγή.', type: 'success');
    }

    /**
     * R7c: the folders of the saved account, for «Φάκελος εισερχομένων» (x-init on its select, once the section is
     * drawn: the settings page itself never waits for the mail server); $fresh: asked again («Ανανέωση λίστας»)
     */
    public function loadMailFolders(bool $fresh = false): void
    {
        self::authorizeAdmin();
        $this->mailFoldersError = null;
        $account = (string) Config::getConfigValueOf('defaultImapEmail');
        if ($account === '') {
            $this->mailFolders = [];
            $this->mailFoldersError = 'Ορίστε πρώτα λογαριασμό εισερχομένων και αποθηκεύστε.';

            return;
        }
        try {
            $this->mailFolders = MailFolders::choices($account, $fresh);
        } catch (\Throwable $e) {
            report($e);
            $this->mailFolders = [];
            $this->mailFoldersError = 'Οι φάκελοι δεν διαβάστηκαν: ο διακομιστής email δεν απάντησε. Δοκιμάστε «Ανανέωση λίστας» σε λίγο.';
        }
    }

    /** R6l: what applying the related numbers to the existing protocols would change, for the question */
    public function openRelated(): void
    {
        self::authorizeAdmin();
        $this->relatedPlan = (new RelatedNumbers)->plan();
    }

    public function closeRelated(): void
    {
        $this->relatedPlan = null;
    }

    /** R6l: applied to the existing protocols (only while the setting is saved on); no e-mail */
    public function applyRelated(): void
    {
        self::authorizeAdmin();
        if ((string) Config::getConfigValueOf('saveCycleSxetiko') !== '1') {
            $this->relatedPlan = null;
            return;
        }
        $done = (new RelatedNumbers)->applyToExisting();
        $this->relatedPlan = null;
        $message = $done['protocols'] === 0 ? 'Κανένα πρωτόκολλο δεν χρειάστηκε αλλαγή.'
            : 'Οι σχετικοί αριθμοί γράφτηκαν και '.($done['protocols'] === 1 ? 'στο άλλο πρωτόκολλο (1).' : 'στα άλλα πρωτόκολλα ('.$done['protocols'].').');
        if ($done['left_out'] > 0) {
            $message .= ' '.$done['left_out'].' δεν τους χωρούσαν όλους (255 χαρακτήρες).';
        }
        $this->dispatch('toast', message: $message, type: 'success');
    }

    public function render()
    {
        $groups = SettingsCatalog::groups();
        $section = isset($groups[$this->section]) ? $this->section : array_key_first($groups);
        return view('livewire.settings-page', ['groups' => $groups, 'current' => $section, 'g' => $groups[$section],
            'page' => SettingsCatalog::PAGES[$section] ?? null,
            'relatedOn' => (string) Config::getConfigValueOf('saveCycleSxetiko') === '1']);
    }
}
