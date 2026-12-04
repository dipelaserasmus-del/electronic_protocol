<?php

namespace App\Services\Backups;

/** R6t: a full backup or its check was cancelled on the page; FullBackups stops at its next step */
final class Cancelled extends \RuntimeException {}
