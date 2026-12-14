<?php

namespace App\Console\Commands;

use App\Services\Attachments\Trash;
use Illuminate\Console\Command;

/** R4b: delete for good the attachments that have been in the trash longer than the retention («Ρυθμίσεις»). */
class PurgeTrash extends Command
{
    protected $signature = 'attachments:purge-trash';

    protected $description = 'Deletes for good the attachments and protocols in the trash longer than the days set in «Ρυθμίσεις»';

    public function handle(Trash $trash, \App\Services\Protocols\ProtocolTrash $protocols): int
    {
        $days = $trash->retentionDays();
        if ($days === 0) {
            $this->info('The trash keeps everything until it is emptied by hand (set to 0 days).');
            return self::SUCCESS;
        }
        $p = $protocols->purgeExpired();   // R4h
        $this->info('Deleted for good: ' . $trash->purgeExpired() . " files and $p protocols (in the trash over $days days).");
        return self::SUCCESS;
    }
}
