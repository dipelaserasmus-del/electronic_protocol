<?php

// Only what differs from Livewire's defaults (vendor/livewire/livewire/config/livewire.php); top-level keys given
// here replace the default ones whole.
return [
    /*
     * R1b: files attached in the protocol form are first uploaded here. Livewire's default limit is 12 MB; the
     * application allows what PHP and nginx allow (64 MB, docker/php/local.ini and docker/nginx/conf.d/app.conf),
     * as the old form did. The checks of type and size per file come in R4a.
     */
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => ['required', 'file', 'max:'.(int) env('ATTACHMENT_MAX_KB', 65536)],   // same as config/attachments.php
        'directory' => null,
        // Z17b (second security review): Livewire's default is «throttle:60,1» for anyone: a signed-in user only, 20 a
        // minute with its own counter (64 MB each, kept up to 24 hours: the disk was easy to fill)
        'middleware' => ['auth', 'throttle:20,1,livewire-upload'],
        'preview_mimes' => [],   // no temporary public preview links for uploaded documents
        'max_upload_time' => 15,
        'cleanup' => true,
    ],
];
