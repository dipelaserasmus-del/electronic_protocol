<?php

namespace App\Livewire;

use App\Services\Archive\DetachedYears;

use App\Models\Attachment;
use App\Models\User;
use App\Models\TrashedProtocol;
use App\Services\Attachments\Trash;
use App\Services\Protocols\ProtocolTrash;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * R4b: "Κάδος" (administrators): the attachments moved to the trash, with the protocol they belonged to, who deleted
 * them and when, and when they will be deleted for good. Restore (to a protocol that still exists) or delete now.
 * R4h: a tab «Πρωτόκολλα» with the deleted protocols (App\Services\Protocols\ProtocolTrash). Συγγραφέας and
 * Αναθέτων open the trash too, and see only the protocols they registered (they may restore them).
 * R4s: and in «Συνημμένα» the files they deleted themselves (Trash::visibleTo()); they restore them while they may still
 * edit the protocol (Trash::mayRestore()). Deleting for good stays with administrators.
 */
class TrashPage extends Component
{
    use WithPagination;
    use \App\Livewire\Concerns\PagesWithinRange;

    protected string $paginationTheme = 'bootstrap';

    /** R4h: 'protocols' or 'files' (R4s: for everyone who opens the trash, each sees their own files) */
    #[\Livewire\Attributes\Url]
    public string $tab = '';

    /** R4h: search in the trashed protocols (number, subject) */
    #[\Livewire\Attributes\Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        abort_unless(ProtocolTrash::mayOpen(auth()->user()), 403);
        if (! in_array($this->tab, ['protocols', 'files'], true)) {
            $this->tab = $this->tab === '' ? $this->firstTab() : 'protocols';
        }
    }

    /**
     * R4t (owner, 2026-12-04): the tab the trash opens on without ?tab=: administrators «Συνημμένα», the others
     * «Πρωτόκολλα»; but when that one is empty and the other is not, the other.
     */
    private function firstTab(): string
    {
        $user = auth()->user();
        $preferred = $this->admin() ? 'files' : 'protocols';
        $count = fn (string $tab) => $tab === 'files' ? Trash::visibleTo($user)->count() : ProtocolTrash::visibleTo($user)->count();
        $other = $preferred === 'files' ? 'protocols' : 'files';
        return $count($preferred) === 0 && $count($other) > 0 ? $other : $preferred;
    }

    private function admin(): bool
    {
        return auth()->user()?->role?->role === 'Διαχειριστής';
    }

    public function show(string $tab): void
    {
        $this->tab = $tab === 'files' ? 'files' : 'protocols';
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** R4h: a deleted protocol back (original number if free, else a new one) */
    public function restoreProtocol(int $id, ProtocolTrash $trash): void
    {
        $t = TrashedProtocol::findOrFail($id);
        try {
            $r = $trash->restore(auth()->user(), $t);
        } catch (\Illuminate\Auth\Access\AuthorizationException|\App\Services\ProtocolNumberingBusy|\App\Services\ProtocolNumbersExhausted $e) {   // Z49, Z50: nothing done
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
            return;
        }
        $p = $r['protocol'];
        $now = "{$p->protocolnum}/{$p->etos}";
        $message = $r['newNumber']
            ? "Το πρωτόκολλο επανήλθε με νέο αριθμό $now: ο αρχικός {$r['original']} έχει δοθεί σε άλλο πρωτόκολλο."
            : "Το πρωτόκολλο $now επανήλθε με τον αριθμό του.";
        if ($r['failed'] > 0) {   // review of R4h: said, and they stay in the files' trash for another full period
            $message .= " {$r['failed']} " . ($r['failed'] === 1 ? 'αρχείο δεν επανήλθε' : 'αρχεία δεν επανήλθαν')
                . ': είναι στον Κάδο → Συνημμένα, για επαναφορά από διαχειριστή.';
        }
        $this->dispatch('toast', message: $message, type: $r['newNumber'] || $r['failed'] ? 'warning' : 'success',
            url: url('/home/'.$p->id), label: "Άνοιγμα πρωτοκόλλου $now");
    }

    /** R4h: a deleted protocol for good, with its files (administrators) */
    public function purgeProtocol(int $id, ProtocolTrash $trash): void
    {
        abort_unless(ProtocolTrash::mayPurge(auth()->user()), 403);
        $t = TrashedProtocol::findOrFail($id);
        $kept = $trash->purge($t);
        // Z33 (R8): a file another protocol also has, that could not go back to it, stays in the files' trash
        $this->dispatch('toast', message: "Το πρωτόκολλο {$t->label()} διαγράφηκε οριστικά."
            .($kept > 0 ? ' '.self::keptShared($kept).' Είναι στον Κάδο → Συνημμένα.' : ''), type: $kept > 0 ? 'warning' : 'success');
    }

    /** Z33 (R8): files kept because they are another protocol's only copy and could not go back to its folder */
    private static function keptShared(int $n): string
    {
        return $n === 1
            ? 'Έμεινε 1 αρχείο: ανήκει και σε άλλο πρωτόκολλο και δεν μπόρεσε να επιστρέψει στον φάκελό του.'
            : "Έμειναν $n αρχεία: ανήκουν και σε άλλα πρωτόκολλα και δεν μπόρεσαν να επιστρέψουν στους φακέλους τους.";
    }

    public function restore(int $id, Trash $trash): void
    {
        $a = Attachment::onlyTrashed()->findOrFail($id);
        abort_unless(Trash::mayRestore(auth()->user(), $a), 403);   // R4s: writers their own, while they may edit it
        if (! $trash->restore($a)) {
            $this->dispatch('toast', message: 'Το πρωτόκολλο δεν υπάρχει πια: δεν γίνεται επαναφορά.', type: 'error');
            return;
        }
        // R1e: the notice links to the protocol the file went back to
        $p = $a->fresh()->protocol;
        $this->dispatch('toast', message: "Το «{$a->name}» επέστρεψε στο πρωτόκολλό του.", type: 'success',
            url: $p ? url('/home/'.$p->id) : null, label: $p ? "Άνοιγμα πρωτοκόλλου {$p->protocolnum}/{$p->etos}" : null);
    }

    public function purge(int $id, Trash $trash): void
    {
        abort_unless(auth()->user()?->role?->role === 'Διαχειριστής', 403);
        $a = Attachment::onlyTrashed()->findOrFail($id);
        if (! $trash->purge($a)) {   // Z33 (R8)
            $this->dispatch('toast', message: "Το «{$a->name}» έμεινε στον κάδο: ανήκει και σε άλλο πρωτόκολλο και δεν μπόρεσε να επιστρέψει στον φάκελό του.", type: 'warning');
            return;
        }
        $this->dispatch('toast', message: "Το «{$a->name}» διαγράφηκε οριστικά.", type: 'success');
    }

    public function purgeAll(Trash $trash): void
    {
        abort_unless(auth()->user()?->role?->role === 'Διαχειριστής', 403);
        [$n, $shared] = [0, 0];
        // review of AR01c: the files of a year locked for ΑΡΙΑΔΝΗ stay (its package was checked against them)
        DetachedYears::excludeAttachments(Attachment::onlyTrashed(), frozen: true)->orderBy('id')->chunkById(200, function ($rows) use ($trash, &$n, &$shared) {
            foreach ($rows as $a) {
                $trash->purge($a) ? $n++ : $shared++;   // Z33 (R8): another protocol's only copy that could not go back stays
            }
        });
        $kept = Attachment::onlyTrashed()->count() - $shared;
        $this->resetPage();
        $this->dispatch('toast', message: "Ο κάδος άδειασε ($n αρχεία)."
            .($shared > 0 ? ' '.self::keptShared($shared) : '')
            .($kept > 0 ? " Έμειναν $kept αρχεία κλειδωμένου έτους (αρχείο ΑΡΙΑΔΝΗ): δεν αλλάζουν." : ''), type: $shared > 0 ? 'warning' : 'success');
    }

    /**
     * Review of AR01c: an action on a year locked for ΑΡΙΑΔΝΗ (still listed while the lock is checked) is refused with
     * its message, as the page's other refusals, not an error page
     */
    public function exception($e, $stopPropagation): void
    {
        if ($e instanceof \App\Services\Archive\YearDetached) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
            $stopPropagation();
        } elseif ($e instanceof \Illuminate\Validation\ValidationException) {
            $this->dispatch('toast', message: (string) collect($e->errors())->flatten()->first(), type: 'error');
            $stopPropagation();
        }
    }

    public function render(Trash $trash, ProtocolTrash $protocols)
    {
        $user = auth()->user();
        if ($this->tab !== 'files') {
            $this->tab = 'protocols';   // review of R4h: on every request (the property can be set from the browser)
        }
        $files = fn () => Trash::visibleTo($user);   // R4s: what each user sees of the files, on every request
        $visible = ProtocolTrash::visibleTo($user);
        if (($q = trim($this->search)) !== '') {
            $number = \App\Support\ProtocolNumber::parse($q);   // X05: «51» the current year's, «51/2025» another's
            $visible->where(fn ($w) => $number ? $w->where('protocolnum', $number[0])->where('etos', $number[1])
                : $w->where('thema', 'like', \App\Services\Search\ProtocolSearch::like($q)));
        }
        if ($this->tab === 'protocols') {
            return view('livewire.trash-page', [
                'protocols' => $this->pageOf($visible->orderByDesc('deleted_at')->orderByDesc('id'), 50),
                'protocolTotal' => ProtocolTrash::visibleTo($user)->count(),
                'fileTotal' => $files()->count(),
                'days' => $trash->retentionDays(),
                'protocolTrash' => $protocols,
                'names' => User::pluck('name', 'id'),
                'isAdmin' => $this->admin(),
                'seesAll' => \App\Support\Roles::managesProtocols($user),   // S08
            ]);
        }
        return view('livewire.trash-page', [
            'protocolTotal' => ProtocolTrash::visibleTo($user)->count(),
            'fileTotal' => $files()->count(),
            'isAdmin' => $this->admin(),
            'seesAll' => \App\Support\Roles::managesProtocols($user),   // S08
            'items' => $this->pageOf($files()->with('protocol')->orderByDesc('deleted_at')->orderByDesc('id'), 50),
            'total' => $files()->count(),
            'totalSize' => (int) $files()->sum('size'),
            'days' => $trash->retentionDays(),
            'trash' => $trash,
            'names' => User::pluck('name', 'id'),
        ]);
    }
}
