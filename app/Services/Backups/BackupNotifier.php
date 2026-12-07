<?php

namespace App\Services\Backups;

use App\Models\Config;
use App\Models\DailyBackup;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Models\RestoreTest;
use App\Models\YearArchive;
use App\Models\Role;
use App\Models\User;
use App\Services\OutgoingMail;
use App\Support\Roles;
use App\Support\UserPreferences;
use Illuminate\Support\Facades\Log;

/**
 * R6p: one e-mail to every active administrator for each run of the scheduler (a catch-up of several days is one
 * e-mail), «ΣΦΑΛΜΑ» in the subject when any day failed. Setting dailyBackupNotify: «all» (default) or «errors» only.
 * Owner, 2026-12-03: each administrator may turn them off for themselves (⚙ of the backups page, preference backupMail,
 * on by default); BACKUP_NOTIFY_EMAILS in .env adds addresses without an account (the system operator).
 * Failures also show as a banner in the app (DailyBackups::alert()), so a mail server that is down hides nothing.
 * R6q: the same for each full backup (sendFull()), and for a check that found damage.
 * R6v: each test restore (sendRestoreTest()), and its announcement some days before (sendRestoreTestNotice()).
 */
final class BackupNotifier
{
    public function __construct(private OutgoingMail $mail) {}

    /** @param list<DailyBackup> $runs */
    public function send(array $runs): int
    {
        if ($runs === []) {
            return 0;
        }
        $failed = array_filter($runs, fn (DailyBackup $r) => $r->status !== DailyBackup::OK || $r->fell_back || $r->missing_files > 0);   // review: missing files too
        if ($failed === [] && (string) Config::getConfigValueOf('dailyBackupNotify') === 'errors') {
            return 0;
        }
        $days = array_values(array_unique(array_map(fn (DailyBackup $r) => $r->day->format('d/m/Y'), $runs)));
        $when = count($days) === 1 ? $days[0] : $days[0].' – '.end($days);
        $office = (string) Config::getConfigValueOf('ipiresiasName');
        $subject = ($failed !== [] ? 'ΣΦΑΛΜΑ στο αντίγραφο ασφαλείας ' : 'Αντίγραφο ασφαλείας ').$when
            .($failed !== [] ? '' : ': ολοκληρώθηκε').($office !== '' ? ' — '.$office : '');
        $html = view('emails.daily-backup', ['runs' => $runs, 'failed' => $failed !== [], 'office' => $office])->render();

        return $this->deliver($subject, $html);
    }

    /** R6q: one e-mail for a full backup made (or failed), or for a check of one that found damage ($verified) */
    public function sendFull(FullBackup $backup, bool $verified = false): int
    {
        $failed = $verified || $backup->status !== FullBackup::OK;
        if (! $failed && (string) Config::getConfigValueOf('dailyBackupNotify') === 'errors') {
            return 0;
        }
        $office = (string) Config::getConfigValueOf('ipiresiasName');
        $when = $backup->requested_at->format('d/m/Y H:i');
        $subject = ($verified ? 'ΣΦΑΛΜΑ στον έλεγχο του πλήρους αντιγράφου ασφαλείας ' : ($failed ? 'ΣΦΑΛΜΑ στο πλήρες αντίγραφο ασφαλείας ' : 'Πλήρες αντίγραφο ασφαλείας '))
            .$when.($failed ? '' : ': ολοκληρώθηκε').($office !== '' ? ' — '.$office : '');
        $html = view('emails.full-backup', ['b' => $backup, 'failed' => $failed, 'verified' => $verified, 'office' => $office])->render();

        return $this->deliver($subject, $html);
    }

    /** R6r: one e-mail for a year archive made (or failed) */
    public function sendYear(YearArchive $archive): int
    {
        $failed = $archive->status !== YearArchive::OK;
        if (! $failed && (string) Config::getConfigValueOf('dailyBackupNotify') === 'errors') {
            return 0;
        }
        $office = (string) Config::getConfigValueOf('ipiresiasName');
        $subject = ($failed ? 'ΣΦΑΛΜΑ στο αρχείο του έτους ' : 'Αρχείο του έτους ').$archive->year.($failed ? '' : ': ολοκληρώθηκε')
            .($office !== '' ? ' — '.$office : '');
        $html = view('emails.year-archive', ['a' => $archive, 'failed' => $failed, 'office' => $office])->render();

        return $this->deliver($subject, $html);
    }

    /**
     * R6s: who is told and the office's name, read before a restore replaces the tables they come from (review: a
     * failed load and roll-back may leave no table to read them from, when the e-mail matters most)
     *
     * @return array{to: list<string>, office: string}
     */
    public function audience(): array
    {
        return ['to' => self::recipients(), 'office' => (string) Config::getConfigValueOf('ipiresiasName')];
    }

    /** R6s: one e-mail for every restore that ended: done, failed, or put back as it was (never only on errors) */
    public function sendRestore(FullRestore $restore, ?array $audience = null): int
    {
        if (! in_array($restore->status, [FullRestore::OK, FullRestore::FAILED, FullRestore::ROLLED_BACK], true)) {
            return 0;
        }
        $audience ??= $this->audience();
        $office = $audience['office'];
        $subject = ($restore->status === FullRestore::OK ? 'Επαναφορά αντιγράφου ασφαλείας: ολοκληρώθηκε' : 'ΣΦΑΛΜΑ στην επαναφορά αντιγράφου ασφαλείας')
            .($office !== '' ? ' — '.$office : '');
        $html = view('emails.full-restore', ['r' => $restore, 'office' => $office])->render();

        return $this->deliver($subject, $html, $audience['to']);
    }

    /** R6v: one e-mail for each test restore that ended (a good one not when only errors are wanted) */
    public function sendRestoreTest(RestoreTest $test): int
    {
        $failed = $test->status !== RestoreTest::OK;
        if (! in_array($test->status, [RestoreTest::OK, RestoreTest::FAILED], true)
            || (! $failed && (string) Config::getConfigValueOf('dailyBackupNotify') === 'errors')) {
            return 0;
        }
        $office = (string) Config::getConfigValueOf('ipiresiasName');
        $subject = ($failed ? 'ΣΦΑΛΜΑ στη δοκιμαστική επαναφορά ' : 'Δοκιμαστική επαναφορά ').$test->requested_at->format('d/m/Y')
            .($failed ? '' : ': εντάξει').($office !== '' ? ' — '.$office : '');
        $html = view('emails.restore-test', ['t' => $test, 'failed' => $failed, 'office' => $office])->render();

        return $this->deliver($subject, $html);
    }

    /** R6v: the announcement, some days before the monthly test restore (the server must be on that Sunday) */
    public function sendRestoreTestNotice(\Carbon\CarbonImmutable $at): int
    {
        $office = (string) Config::getConfigValueOf('ipiresiasName');
        $subject = 'Δοκιμαστική επαναφορά την Κυριακή '.$at->format('d/m/Y H:i').($office !== '' ? ' — '.$office : '');
        $html = view('emails.restore-test-notice', ['at' => $at, 'office' => $office])->render();

        return $this->deliver($subject, $html);
    }

    /** AR01c (B8): the events of a detached year; AR01b adds the lock and removal ones */
    public const DETACHED_EVENTS = [
        'reapplied' => ['Επανεφαρμογή απόσπασης του έτους %d μετά από επαναφορά', false],
        'untrusted' => ['ΣΦΑΛΜΑ: μη επαληθευμένη απόσπαση του έτους %d', true],
        // AR01b: the two steps (App\Services\Archive\YearDetach)
        'lock_requested' => ['Αίτηση κλειδώματος του έτους %d (αρχείο ΑΡΙΑΔΝΗ)', false],
        'locked' => ['Το έτος %d κλειδώθηκε και κρύφτηκε από την εφαρμογή', false],
        'lock_failed' => ['ΣΦΑΛΜΑ: το κλείδωμα του έτους %d δεν έγινε', true],
        'unlocked' => ['Επαναφορά του έτους %d στην εφαρμογή', false],
        'remove_requested' => ['Αίτηση οριστικής αφαίρεσης του έτους %d', false],
        'remove_failed' => ['ΣΦΑΛΜΑ: ο έλεγχος πριν από την αφαίρεση του έτους %d απέτυχε — τίποτα δεν διαγράφηκε', true],
        'removal_started' => ['Ξεκίνησε η οριστική αφαίρεση του έτους %d', false],
        'removal_stopped' => ['ΣΦΑΛΜΑ: η αφαίρεση του έτους %d σταμάτησε', true],
        'removal_resumed' => ['Συνέχεια της αφαίρεσης του έτους %d', false],
        'removed' => ['Το έτος %d αποσπάστηκε στο αρχείο ΑΡΙΑΔΝΗ', false],
    ];

    /**
     * AR01c: one e-mail about a year detached to ΑΡΙΑΔΝΗ, to every active administrator whatever their backup e-mail
     * choice (owner, 2026-12-07: «the administrators told»), and BACKUP_NOTIFY_EMAILS. Never throws (OutgoingMail).
     *
     * @param  list<string>  $lines
     */
    public function sendDetached(int $year, string $event, array $lines = []): int
    {
        [$title, $failed] = self::DETACHED_EVENTS[$event] ?? ['Αρχείο παλαιών ετών: έτος %d', false];
        $office = (string) Config::getConfigValueOf('ipiresiasName');
        $subject = sprintf($title, $year).($office !== '' ? ' — '.$office : '');
        $html = view('emails.detached-year', ['year' => $year, 'title' => sprintf($title, $year), 'failed' => $failed,
            'lines' => $lines, 'office' => $office, 'ariadne' => \App\Support\Ariadne::url($year)])->render();

        return $this->deliver($subject, $html, self::administrators());
    }

    /** @return list<string> every active administrator with an address, and BACKUP_NOTIFY_EMAILS */
    public static function administrators(): array
    {
        $role = Role::where('role', Roles::ADMIN)->value('id');
        $admins = User::where('role_id', $role)->whereNotNull('active')->whereNotNull('email')->where('email', '!=', '')->pluck('email');
        $extra = collect(preg_split('/[\s,;]+/', (string) config('backups.notify_emails'), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

        return $admins->merge($extra)->map(fn ($e) => trim($e))->unique(fn ($e) => mb_strtolower($e))->values()->all();
    }

    /** @param  list<string>|null  $to  null: the recipients as they are now */
    private function deliver(string $subject, string $html, ?array $to = null): int
    {
        $sent = 0;
        foreach ($to ?? self::recipients() as $email) {
            if ($this->mail->sendHtml($email, $subject, $html, 'intra-mail')) {
                $sent++;
            }
        }
        if ($sent === 0) {
            Log::warning('Backup: no administrator could be e-mailed', ['subject' => $subject]);
        }

        return $sent;
    }

    /**
     * @return list<string> the active administrators who have not turned the e-mails off, and the addresses of
     *                      BACKUP_NOTIFY_EMAILS (config backups.notify_emails)
     */
    public static function recipients(): array
    {
        $role = Role::where('role', Roles::ADMIN)->value('id');
        $admins = User::where('role_id', $role)->whereNotNull('active')->whereNotNull('email')->where('email', '!=', '')->get()
            ->filter(fn (User $u) => UserPreferences::get($u, 'backupMail') !== 'off')->pluck('email');
        $extra = collect(preg_split('/[\s,;]+/', (string) config('backups.notify_emails'), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

        return $admins->merge($extra)->map(fn ($e) => trim($e))->unique(fn ($e) => mb_strtolower($e))->values()->all();
    }
}
