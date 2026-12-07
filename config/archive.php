<?php

/*
 * AR01a (owner, 2026-12-07): the archive of old years, read by ΑΡΙΑΔΝΗ. ΘΗΣΕΑΣ writes one year package per closed year
 * into this folder (docs/ARCHIVE.md, the format docs/ARCHIVE-PACKAGE.md). The folder is the same inside every
 * container: docker-compose.yml mounts the host's ARCHIVE_DIR there (another drive or a network share; .env).
 */
return [
    'root' => '/mnt/archive',
];
