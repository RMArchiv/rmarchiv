<?php

return [
    // The profile and authentication switch will be activated together after
    // isolated acceptance. No partially deployed credential path.
    'profile_enabled' => env('RMARCHIV_BACKUP_PROFILE_ENABLED', false),
];
