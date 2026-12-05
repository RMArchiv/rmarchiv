<?php

return [
    // Independent opt-in; no live routes until the session contract is tested.
    'enabled' => env('RMARCHIV_PLAYTIME_ENABLED', false),
    // Separate opt-in: manual time does not implicitly enable automatic tracking.
    'sessions_http_enabled' => env('RMARCHIV_PLAYTIME_SESSIONS_HTTP_ENABLED', false),
    'easyrpg_tracking_enabled' => env('RMARCHIV_PLAYTIME_EASYRPG_ENABLED', false),
    'mv_tracking_enabled' => env('RMARCHIV_PLAYTIME_MV_ENABLED', false),
    // Expiration changes only state; never deletes confirmed time.
    'maintenance_enabled' => env('RMARCHIV_PLAYTIME_MAINTENANCE_ENABLED', false),
    // Consent, aggregation and publication are independently gated; B3 requires separate privacy approval.
    'community_consent_enabled' => env('RMARCHIV_PLAYTIME_COMMUNITY_CONSENT_ENABLED', false),
    'community_aggregation_enabled' => env('RMARCHIV_PLAYTIME_COMMUNITY_AGGREGATION_ENABLED', false),
    'community_public_enabled' => env('RMARCHIV_PLAYTIME_COMMUNITY_PUBLIC_ENABLED', false),
];
