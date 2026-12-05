<?php

namespace App\Livewire;

use App\Models\Config;
use App\Services\Protocols\RelatedNumbers;
use App\Support\Roles;
use App\Support\SettingsCatalog;
use Illuminate\Support\Facades\Validator;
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
    }

    private static function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->role?->role === Roles::ADMIN, 403);
    }

    public function save(): void
    {
        self::authorizeAdmin();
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
        $this->values = SettingsCatalog::values();
        $this->dispatch('settings-saved');   // R6n: a section's own page (FolderSuggestions' state) shows the saved settings
        $this->dispatch('toast', message: $changed ? "Αποθηκεύτηκαν ($changed ".($changed === 1 ? 'αλλαγή' : 'αλλαγές').').' : 'Καμία αλλαγή.', type: 'success');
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
