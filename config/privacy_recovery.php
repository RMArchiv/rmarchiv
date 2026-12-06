<?php

declare(strict_types=1);

// Approved R1 policy for inventory assessment only. No scheduler, disk or
// cleanup strategy consumes this configuration. Existing backups stay intact.
return [
    'retention_days' => 30,
    'encryption_required' => true,
    'restricted_access_required' => true,
    'deletion_verification_required' => true,
    'activation_enabled' => false,
];
