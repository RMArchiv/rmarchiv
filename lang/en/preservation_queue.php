<?php

return [
    'title' => 'Internal archive review queue',
    'help' => 'Select games for the next evidence or file review.',
    'scope' => 'Only approved source evidence and stored check receipts are considered. A previous receipt does not establish current file integrity. No original files are read. Only normally visible games and unrestricted, non-withdrawn registered versions are considered.',
    'filter' => 'Review filter',
    'apply' => 'Apply filter',
    'sources' => 'No active approved source evidence',
    'unchecked' => 'At least one registered version without a check receipt',
    'not_matched' => 'At least one registered version with a latest receipt other than matched',
];
