<?php

return [
    // Enable only after verifying the header-bound resource transport at every ingress layer.
    'mv_runtime_enabled' => env('MV_RUNTIME_ENABLED', false),
    // Operator attestation only after testing every ingress/logging layer.
    // This is a separate fail-closed prerequisite, not a proof of safe logging.
    'mv_runtime_ingress_verified' => env('MV_RUNTIME_INGRESS_VERIFIED', false),
    // Explicit, short-lived, read-only DEV QA launch; never general activation.
    'mv_dev_qa_probe_file' => env('MV_DEV_QA_PROBE_FILE', null),
    'mv_dev_qa_probe_until' => env('MV_DEV_QA_PROBE_UNTIL', null),
];
