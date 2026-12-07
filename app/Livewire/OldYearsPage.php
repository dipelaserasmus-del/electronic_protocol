<?php

namespace App\Livewire;

use App\Models\YearPackage;
use App\Services\Archive\YearPackages;
use App\Support\Roles;
use App\Support\SchedulerHeartbeat;
use Livewire\Component;

/**
 * AR01a (owner, 2026-12-07): «Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)», administrators only — its own page, not a section of
 * the backups (detaching removes data; a backup does not). One row per protocol year: what it holds, its package in
 * the archive folder, «Δημιουργία πακέτου» for a closed year, «Έλεγχος», «Ακύρωση». The packages are written by the
 * scheduler (App\Services\Archive\YearPackages); the page follows them. Detaching a year is AR01b.
 */
class OldYearsPage extends Component
{
    public ?string $message = null;

    public string $messageType = 'success';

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

    public function render()
    {
        $years = YearPackages::years();
        $busy = YearPackage::whereIn('status', [YearPackage::QUEUED, YearPackage::RUNNING])
            ->orWhereIn('check_status', [YearPackage::QUEUED, YearPackage::RUNNING])->exists();

        return view('livewire.old-years-page', [
            'years' => $years,
            'folder' => YearPackages::folder(),
            'busy' => $busy,
            'schedulerAlive' => SchedulerHeartbeat::alive(),
        ]);
    }
}
