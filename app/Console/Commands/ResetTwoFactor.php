<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Console\Command;

/**
 * S06 (owner, 2026-12-03): the way back in when the only administrator lost the phone with the code app (an
 * administrator resets anyone else's on Χρήστες). Run on the server:
 *   docker compose exec app php artisan users:reset-2fa <username>
 * After a new APP_KEY the stored keys can no longer be read (they are encrypted with it): `--all` resets everyone.
 * The key is removed; if 2FA is required for that user, the next sign-in sets it up again.
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'users:reset-2fa {username? : the user name (Username) of the account}
        {--all : every user (after a new APP_KEY: the keys made with the old one can no longer be read)}';

    protected $description = 'Removes a user\'s two-step sign-in key (a lost phone); the next sign-in sets it up again if required';

    public function handle(): int
    {
        if ($this->option('all')) {
            $users = User::whereNotNull('two_factor_secret')->get();
            foreach ($users as $user) {
                $this->reset($user);
            }
            $this->info("Επαναφέρθηκε ο έλεγχος δύο βημάτων {$users->count()} χρηστών.");

            return self::SUCCESS;
        }
        if ((string) $this->argument('username') === '') {
            $this->error('Γράψτε το username, ή --all για όλους.');

            return self::FAILURE;
        }
        $user = User::where('username', (string) $this->argument('username'))->first();
        if (! $user) {
            $this->error('Δεν υπάρχει χρήστης με αυτό το username.');

            return self::FAILURE;
        }
        if (! $user->hasTwoFactor()) {
            $this->info("Ο «{$user->username}» δεν έχει ρυθμισμένο έλεγχο δύο βημάτων: τίποτα να γίνει.");

            return self::SUCCESS;
        }

        $this->reset($user);
        $this->info("Ο έλεγχος δύο βημάτων του «{$user->username}» επαναφέρθηκε."
            .($user->two_factor_required ? ' Στην επόμενη είσοδο θα τον ρυθμίσει ξανά.' : ''));

        return self::SUCCESS;
    }

    private function reset(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->saveQuietly();
        AuditLog::asSystem(fn () => AuditLog::record('two_factor_reset', 'user', $user->id, context: ['username' => $user->username, 'command' => true]));
    }
}
