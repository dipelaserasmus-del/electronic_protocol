<?php

namespace App\Livewire;

use App\Models\FolderAssignment;
use App\Models\Keepvalue;
use App\Models\User;
use App\Services\Folders\FolderCatalog;
use App\Support\FolderCode;
use App\Support\Roles;
use App\Support\TagList;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * R6b: "Φάκελοι και διατήρηση" at /keep. Everybody sees the folders (code, description, Διατήρηση, remarks, protocols
 * in it, automatic assignments); administrators add, change, delete and import them, and choose who gets a folder's
 * protocols automatically (applied on save, R1d). Rules: App\Services\Folders\FolderCatalog.
 */
class FolderAdmin extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** R6g (owner, 2026-11-25): the table sorted by Κωδικός ('code', the folders' own order) or Πρωτ. ('count') */
    #[Url(as: 'sort', except: 'code')]
    public string $sort = 'code';

    #[Url(as: 'dir', except: 'asc')]
    public string $dir = 'asc';

    /** a header pressed: that column ascending; pressed again: descending (a count starts from the most used) */
    public function sortBy(string $column): void
    {
        if (! in_array($column, ['code', 'count'], true)) {
            return;
        }
        $this->dir = $this->sort === $column ? ($this->dir === 'asc' ? 'desc' : 'asc') : ($column === 'count' ? 'desc' : 'asc');
        $this->sort = $column;
    }

    public ?int $editing = null;

    public bool $formOpen = false;

    public array $form = [];

    public bool $importOpen = false;

    public string $importText = '';

    /** @var list<array>|null rows of FolderCatalog::parseImport, shown before importing */
    public ?array $preview = null;

    /** Z17c: every request needs a signed-in user (a kept snapshot of the page was answered without one) */
    public function boot(): void
    {
        abort_unless(\Illuminate\Support\Facades\Auth::check(), 403);
    }

    public function mount(?int $keepvalue = null): void
    {
        $this->resetForm();
        if ($keepvalue && self::isAdmin() && Keepvalue::find($keepvalue)) {
            $this->edit($keepvalue);   // /keep/{id} opens that folder, as the old page did
        }
    }

    private static function isAdmin(): bool
    {
        return auth()->user()?->role?->role === Roles::ADMIN;
    }

    private static function authorizeAdmin(): void
    {
        abort_unless(self::isAdmin(), 403);
    }

    private function resetForm(): void
    {
        $this->form = ['fakelos' => '', 'keep' => '', 'describe' => '', 'remarks' => '', 'd' => [], 'e' => []];
        $this->editing = null;
        $this->resetErrorBag();
    }

    public function create(): void
    {
        self::authorizeAdmin();
        $this->resetForm();
        $this->justSaved = false;
        $this->applyOpen = false;
        $this->resetRemoval();
        $this->importOpen = false;
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        self::authorizeAdmin();
        $f = Keepvalue::with('assignments')->findOrFail($id);
        $this->resetErrorBag();
        $this->applyOpen = false;
        $this->resetRemoval();
        $this->justSaved = false;
        $this->editing = $f->id;
        $this->form = [
            'fakelos' => (string) $f->fakelos,
            'keep' => $f->keep ? (string) $f->keep : (string) $f->keep_alt,
            'describe' => (string) $f->describe,
            'remarks' => (string) $f->remarks,
            'd' => $f->assignments->where('type', 'd')->pluck('user_id')->map(fn ($id) => (string) $id)->values()->all(),
            'e' => $f->assignments->where('type', 'e')->pluck('user_id')->map(fn ($id) => (string) $id)->values()->all(),
        ];
        $this->importOpen = false;
        $this->formOpen = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
        $this->formOpen = false;
        $this->applyOpen = false;
        $this->resetRemoval();
        $this->justSaved = false;
    }

    /** R6i: the box «Εφαρμογή και στα υπάρχοντα πρωτόκολλα» of the folder being edited, and the protocols chosen */
    public bool $applyOpen = false;

    public string $applyScope = 'open';

    /**
     * R6za (owner, 2026-12-18): the users of «Διεκπεραίωση» / «Ενημέρωση» were just changed and saved, and the folder has
     * protocols: the form stays open with the box above already open, so the change can go to those protocols too
     * («Όχι τώρα» or «Εφαρμογή» closes the form, as «Αποθήκευση» did before).
     */
    public bool $justSaved = false;

    public function openApply(): void
    {
        self::authorizeAdmin();
        $this->applyOpen = $this->editing !== null;
        $this->applyScope = 'open';
    }

    public function closeApply(): void
    {
        $this->applyOpen = false;
        $this->closeWhenAnswered();   // R6za: «Όχι τώρα»
    }

    /** R6za: right after a save the form closes with its question; R6zb: with both questions asked, after the second */
    private function closeWhenAnswered(): void
    {
        if ($this->justSaved && ! $this->applyOpen && ! $this->removeOpen) {
            $this->cancel();
        }
    }

    /**
     * R6zb (owner, 2026-12-22): the box «Αφαίρεση από τα υπάρχοντα πρωτόκολλα»: users no longer in the folder's settings
     * taken out of its protocols. Opens after a save that removed users (those ticked), or later with its button (nobody
     * ticked). Completed protocols change only when «Και όσα έχουν διεκπεραιωθεί» is ticked.
     */
    public bool $removeOpen = false;

    /** @var list<string> the users ticked: "d14" (διεκπεραίωση), "e10" (ενημέρωση) */
    public array $removeUsers = [];

    /** @var list<string> those the last save took out of the settings */
    public array $removedNow = [];

    public string $removeYears = 'all';   // or 'year': the year in use

    public bool $removeCompleted = false;

    private function resetRemoval(): void
    {
        $this->reset('removeOpen', 'removeUsers', 'removedNow', 'removeYears', 'removeCompleted');
    }

    public function openRemove(): void
    {
        self::authorizeAdmin();
        $this->resetRemoval();
        $this->removeOpen = $this->editing !== null;
    }

    public function closeRemove(): void
    {
        $this->resetRemoval();
        $this->closeWhenAnswered();
    }

    public function removeFromExisting(FolderCatalog $catalog): void
    {
        self::authorizeAdmin();
        $folder = $this->editing ? Keepvalue::find($this->editing) : null;
        if (! $folder || ! $this->removeOpen) {
            return;
        }
        $n = $catalog->removeFromExisting($folder, $this->removeUsers, $this->removeYears === 'year', $this->removeCompleted);
        $this->closeRemove();
        $this->dispatch('toast', message: $n
            ? "Οι χρήστες αφαιρέθηκαν από $n ".($n === 1 ? 'πρωτόκολλο' : 'πρωτόκολλα')." του {$folder->fakelos} (χωρίς e-mail)."
            : 'Κανένα πρωτόκολλο δεν χρειαζόταν αλλαγή.', type: 'success');
    }

    /** R6i (owner, 2026-11-25): the saved rules of this folder to the protocols already in it, as chosen; no e-mails */
    public function applyToExisting(FolderCatalog $catalog): void
    {
        self::authorizeAdmin();
        $folder = $this->editing ? Keepvalue::find($this->editing) : null;
        if (! $folder || ! isset(FolderCatalog::EXISTING_SCOPES[$this->applyScope])) {
            return;
        }
        $n = $catalog->applyRulesToExisting($folder, $this->applyScope);
        $this->applyOpen = false;
        $this->closeWhenAnswered();   // R6za: done, back to the folders as after a save
        $this->dispatch('toast', message: $n
            ? "Η αυτόματη ανάθεση του {$folder->fakelos} εφαρμόστηκε σε $n ".($n === 1 ? 'πρωτόκολλο' : 'πρωτόκολλα').' (χωρίς e-mail).'
            : 'Κανένα πρωτόκολλο δεν χρειαζόταν αλλαγή.', type: 'success');
    }

    public function save(FolderCatalog $catalog): void
    {
        self::authorizeAdmin();
        $folder = $this->editing ? Keepvalue::with('assignments')->findOrFail($this->editing) : null;
        $rulesBefore = $folder ? self::rulesOf($folder) : null;
        try {
            $saved = $catalog->save($folder, $this->form);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError('form.'.($key === 'keep_alt' ? 'keep' : $key), $messages[0]);
            }
            return;
        }
        $this->dispatch('toast', message: $folder ? "Ο φάκελος {$saved->fakelos} ενημερώθηκε." : "Ο φάκελος {$saved->fakelos} προστέθηκε.", type: 'success');

        // R6za (owner, 2026-12-18): new users for the folder's protocols, and protocols already in it: offer them the change
        $saved = Keepvalue::with('assignments')->find($saved->id);
        $rulesAfter = $saved ? self::rulesOf($saved) : [];
        $count = $saved ? ($catalog->protocolCounts(\Illuminate\Support\Facades\Auth::user())[mb_strtolower($saved->fakelos)] ?? 0) : 0;
        if ($folder && $rulesAfter !== $rulesBefore && $count > 0) {
            // R6zb: users taken out of the settings and still assigned in the folder's protocols: offer to remove them there
            $keys = fn (array $rules) => array_merge(array_map(fn ($id) => "d$id", $rules['d']), array_map(fn ($id) => "e$id", $rules['e']));
            $gone = array_values(array_intersect(
                array_column($catalog->removalPlan($saved, [], false, true)['users'], 'key'),
                array_diff($keys($rulesBefore), $keys($rulesAfter)),
            ));
            $added = array_diff($keys($rulesAfter), $keys($rulesBefore)) !== [];
            if ($added || $gone) {
                $this->editing = $saved->id;
                $this->justSaved = true;
                $this->applyOpen = $added;
                $this->applyScope = 'open';
                $this->resetRemoval();
                $this->removeOpen = $gone !== [];
                $this->removeUsers = $this->removedNow = $gone;

                return;
            }
        }
        $this->cancel();
    }

    /** R6za: the folder's users per kind, sorted, to see whether a save changed them */
    private static function rulesOf(Keepvalue $f): array
    {
        $of = fn (string $type) => $f->assignments->where('type', $type)->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        return ['d' => $of('d'), 'e' => $of('e')];
    }

    public function delete(int $id, FolderCatalog $catalog): void
    {
        self::authorizeAdmin();
        $f = Keepvalue::findOrFail($id);
        try {
            $catalog->delete($f);
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: "Ο φάκελος {$f->fakelos} δεν διαγράφηκε: ".$e->errors()['delete'][0], type: 'error');
            return;
        }
        if ($this->editing === $f->id) {
            $this->cancel();
        }
        $this->dispatch('toast', message: "Ο φάκελος {$f->fakelos} διαγράφηκε.", type: 'success');
    }

    public function openImport(): void
    {
        self::authorizeAdmin();
        $this->cancel();
        $this->importOpen = true;
        $this->preview = null;
    }

    public function closeImport(): void
    {
        $this->importOpen = false;
        $this->importText = '';
        $this->preview = null;
    }

    public function checkImport(FolderCatalog $catalog): void
    {
        self::authorizeAdmin();
        $this->preview = $catalog->parseImport($this->importText);
    }

    public function updatedImportText(): void
    {
        $this->preview = null;   // a changed list is checked again before importing
    }

    public function runImport(FolderCatalog $catalog): void
    {
        self::authorizeAdmin();
        $result = $catalog->import($this->importText);
        $this->closeImport();
        $this->dispatch('toast', message: "Εισαγωγή: {$result['created']} νέοι φάκελοι, {$result['updated']} ενημερώθηκαν.", type: 'success');
    }

    public function render(FolderCatalog $catalog)
    {
        $folders = Keepvalue::ordered()->with('assignments')->get();
        if (($q = trim($this->search)) !== '') {
            $folded = TagList::fold($q);
            $folders = $folders->filter(fn ($f) => FolderCode::startsWith($q, $f->fakelos)
                || str_contains(TagList::fold($f->describe.' '.$f->remarks.' '.$f->keep_alt), $folded))->values();
        }
        $counts = $catalog->protocolCounts(\Illuminate\Support\Facades\Auth::user());
        // R6g: by Πρωτ. (ties by code), or by code (the folders' own order, or reversed)
        $desc = $this->dir === 'desc';
        if ($this->sort === 'count') {
            $order = $folders->values()->map(fn ($f, $i) => [$counts[mb_strtolower($f->fakelos)] ?? 0, $i, $f]);
            $folders = $order->sort(fn ($a, $b) => ($desc ? $b[0] <=> $a[0] : $a[0] <=> $b[0]) ?: $a[1] <=> $b[1])->pluck(2)->values();
        } elseif ($desc) {
            $folders = $folders->reverse()->values();
        }
        $isAdmin = self::isAdmin();
        $users = User::orderBy('name')->get(['id', 'name', 'active']);

        // R6i: the folder being edited: its saved rules and, with the box open, how many protocols each choice changes
        $editedFolder = $this->editing ? Keepvalue::find($this->editing) : null;
        $savedRules = $editedFolder ? \App\Support\FolderRules::for($editedFolder->fakelos) : [];

        return view('livewire.folder-admin', [
            'savedRules' => $savedRules,
            'existingCounts' => $this->applyOpen && $editedFolder && $savedRules ? $catalog->existingCounts($editedFolder) : null,
            // R6zb: the removal box: its users and counts, or only whether there is someone to remove (its button)
            'removal' => $isAdmin && $this->removeOpen && $editedFolder
                ? $catalog->removalPlan($editedFolder, $this->removeUsers, $this->removeYears === 'year', $this->removeCompleted) : null,
            'canRemove' => $isAdmin && ! $this->removeOpen && $editedFolder && $catalog->hasRemovable($editedFolder),
            'editedCount' => $editedFolder ? ($counts[mb_strtolower($editedFolder->fakelos)] ?? 0) : 0,
            'folders' => $folders,
            'total' => Keepvalue::count(),
            'counts' => $counts,
            'names' => $users->pluck('name', 'id'),
            // active users, and inactive ones still in the edited folder's rules (shown so they can be removed)
            'activeUsers' => $users->filter(fn ($u) => $u->active || in_array((string) $u->id, array_map('strval', array_merge($this->form['d'] ?? [], $this->form['e'] ?? [])), true))->values(),
            'isAdmin' => $isAdmin,
            'catalog' => $catalog,
            'withRules' => FolderAssignment::distinct()->count('keepvalue_id'),
        ]);
    }
}
