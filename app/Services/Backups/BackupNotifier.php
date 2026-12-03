<?php

namespace App\Services\Backups;

use App\Models\Config;
use App\Models\DailyBackup;
use App\Models\Role;
use App\Models\User;
use App\Services\OutgoingMail;
use App\Support\Roles;
use Illuminate\Support\Facades\Log;

/**
 * R6p: one e-mail to every active administrator for each run of the scheduler (a catch-up of several days is one
 * e-mail), «ΣΦΑΛΜΑ» in the subject when any day failed. Setting dailyBackupNotify: «all» (default) or «errors» only.
 * Failures also show as a banner in the app (DailyBackups::alert()), so a mail server that is down hides nothing.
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
        $failed = array_filter($runs, fn (DailyBackup $r) => $r->status !== DailyBackup::OK || $r->fell_back);
        if ($failed === [] && (string) Config::getConfigValueOf('dailyBackupNotify') === 'errors') {
            return 0;
        }
        $days = array_values(array_unique(array_map(fn (DailyBackup $r) => $r->day->format('d/m/Y'), $runs)));
        $when = count($days) === 1 ? $days[0] : $days[0].' – '.end($days);
        $office = (string) Config::getConfigValueOf('ipiresiasName');
        $subject = ($failed !== [] ? 'ΣΦΑΛΜΑ στο αντίγραφο ασφαλείας ' : 'Αντίγραφο ασφαλείας ').$when
            .($failed !== [] ? '' : ': ολοκληρώθηκε').($office !== '' ? ' — '.$office : '');
        $html = view('emails.daily-backup', ['runs' => $runs, 'failed' => $failed !== [], 'office' => $office])->render();
        $sent = 0;
        foreach (self::recipients() as $email) {
            if ($this->mail->sendHtml($email, $subject, $html, 'intra-mail')) {
                $sent++;
            }
        }
        if ($sent === 0) {
            Log::warning('Daily backup: no administrator could be e-mailed', ['subject' => $subject]);
        }

        return $sent;
    }

    /** @return list<string> the e-mail addresses of the active administrators */
    public static function recipients(): array
    {
        $role = Role::where('role', Roles::ADMIN)->value('id');

        return User::where('role_id', $role)->whereNotNull('active')->whereNotNull('email')->where('email', '!=', '')
            ->pluck('email')->unique()->values()->all();
    }
}
