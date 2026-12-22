<?php

namespace App\Console\Commands;

use App\Models\AttachmentProblem;
use App\Services\Attachments\FileChecks;
use App\Support\ScheduledJobs;
use Illuminate\Console\Command;

/** A15: the day's look at the attachments' files, when it is due and it is its turn. Prints counts only, never names. */
class CheckFilesCommand extends Command
{
    protected $signature = 'attachments:check-files
        {--now : at once, also when today\'s check is done or in the working hours}
        {--all : with --now: read every file whole, not only today\'s part (long)}';

    protected $description = 'Look for attachment files that are missing or changed on the disk (only reads)';

    public function handle(FileChecks $checks): int
    {
        if ($this->option('now')) {
            $all = (bool) $this->option('all');
            $run = $checks->run(fn (): bool => false, $all);
            if ($run === null) {
                $this->warn('A check is already running: try again when it has finished.');

                return self::FAILURE;
            }
        } else {
            $run = FileChecks::due() ? ScheduledJobs::run(ScheduledJobs::FILE_CHECK, fn () => $checks->run()) : null;
        }
        if ($run === null) {
            return self::SUCCESS;   // not due, or another job has the turn: the scheduler asks again the next minute
        }
        if ($run->error !== null) {
            $this->error('The check failed: '.$run->error);

            return self::FAILURE;
        }
        if ($run->unavailable) {
            $this->warn("The files' folder is not there, or most of the {$run->files} files are missing: is the disk connected? Nothing recorded.");

            return self::FAILURE;
        }
        $this->info("Files looked for: {$run->files}; read whole: {$run->files_read}; with a problem: ".AttachmentProblem::count()
            ."; missing from before: {$run->old_missing}; without a fingerprint: {$run->unmeasured}.");

        return self::SUCCESS;
    }
}
