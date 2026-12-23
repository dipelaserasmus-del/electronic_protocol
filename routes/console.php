<?php

use App\Support\ScheduledJobs;
use App\Support\SchemaGate;
use App\Support\WorkingHours;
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

// Z25: every job below that uses the database first asks SchemaGate::ready(): with a migration not yet run (new code
// after `git pull`, before `migrate`) or no database to reach it is skipped, with one warning an hour in the log instead
// of an error every minute; it runs again by itself once the database is migrated
$databaseReady = fn (): bool => SchemaGate::ready();

// Z26 (owner, 2026-12-09): the clean-ups never run during the working hours (App\Support\WorkingHours, Ρυθμίσεις); the
// backups and the test restore keep the same rule in their services, so what an administrator asks for runs at once
$outsideWorkingHours = fn (): bool => ! WorkingHours::holds();

// Z47 (owner, 2026-12-14): the scheduler's jobs one after the other, never at the same time (App\Support\ScheduledJobs):
// the daily backup, the full backup, the test restore, then the clean-ups; a clean-up's turn comes when no backup waits
// and none runs (one skipped is done by the next one: `daily-cleanup` every hour)
$cleanupsTurn = fn (): bool => ScheduledJobs::waitingBefore(ScheduledJobs::CLEANUP) === null && ! ScheduledJobs::busy();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->describe('Display an inspiring quote');

// X01: the audit log's retention (AUDIT_KEEP_DAYS), by hand; the scheduler runs it with the trash's clean-up below
Artisan::command('audit:purge', function () {
    $this->info('Audit log entries removed: '.\App\Services\Audit\AuditLog::purgeExpired());
})->describe('Remove audit log entries older than AUDIT_KEEP_DAYS');

// Z26: the day's clean-up of the trash and the audit log once a day outside the working hours, also when the server was
// off at midnight (the date claimed: App\Http\Middleware\PurgeTrashDaily::runOnce(), which also runs it on the first
// request of the day). Z53 (Codex review R07): the scheduler's only way to it; `attachments:purge-trash` and
// `audit:purge` were also scheduled daily at midnight, a second path the same night, and stay for running by hand.
// Z58: its bool is not returned: a callback that returns false is a failed job to the scheduler («exit code 1» logged
// every hour once the day's clean-up was done); nothing to do is no failure
Schedule::call(function (): void {
    \App\Http\Middleware\PurgeTrashDaily::runOnce();
})->hourly()->name('daily-cleanup')
    ->when($databaseReady)->when($outsideWorkingHours)->when($cleanupsTurn);

// R6p: the daily backup. Checked every minute by the scheduler container (`schedule:work`); it does something only when
// a backup is due (its time from Ρυθμίσεις, or a missed one when the server comes back on): App\Services\Backups\DailyBackups
Schedule::command('backups:daily')->everyMinute()->when($databaseReady)->withoutOverlapping(180);

// R6q: the full backups asked for on the backups page, and their checks (App\Services\Backups\FullBackups::work()); in the
// background, so a long first backup does not hold up the daily one
Schedule::command('backups:full')->everyMinute()->when($databaseReady)->withoutOverlapping(720)->runInBackground();

// AR01a: the year packages for the archive ΑΡΙΑΔΝΗ asked for on «Παλαιά έτη (ΑΡΙΑΔΝΗ)» and their checks
// (App\Services\Archive\YearPackages::work()); in the background, for hours on a year of 72 GB
Schedule::command('archive:packages')->everyMinute()->when($databaseReady)->withoutOverlapping(1440)->runInBackground();

// AR01c: the years detached to ΑΡΙΑΔΝΗ stay out (App\Services\Archive\DetachedYears::guard()): the ledgers, a removed
// year's rows after a raw load, the backups letting go of its files; AR01b adds the detach steps to the same command
Schedule::command('archive:detach')->everyMinute()->when($databaseReady)->withoutOverlapping(1440)->runInBackground();

// R5zj: the inbox's e-mails downloaded in the background, when an administrator turned it on (App\Services\Mail\InboxSync,
// which knows when it is time). Its mutex names the database: the demo and the real-data copy share the cache folder, and
// one's silent mail server would hold back the other's downloads. R5zk: and the e-mails registered without the mail
// server are moved (InboxMover), also after that was turned off
Schedule::command('inbox:sync')->everyMinute()->when($databaseReady)->when(fn (): bool => \App\Services\Mail\InboxSync::enabled() || \App\Services\Mail\InboxMoves::anyOpen())
    ->createMutexNameUsing(\App\Services\Mail\InboxSync::key('mutex'))->withoutOverlapping(20)->runInBackground();

// R5zl: the receipts that wait for the outgoing mail server (App\Services\Mail\ReceiptRetries), also after the setting was
// turned off; in the background: a silent server holds a run for a minute
Schedule::command('receipts:retry')->everyMinute()->when($databaseReady)->when(fn (): bool => \App\Services\Mail\ReceiptRetries::anyWaiting())
    ->createMutexNameUsing(\App\Services\Mail\ReceiptRetries::key('mutex'))->withoutOverlapping(10)->runInBackground();

// FR04: the forwarded e-mails that wait (App\Services\Forwarding\Outbox), and their copies for the sent folder; also after forwarding was
// turned off, when the administrator chose to let them go
Schedule::command('forwards:send')->everyMinute()->when($databaseReady)->when(fn (): bool => \App\Services\Forwarding\Outbox::anyWork())
    ->createMutexNameUsing(\App\Services\Forwarding\Outbox::key('mutex'))->withoutOverlapping(15)->runInBackground();

// R6t: the scheduler says it is running, every minute; the backups page warns when it has not for a few minutes
// (App\Support\SchedulerHeartbeat)
Schedule::call(fn () => \App\Support\SchedulerHeartbeat::beat())->everyMinute()->name('scheduler-heartbeat');

// A15: the attachments' files, once a day outside the working hours: missing or changed on the disk (App\Services\Attachments\
// FileChecks); in the background, up to 20 minutes, after the backups that wait. Its mutex names the database, as inbox:sync's
Schedule::command('attachments:check-files')->everyMinute()->when($databaseReady)->when(fn (): bool => \App\Services\Attachments\FileChecks::due())
    ->createMutexNameUsing(ScheduledJobs::key().':files')->withoutOverlapping(60)->runInBackground();

// Z25: the log files' retention, LOG_DAILY_DAYS (30) days (App\Services\Logs\LogRetention); no database needed. Z47: every
// hour (it deletes only files past the policy, so a second pass does nothing): at 03:17 alone it never ran on a server
// switched off at night
Schedule::command('logs:prune')->hourlyAt(17)->when($outsideWorkingHours)->when(fn (): bool => ! ScheduledJobs::busy());

// P21: today's free space of each drive (the server's ./ops.sh disk-report) and the application's size, for the forecast
// on «Αντίγραφα ασφαλείας» (App\Services\Disks\HostDisks); a few small queries, so also in the working hours
Schedule::command('disks:record')->hourlyAt(23)->when($databaseReady)->withoutOverlapping(30);
