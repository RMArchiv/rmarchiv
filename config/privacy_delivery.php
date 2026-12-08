<?php

declare(strict_types=1);

return [
    // Explicit DEV acceptance only. Production requires separate activation and
    // the exact operator account ID after the privacy gate and recovery checks.
    'enabled' => env('RMARCHIV_PRIVACY_DELIVERY_ENABLED',
        in_array(env('APP_ENV'), ['local','dev','development'], true) && env('APP_URL') === 'https://dev.rmarchiv.de'),
    'operator_id' => env('RMARCHIV_PRIVACY_DELIVERY_OPERATOR_ID'),
];
