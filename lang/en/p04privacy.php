<?php

return [
    'title' => 'All my library data',
    'scope' => 'Library, collections and their attachments, playtime, consent and stored saves. Your account and other contributions remain.',
    'export' => 'Export P04 data',
    'format' => 'The NDJSON file contains one record per line. Binary data is losslessly encoded as Base64; missing or unreadable attachments are identified. The export is not an atomic snapshot. Keep it private.',
    'backup' => 'Deletion affects active server data. Older backups, already downloaded copies and local browser saves may still exist. Restoration must respect deletions; immediate removal from every backup is not guaranteed.',
    'resource_favorites' => 'Where present, the export includes your private resource favorites with resource ID and saved date. P04 erasure also removes these favorites; the resources themselves remain.',
    'resource_collections' => 'Where present, the export also includes your private resource collections, names and memberships. P04 erasure removes these collections and memberships, not the resources themselves.',
    'lost_game_export' => 'Where present, the export also includes your own recovery hints and moderation actions attributed to you. Private sources and other people\'s hints are excluded. P04 erasure removes your hint text and attribution. Linked historical rows remain without text or attribution. Moderation actions are not yet covered; contact the operator for those.',
    'erase' => 'Delete all P04 data',
    'warning' => 'This also removes your public collections, their contents, your stored attachments and all server saves. Stop running players and close other editing windows first. Community playtime consent is revoked.',
    'retry' => 'On failure, database records may already be deleted while individual files still need cleanup. Reload this page and retry deletion. Contact the operator if errors persist.',
    'confirm' => 'I confirm permanent deletion of these data.',
    'erased' => 'P04 data has been removed from active storage.',
    'suspended' => 'For data access or deletion while suspended, contact the operator at webmaster@rmarchiv.de. Do not send passwords or saves by email.',
    'legacy' => 'Historic public files without verified ownership and contradictory bindings require operator review. They are not automatically attributed to an account.',
    'barrier' => 'Minimal replay-protection values and the withdrawal of consent remain to prevent old playtime requests from taking effect again.',
    'failed' => 'Deletion could not be fully confirmed. Check the current export and retry if needed. If errors persist, contact the operator.',
];
