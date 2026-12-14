<?php

namespace App\Services;

/**
 * Z49 (Codex review R03): the numbering lock (ProtocolNumbering::LOCK) was not free within its wait. Nothing was done;
 * the user tries again (the form keeps what was typed). Before this, the work went ahead without the lock.
 */
class ProtocolNumberingBusy extends \RuntimeException
{
    public const MESSAGE = 'Η αποθήκευση άργησε επειδή γίνονται άλλες αποθηκεύσεις ταυτόχρονα. Δεν αποθηκεύτηκε τίποτα· πατήστε ξανά.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
