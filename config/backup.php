<?php

// Empty values in .env (BACKUP_PATH=) fall back to the defaults, hence ?: instead of env() defaults.
return [
    // Outside the web root. On the server storage/ is shared between releases, so backups survive deploys.
    'path' => env('BACKUP_PATH') ?: storage_path('app/private/backups'),

    // Backups older than this are deleted after the next successful backup.
    'keep_days' => (int) (env('BACKUP_KEEP_DAYS') ?: 14),

    // mariadb-dump / mariadb, falling back to mysqldump / mysql, when empty.
    'dump_binary' => env('BACKUP_DUMP_BINARY') ?: null,
    'client_binary' => env('BACKUP_CLIENT_BINARY') ?: null,

    'timeout_seconds' => (int) (env('BACKUP_TIMEOUT_SECONDS') ?: 900),
];
