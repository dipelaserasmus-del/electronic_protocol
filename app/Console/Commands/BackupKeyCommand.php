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

    protected $description = 'Το αποτύπωμα του κλειδιού κρυπτογράφησης των πλήρων αντιγράφων (BACKUP_KEY)';

    public function handle(): int
    {
        $key = BackupKey::current();
        if ($key === null) {
            $this->warn((string) BackupKey::problem());

            return self::FAILURE;
        }
        $this->line('Αποτύπωμα του κλειδιού: '.BackupKey::display($key->fingerprint));
        foreach (array_filter(array_map('trim', explode(',', (string) config('backups.old_keys', '')))) as $text) {
            $old = BackupKey::fromString($text);
            $this->line('Παλαιότερο κλειδί: '.($old ? BackupKey::display($old->fingerprint) : 'μη έγκυρο (BACKUP_OLD_KEYS)'));
        }
        $this->line((string) Config::getConfigValueOf('fullBackupEncrypt') === '1'
            ? 'Η κρυπτογράφηση είναι ενεργή.'
            : 'Η κρυπτογράφηση δεν είναι ενεργή (Ρυθμίσεις → Αντίγραφα ασφαλείας → Κρυπτογράφηση των πλήρων αντιγράφων).');

        return self::SUCCESS;
    }
}
