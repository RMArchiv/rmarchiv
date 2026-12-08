<?php

return [
    'directory' => env('RMARCHIV_DB_BACKUP_DIRECTORY', '/var/lib/rmarchiv/db-backups'),
    'retention_days' => env('RMARCHIV_DB_BACKUP_RETENTION_DAYS', 30),
    'timeout_seconds' => 600,
];
