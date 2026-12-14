<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * P17 (owner, 2026-12-14): a failure a service reports both on the application's pages (Greek: getMessage(), as
 * before) and in the system operator's terminal (English: $english), through the artisan commands ops.sh runs.
 * A command prints TwoLanguageException::english($e): the English text of one of these, any other exception's own.
 */
class TwoLanguageException extends RuntimeException
{
    public function __construct(string $greek, public readonly string $english, ?\Throwable $previous = null)
    {
        parent::__construct($greek, 0, $previous);
    }

    /** The text for the terminal */
    public static function english(\Throwable $e): string
    {
        return $e instanceof self ? $e->english : $e->getMessage();
    }
}
