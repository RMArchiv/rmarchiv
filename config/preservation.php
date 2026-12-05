<?php

return [
    'fixity_enabled'=>env('RMARCHIV_FIXITY_ENABLED',false),
    'fixity_batch_size'=>env('RMARCHIV_FIXITY_BATCH_SIZE',5),
    'fixity_recurring_enabled'=>env('RMARCHIV_FIXITY_RECURRING_ENABLED',false),
    'fixity_recurring_max_read_gib'=>env('RMARCHIV_FIXITY_RECURRING_MAX_READ_GIB',4),
    'fixity_recurring_interval_days'=>env('RMARCHIV_FIXITY_RECURRING_INTERVAL_DAYS',30),
    'fixity_recurring_min_batch_minutes'=>env('RMARCHIV_FIXITY_RECURRING_MIN_BATCH_MINUTES',5),
    'fixity_recurring_min_free_mib'=>env('RMARCHIV_FIXITY_RECURRING_MIN_FREE_MIB',128),
];
