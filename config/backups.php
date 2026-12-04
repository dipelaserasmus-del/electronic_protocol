<?php

/*
 * R6p: the daily backup's server-side values (its settings are in Ρυθμίσεις → Αντίγραφα ασφαλείας).
 */
return [
    // Addresses (comma separated) that get the daily backup's e-mails besides the administrators who want them,
    // e.g. the system operator, who has no account in the application. Empty: only the administrators.
    'notify_emails' => env('BACKUP_NOTIFY_EMAILS', ''),
];
