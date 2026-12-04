<?php

namespace App\Services\Backups;

/** R6q: a file listed for the backup was gone when it was copied (moved to the trash, deleted meanwhile) */
final class FileVanished extends \RuntimeException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct("Το αρχείο $path δεν υπάρχει πια.");
    }
}
