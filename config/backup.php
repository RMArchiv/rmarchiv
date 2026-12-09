<?php

return [
    // The profile and authentication switch will be activated together after
    // isolated acceptance. No partially deployed credential path.
    'profile_enabled' => env('RMARCHIV_BACKUP_PROFILE_ENABLED', false),
    // Owner-approved rolling retention for permission audit events only.
    'audit_retention_days' => env('RMARCHIV_BACKUP_AUDIT_RETENTION_DAYS', 90),
    // Non-secret generation held outside database snapshots. Fresh value
    // required BEFORE a restore, never copy a previous generation back.
    'restore_epoch' => env('RMARCHIV_BACKUP_RESTORE_EPOCH',
        env('APP_ENV')==='testing' && env('RMARCHIV_TEST_ISOLATED')==='1'
            ? hash('sha256','isolated-backup-fixture-epoch') : null),
];
