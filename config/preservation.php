<?php

return [
    'lost_game_register_enabled'=>env('RMARCHIV_LOST_GAME_REGISTER_ENABLED',false),
    // Candidate only; no scheduler or runtime command before operational approval.
    'lost_game_retention_enabled'=>env('RMARCHIV_LOST_GAME_RETENTION_ENABLED',false),
    'fixity_enabled'=>env('RMARCHIV_FIXITY_ENABLED',false),
    'public_checksums_enabled'=>env('RMARCHIV_PUBLIC_CHECKSUMS_ENABLED',true),
    'fixity_batch_size'=>env('RMARCHIV_FIXITY_BATCH_SIZE',5),
    'fixity_recurring_enabled'=>env('RMARCHIV_FIXITY_RECURRING_ENABLED',false),
    'fixity_recurring_max_read_gib'=>env('RMARCHIV_FIXITY_RECURRING_MAX_READ_GIB',4),
    'fixity_recurring_interval_days'=>env('RMARCHIV_FIXITY_RECURRING_INTERVAL_DAYS',30),
    'fixity_recurring_min_batch_minutes'=>env('RMARCHIV_FIXITY_RECURRING_MIN_BATCH_MINUTES',5),
    'fixity_recurring_min_free_mib'=>env('RMARCHIV_FIXITY_RECURRING_MIN_FREE_MIB',128),
    'health_db_hostname'=>env('RMARCHIV_HEALTH_DB_HOSTNAME'),
    'health_db_datadir'=>env('RMARCHIV_HEALTH_DB_DATADIR'),
    'health_db_device'=>env('RMARCHIV_HEALTH_DB_DEVICE'),
    'health_db_warn_mib'=>env('RMARCHIV_HEALTH_DB_WARN_MIB',2048),
    'health_db_critical_mib'=>env('RMARCHIV_HEALTH_DB_CRITICAL_MIB',512),
    'health_storage_warn_mib'=>env('RMARCHIV_HEALTH_STORAGE_WARN_MIB',1024),
    'health_storage_critical_mib'=>env('RMARCHIV_HEALTH_STORAGE_CRITICAL_MIB',128),
    'health_warn_percent'=>env('RMARCHIV_HEALTH_WARN_PERCENT',10),
    'health_critical_percent'=>env('RMARCHIV_HEALTH_CRITICAL_PERCENT',5),
];
