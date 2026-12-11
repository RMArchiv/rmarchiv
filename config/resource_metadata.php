<?php

return [
    // Candidate projection only. No live activation until review/write/privacy gates.
    'write_enabled' => env('RMARCHIV_RESOURCE_METADATA_WRITE_ENABLED', false),
    'read_enabled' => env('RMARCHIV_RESOURCE_METADATA_READ_ENABLED', false),
];
