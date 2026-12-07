<?php

return [
    // Enable only after verifying the header-bound resource transport at every ingress layer.
    'mv_runtime_enabled' => env('MV_RUNTIME_ENABLED', false),
    // Operator attestation only after testing every ingress/logging layer.
    // This is a separate fail-closed prerequisite, not a proof of safe logging.
    'mv_runtime_ingress_verified' => env('MV_RUNTIME_INGRESS_VERIFIED', false),
];
