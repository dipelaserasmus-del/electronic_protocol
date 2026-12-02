<?php

namespace App\Livewire;

use App\Models\FolderSuggestRule;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\Audit\AuditLog;
use App\Services\Folders\Suggestions\FolderSuggester;
use App\Services\Folders\Suggestions\SuggestRules;
use App\Support\DateInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * FS02: Προτεινόμενος φάκελος (administrators; R6n: drawn in Ρυθμίσεις → «Προτεινόμενος φάκελος», under its settings): whether suggestions are on (the
 * settings are in Ρυθμίσεις), what the last learning run did, and «Εκμάθηση τώρα» for the last 360 days, every year, or
 * a range. Learning runs in the request itself (owner, 2026-11-30: it takes well under a second for months of protocols).
 * FS04: the administrator's rules (add, change, delete, on/off, order, «Δοκιμή» on the last protocols), App\Services\Folders\Suggestions\SuggestRules.
 */
class FolderSuggestions extends Component
{
    /** FS03: the acceptance of the last days, on the page */
    public const RECENT_DAYS = 30;

    /** FS04: «Δοκιμή» looks at this many of the last protocols, and lists this many of those it matches */
    public const TRY_LAST = 500;

    public const TRY_SHOWN = 10;

    /** 'days' (the last 360 days), 'all', 'range' */
    public string $period = 'days';

    public string $from = '';

    public string $to = '';

    /** The result line after «Εκμάθηση τώρα» */
    public ?string $done = null;

    /** FS04: the rule being added (id null) or changed; null: no form open */
    public ?array $rule = null;

    /** FS04: «Δοκιμή» of the rule in the form: how many of the last protocols it matches, and some of them */
    public ?array $tried = null;

    public static function allowed(?User $user): bool
    {
        return $user !== null && ProtocolPolicy::role($user) === ProtocolPolicy::ADMIN;
    }

    public function boot(): void
    {
        abort_unless(self::allowed(Auth::user()), 403);
    }

    public function learn(): void
    {
        $this->done = null;
        $this->resetErrorBag();   // Livewire keeps the last request's errors: a corrected range must not stay refused
        [$from, $to] = match ($this->period) {
            'all' => [null, null],
            'range' => [$this->date('from'), $this->date('to')],
            default => [CarbonImmutable::today()->subDays(FolderSuggester::DEFAULT_DAYS)->format('Y-m-d'), null],
        };
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        if ($from !== null && $to !== null && $from > $to) {
            $this->addError('to', 'Η ημ/νία «έως» είναι πριν από την «από».');

            return;
        }
        $info = FolderSuggester::learn($from, $to, Auth::user());
        $this->done = $info['protocols'] === 0
            ? 'Δεν βρέθηκε κανένα πρωτόκολλο με φάκελο σε αυτό το διάστημα: η εφαρμογή δεν έχει τίποτα να προτείνει.'
            : sprintf('Η εκμάθηση ολοκληρώθηκε σε %s δευτ.: %s πρωτόκολλα, %s φάκελοι.', number_format($info['seconds'], 2, ',', '.'),
                number_format($info['protocols'], 0, ',', '.'), number_format($info['folders'], 0, ',', '.'));
    }

    /** A typed date of the range as Y-m-d, or an error at its field (empty: no limit on that side) */
    private function date(string $field): ?string
    {
        $typed = trim($this->{$field});
        if ($typed === '') {
            return null;
        }
        $value = DateInput::expand($typed);
        if (! $value) {
            $this->addError($field, 'Μη έγκυρη ημερομηνία.');

            return null;
        }
        $this->{$field} = $value;

        return CarbonImmutable::createFromFormat('!'.DateInput::FORMAT, $value)->format('Y-m-d');
    }

    /** FS04: a new rule's form: one empty condition on the subject */
    public function newRule(): void
    {
        $this->resetErrorBag();
        $this->tried = null;
        $this->rule = ['id' => null, 'name' => '', 'folder' => '', 'match' => 'all', 'active' => true,
            'conditions' => [['field' => 'subject', 'op' => 'contains', 'value' => '']]];
    }

    public function editRule(int $id): void
    {
        $r = FolderSuggestRule::findOrFail($id);
        $this->resetErrorBag();
        $this->tried = null;
        $this->rule = ['id' => $r->id, 'name' => $r->name, 'folder' => $r->folder, 'match' => $r->match, 'active' => $r->active,
            'conditions' => SuggestRules::clean((array) $r->conditions)];
    }

    public function cancelRule(): void
    {
        $this->rule = $this->tried = null;
        $this->resetErrorBag();
    }

    public function addCondition(): void
    {
        if ($this->rule !== null && count($this->rule['conditions']) < SuggestRules::MAX_CONDITIONS) {
            $this->rule['conditions'][] = ['field' => 'subject', 'op' => 'contains', 'value' => ''];
        }
    }

    public function removeCondition(int $n): void
    {
        if ($this->rule !== null && count($this->rule['conditions']) > 1) {
            unset($this->rule['conditions'][$n]);
            $this->rule['conditions'] = array_values($this->rule['conditions']);
            $this->resetErrorBag();
        }
    }

    public function saveRule(): void
    {
        if (! $this->checked()) {
            return;
        }
        $values = ['name' => trim($this->rule['name']), 'folder' => SuggestRules::folder($this->rule['folder']),
            'match' => $this->rule['match'], 'conditions' => SuggestRules::clean($this->rule['conditions']), 'active' => (bool) $this->rule['active']];
        if ($this->rule['id'] === null) {
            $r = FolderSuggestRule::create($values + ['position' => (int) FolderSuggestRule::max('position') + 1]);
            self::audit('created', $r, [], self::snapshot($r));
            $said = "Ο κανόνας «{$r->name}» προστέθηκε.";
        } else {
            $r = FolderSuggestRule::findOrFail($this->rule['id']);
            $before = self::snapshot($r);
            $r->fill($values)->save();
            self::audit('updated', $r, $before, self::snapshot($r));
            $said = "Ο κανόνας «{$r->name}» αποθηκεύτηκε.";
        }
        $this->rule = $this->tried = null;
        $this->dispatch('toast', message: $said, type: 'success');
    }

    public function deleteRule(int $id): void
    {
        $r = FolderSuggestRule::findOrFail($id);
        $r->delete();
        self::audit('deleted', $r, self::snapshot($r), []);
        if (($this->rule['id'] ?? null) === $id) {
            $this->rule = $this->tried = null;
        }
        $this->dispatch('toast', message: "Ο κανόνας «{$r->name}» διαγράφηκε.", type: 'success');
    }

    public function toggleRule(int $id): void
    {
        $r = FolderSuggestRule::findOrFail($id);
        $before = self::snapshot($r);
        $r->active = ! $r->active;
        $r->save();
        self::audit('updated', $r, $before, self::snapshot($r));
    }

    /**
     * One place up (-1) or down (1): the rules are tried in this order, so it changes which folder is suggested; each
     * rule whose place changed is in the action history (its place in the list, 1 = first; Codex review on #209)
     */
    public function moveRule(int $id, int $by): void
    {
        $rules = FolderSuggestRule::orderBy('position')->orderBy('id')->get()->values();
        $at = $rules->search(fn ($r) => $r->id === $id);
        $to = $at === false ? false : $at + ($by < 0 ? -1 : 1);
        if ($to === false || $to < 0 || $to >= $rules->count()) {
            return;
        }
        $order = $rules->all();
        [$order[$at], $order[$to]] = [$order[$to], $order[$at]];
        foreach ($order as $n => $r) {
            $was = $rules->search(fn ($x) => $x->id === $r->id) + 1;
            if ($r->position !== $n + 1) {
                $r->position = $n + 1;
                $r->save();
            }
            if ($was !== $n + 1) {
                AuditLog::record('updated', 'folder_suggest_rule', $r->id, null, ['position' => [$was, $n + 1]], self::auditContext($r));
            }
        }
    }

    /** «Δοκιμή»: the rule in the form against the last protocols (nothing saved) */
    public function tryRule(): void
    {
        $this->tried = null;
        if (! $this->checked(['name', 'folder'])) {
            return;
        }
        $protocols = \App\Models\Protocol::orderByDesc('id')->limit(self::TRY_LAST)
            ->get(['id', 'protocolnum', 'etos', 'thema', 'in_arxi_ekdosis', 'fakelos']);
        $names = \Illuminate\Support\Facades\DB::table('attachments')->whereIn('protocol_id', $protocols->pluck('id'))->whereNull('deleted_at')
            ->get(['protocol_id', 'name'])->groupBy('protocol_id');
        $conditions = SuggestRules::clean($this->rule['conditions']);
        $folder = SuggestRules::folder($this->rule['folder']);
        $hits = [];
        $matched = $same = 0;
        foreach ($protocols as $p) {
            $texts = SuggestRules::texts($p->thema, $p->in_arxi_ekdosis, ($names[$p->id] ?? collect())->pluck('name')->all());
            if (! SuggestRules::matches($conditions, $this->rule['match'], $texts)) {
                continue;
            }
            $matched++;
            $agrees = $folder !== null && \App\Services\Folders\Suggestions\FolderSuggestion::taken($p->fakelos, $folder);
            $same += $agrees ? 1 : 0;
            if (count($hits) < self::TRY_SHOWN) {
                $hits[] = ['id' => $p->id, 'label' => "{$p->protocolnum}/{$p->etos}", 'thema' => (string) $p->thema,
                    'fakelos' => trim((string) $p->fakelos), 'agrees' => $agrees];
            }
        }
        $this->tried = ['of' => $protocols->count(), 'matched' => $matched, 'same' => $same, 'shown' => $hits];
    }

    /** The form's errors at their fields; true when the rule can be saved (or tried: $skip are not needed then) */
    private function checked(array $skip = []): bool
    {
        $this->resetErrorBag();
        if ($this->rule === null) {
            return false;
        }
        $errors = array_diff_key(SuggestRules::errors($this->rule), array_flip($skip));
        foreach ($errors as $field => $message) {
            $this->addError("rule.$field", $message);
        }

        return $errors === [];
    }

    /** What the action history keeps of a rule to say which it is: its name and folder (the list's «Αφορά») */
    private static function auditContext(FolderSuggestRule $r): array
    {
        return ['name' => $r->name, 'folder' => $r->folder];
    }

    /**
     * A rule as the action history shows it, field by field (Codex review on #209: a created or deleted rule's
     * conditions were only in the context, which the page and the CSV do not show)
     *
     * @return array<string, mixed>
     */
    private static function snapshot(FolderSuggestRule $r): array
    {
        return ['name' => $r->name, 'folder' => $r->folder, 'match' => $r->match === 'any' ? 'μία από τις συνθήκες' : 'όλες οι συνθήκες',
            'conditions' => implode($r->match === 'any' ? ' ή ' : ' και ', array_map([SuggestRules::class, 'describe'], (array) $r->conditions)),
            'active' => (bool) $r->active];
    }

    /** created: every field new; deleted: every field old; updated: only what changed (nothing changed: no entry) */
    private static function audit(string $action, FolderSuggestRule $r, array $before, array $after): void
    {
        $changes = [];
        foreach (array_keys($before + $after) as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changes[$field] = [$before[$field] ?? null, $after[$field] ?? null];
            }
        }
        if ($changes !== [] || $action !== 'updated') {
            AuditLog::record($action, 'folder_suggest_rule', $r->id, null, $changes, self::auditContext($r));
        }
    }

    /** R6n: the settings above it were saved: the state shows them (render reads them) */
    #[On('settings-saved')]
    public function settingsSaved(): void {}

    public function render()
    {
        return view('livewire.folder-suggestions', [
            'mode' => FolderSuggester::mode(),
            'minConfidence' => FolderSuggester::minConfidence(),
            'onSave' => FolderSuggester::learnsOnSave(),
            'learned' => FolderSuggester::learned(),
            // FS03: how often the suggestion was taken
            'recent' => \App\Services\Folders\Suggestions\FolderSuggestion::acceptance(self::RECENT_DAYS),
            'ever' => \App\Services\Folders\Suggestions\FolderSuggestion::acceptance(),
            // FS04: the rules in the order they are tried; a rule whose folder is no longer in the list is flagged
            'rules' => FolderSuggestRule::orderBy('position')->orderBy('id')->get()
                ->map(fn ($r) => ['rule' => $r, 'missing' => SuggestRules::folder($r->folder) === null]),
        ]);
    }
}
