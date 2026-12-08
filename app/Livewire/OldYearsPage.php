<?php

namespace App\Livewire;

use App\Models\DetachedYear;
use App\Models\YearPackage;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearDetach;
use App\Services\Archive\YearPackages;
use App\Support\Ariadne;
use App\Support\Roles;
use App\Support\SchedulerHeartbeat;
use Livewire\Component;

/**
 * AR01a (owner, 2026-12-07): «Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)», administrators only — its own page, not a section of
 * the backups (detaching removes data; a backup does not). One row per protocol year: what it holds, its package in
 * the archive folder, «Δημιουργία πακέτου» for a closed year, «Έλεγχος», «Ακύρωση». The packages are written by the
 * scheduler (App\Services\Archive\YearPackages); the page follows them.
 *
 * AR01b: detaching a year in two steps (App\Services\Archive\YearDetach): «Κλείδωμα & απόκρυψη…» (the gates as a
 * ✓/✗ list, two confirmations, the year typed, the password), «Επαναφορά», a day later «Οριστική αφαίρεση…» (the year
 * typed, the password, «κατανοώ»), «Συνέχεια…» after a stop. The actions only write rows: the scheduler does the work.
 */
class OldYearsPage extends Component
{
    public ?string $message = null;

    public string $messageType = 'success';

    /** AR01b: the year whose lock / removal / resume card is open */
    public ?int $locking = null;

    public ?int $removing = null;

    public ?int $resuming = null;

    public string $password = '';

    public string $typedYear = '';

    public bool $ariadneShows = false;

    public bool $secondCopy = false;

    public bool $understood = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->role?->role === Roles::ADMIN, 403);
    }

    public function requestPackage(int $year, YearPackages $packages): void
    {
        $problem = $packages->request($year, auth()->id());
        [$this->message, $this->messageType] = $problem === null
            ? ["Ζητήθηκε το πακέτο του $year: γράφεται στο παρασκήνιο, η σελίδα δείχνει την πρόοδο.", 'success']
            : [$problem, 'error'];
    }

    public function check(int $id, YearPackages $packages): void
    {
        [$this->message, $this->messageType] = $packages->requestCheck(YearPackage::findOrFail($id))
            ? ['Ζητήθηκε ο έλεγχος: κάθε αρχείο διαβάζεται ξανά στον φάκελο του αρχείου.', 'success']
            : ['Ο έλεγχος δεν ζητήθηκε: το πακέτο δεν είναι στον φάκελο ή κάτι άλλο γίνεται τώρα.', 'error'];
    }

    public function cancel(int $id, YearPackages $packages): void
    {
        $packages->cancel(YearPackage::findOrFail($id), auth()->id());
        [$this->message, $this->messageType] = ['Ακυρώθηκε (ένα πακέτο που γράφεται σταματά στο επόμενο αρχείο).', 'success'];
    }

    /** AR01b: «Κλείδωμα & απόκρυψη…»: the confirmation card with the gates */
    public function askLock(int $year): void
    {
        $this->closeCard();
        $this->locking = $year;
    }

    public function askRemove(int $year): void
    {
        $this->closeCard();
        $this->removing = $year;
    }

    public function askResume(int $year): void
    {
        $this->closeCard();
        $this->resuming = $year;
    }

    public function closeCard(): void
    {
        $this->locking = $this->removing = $this->resuming = null;
        $this->password = $this->typedYear = '';
        $this->ariadneShows = $this->secondCopy = $this->understood = false;
        $this->resetErrorBag();
    }

    /** Step 1, confirmed: the year frozen now; the scheduler checks it in full and hides it */
    public function lock(int $year, YearDetach $detach): void
    {
        $problem = $detach->requestLock($year, auth()->user(), $this->password, $this->typedYear, $this->ariadneShows, $this->secondCopy);
        $this->done($problem, "Ζητήθηκε το κλείδωμα του $year. Ελέγχεται στο παρασκήνιο· το έτος δεν αλλάζει πια.");
    }

    /** «Επαναφορά» (and «Ακύρωση» while it is checked): one click */
    public function unlock(int $year, YearDetach $detach): void
    {
        $problem = $detach->unlock($year, auth()->user());
        $this->closeCard();
        [$this->message, $this->messageType] = $problem === null
            ? ["Το $year επέστρεψε στην εφαρμογή, όπως ήταν.", 'success'] : [$problem, 'error'];
    }

    /** Step 2, confirmed: the scheduler checks everything again, then deletes */
    public function remove(int $year, YearDetach $detach): void
    {
        $problem = $detach->requestRemove($year, auth()->user(), $this->password, $this->typedYear, $this->understood);
        $this->done($problem, "Ζητήθηκε η οριστική αφαίρεση του $year. Πρώτα ελέγχονται ξανά το πακέτο και οι εγγραφές· μέχρι να ξεκινήσει η διαγραφή, «Επαναφορά» το φέρνει πίσω.");
    }

    /** «Συνέχεια…» of a removal that stopped */
    public function resume(int $year, YearDetach $detach): void
    {
        $problem = $detach->resume($year, auth()->user(), $this->password);
        $this->done($problem, "Η αφαίρεση του $year συνεχίζει μέσα σε ένα λεπτό.");
    }

    private function done(?string $problem, string $ok): void
    {
        $this->password = '';
        if ($problem !== null) {
            $this->addError(str_contains($problem, 'κωδικ') || str_contains($problem, 'προσπάθειες') ? 'password' : 'confirm', $problem);

            return;
        }
        $this->closeCard();
        [$this->message, $this->messageType] = [$ok, 'success'];
    }

    public function render()
    {
        $detach = app(YearDetach::class);
        DetachedYears::forget();
        $years = YearPackages::years();
        $busy = YearPackage::whereIn('status', [YearPackage::QUEUED, YearPackage::RUNNING])
            ->orWhereIn('check_status', [YearPackage::QUEUED, YearPackage::RUNNING])->exists();
        $detaching = DetachedYear::whereIn('state', DetachedYear::ACTIVE)->exists();
        $card = $this->locking ?? $this->removing ?? $this->resuming;

        return view('livewire.old-years-page', [
            'years' => $years,
            'folder' => YearPackages::folder(),
            'busy' => $busy,
            'detaching' => $detaching,
            'newest' => DetachedYears::newestDetachable(),
            'ariadne' => Ariadne::url(),
            'gates' => $this->locking !== null ? $detach->lockProblems($this->locking) : [],
            'cardRow' => $card !== null ? collect($years)->firstWhere('year', $card) : null,
            'schedulerAlive' => SchedulerHeartbeat::alive(),
            'schedulerPaused' => SchedulerHeartbeat::paused(),   // Z25
        ]);
    }
}
