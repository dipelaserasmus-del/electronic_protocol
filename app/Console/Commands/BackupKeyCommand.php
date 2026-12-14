<?php

namespace App\Console\Commands;

use App\Models\Config;
use App\Services\Backups\BackupKey;
use Illuminate\Console\Command;

/**
 * R6u: the fingerprint of the key in .env (BACKUP_KEY) and of the older ones (BACKUP_OLD_KEYS), never the key itself;
 * whether encryption is on. `./ops.sh backup-key` writes a key into .env and runs this to show its fingerprint.
 */
class BackupKeyCommand extends Command
{
    protected $signature = 'backups:key';

    protected $description = 'The fingerprint of the full backups\' encryption key (BACKUP_KEY)';

    public function handle(): int
    {
        $key = BackupKey::current();
        if ($key === null) {
            $this->warn((string) BackupKey::problem(english: true));

            return self::FAILURE;
        }
        $this->line('Key fingerprint: '.BackupKey::display($key->fingerprint));
        foreach (array_filter(array_map('trim', explode(',', (string) config('backups.old_keys', '')))) as $text) {
            $old = BackupKey::fromString($text);
            $this->line('Older key: '.($old ? BackupKey::display($old->fingerprint) : 'not valid (BACKUP_OLD_KEYS)'));
        }
        $this->line((string) Config::getConfigValueOf('fullBackupEncrypt') === '1'
            ? 'Encryption is on.'
            : 'Encryption is off (to turn it on: «Ρυθμίσεις → Αντίγραφα ασφαλείας → Κρυπτογράφηση των πλήρων αντιγράφων»).');

        return self::SUCCESS;
    }
}
