<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->describe('Display an inspiring quote');

// R4b: the trash's clean-up. The Docker stack has no scheduler; App\Http\Middleware\PurgeTrashDaily runs it once a day.
Schedule::command('attachments:purge-trash')->daily();

// X01: the audit log's retention (AUDIT_KEEP_DAYS); also run by PurgeTrashDaily with the trash's clean-up
Artisan::command('audit:purge', function () {
    $this->info('Εγγραφές ιστορικού που αφαιρέθηκαν: '.\App\Services\Audit\AuditLog::purgeExpired());
})->describe('Remove audit log entries older than AUDIT_KEEP_DAYS');
Schedule::command('audit:purge')->daily();

// R6p: the daily backup. Checked every minute by the scheduler container (`schedule:work`); it does something only when
// a backup is due (its time from Ρυθμίσεις, or a missed one when the server comes back on): App\Services\Backups\DailyBackups
Schedule::command('backups:daily')->everyMinute()->withoutOverlapping(180);

// R6q: the full backups asked for on the backups page, and their checks (App\Services\Backups\FullBackups::work()); in the
// background, so a long first backup does not hold up the daily one
Schedule::command('backups:full')->everyMinute()->withoutOverlapping(720)->runInBackground();

// AR01a: the year packages for the archive ΑΡΙΑΔΝΗ asked for on «Παλαιά έτη (ΑΡΙΑΔΝΗ)» and their checks
// (App\Services\Archive\YearPackages::work()); in the background, for hours on a year of 72 GB
Schedule::command('archive:packages')->everyMinute()->withoutOverlapping(1440)->runInBackground();

// AR01c: the years detached to ΑΡΙΑΔΝΗ stay out (App\Services\Archive\DetachedYears::guard()): the ledgers, a removed
// year's rows after a raw load, the backups letting go of its files; AR01b adds the detach steps to the same command
Schedule::command('archive:detach')->everyMinute()->withoutOverlapping(1440)->runInBackground();

// R6t: the scheduler says it is running, every minute; the backups page warns when it has not for a few minutes
// (App\Support\SchedulerHeartbeat)
Schedule::call(fn () => \App\Support\SchedulerHeartbeat::beat())->everyMinute()->name('scheduler-heartbeat');
