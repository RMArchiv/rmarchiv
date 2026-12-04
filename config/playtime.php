<?php

return [
    // Independent opt-in; no live routes until the session contract is tested.
    'enabled' => env('RMARCHIV_PLAYTIME_ENABLED', false),
    // Separate opt-in: manual time does not implicitly enable automatic tracking.
    'sessions_http_enabled' => env('RMARCHIV_PLAYTIME_SESSIONS_HTTP_ENABLED', false),
];
