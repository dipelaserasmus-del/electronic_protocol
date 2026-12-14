<?php

namespace App\Services;

/**
 * Z50 (Codex review R04): the next automatic number of the year would be past ProtocolNumbering::MAX_NUMBER. Nothing is
 * written; existing numbers are never changed or reused.
 */
class ProtocolNumbersExhausted extends \RuntimeException
{
    public function __construct(public readonly int $etos)
    {
        parent::__construct('Οι αριθμοί πρωτοκόλλου του '.$etos.' εξαντλήθηκαν: ο μεγαλύτερος είναι '
            .number_format(ProtocolNumbering::MAX_NUMBER, 0, ',', '.').'. Δεν αποθηκεύτηκε τίποτα· ενημερώστε τον διαχειριστή.');
    }
}
