<?php

/*
 * R6p: the daily backup's server-side values (its settings are in Ρυθμίσεις → Αντίγραφα ασφαλείας).
 */
return [
    // Addresses (comma separated) that get the daily backup's e-mails besides the administrators who want them,
    // e.g. the system operator, who has no account in the application. Empty: only the administrators.
    'notify_emails' => env('BACKUP_NOTIFY_EMAILS', ''),

    // R6u: the key of the full backups' encryption (44 characters; `./ops.sh backup-key` makes one). Never on the backup
    // disk: without it the encrypted backups cannot be read by anyone, not even to restore them. Used only when
    // «Κρυπτογράφηση» is on in Ρυθμίσεις.
    'key' => env('BACKUP_KEY', ''),

    // R6u: keys replaced by a newer one (comma separated): the backups made with them stay readable
    'old_keys' => env('BACKUP_OLD_KEYS', ''),
];
