<?php

return [
    // Candidate projection only. No live activation until review/write/privacy gates.
    'read_enabled' => env('RMARCHIV_RESOURCE_METADATA_READ_ENABLED', false),
];
