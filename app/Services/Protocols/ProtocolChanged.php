<?php

namespace App\Services\Protocols;

use Illuminate\Validation\ValidationException;

/**
 * Z33 (C31): a save from a form opened earlier changes a field that someone else changed meanwhile, to another value.
 * Nothing was saved. The errors (one per such field) say what the field holds now; $current gives those values in the
 * form's shape, so the form can take them as its new starting point: saving again then keeps the user's value.
 */
final class ProtocolChanged extends ValidationException
{
    /** @var array<string, ?string> field => its value now (dates d/m/Y) */
    public array $current = [];

    /**
     * @param array<string, string> $messages field => message
     * @param array<string, ?string> $current field => its value now
     */
    public static function fields(array $messages, array $current): self
    {
        $e = self::withMessages($messages);
        $e->current = $current;

        return $e;
    }
}
