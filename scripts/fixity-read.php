<?php
declare(strict_types=1);

// Internal CLI worker: read only, no application bootstrap or database connection.
if (PHP_SAPI!=='cli' || $argc!==4) exit(2);
[, $path,$name,$expected]=$argv;
$fail=static function(string $state): never {
    echo json_encode(['status'=>$state],JSON_THROW_ON_ERROR);
    exit(0);
};
$fingerprint=static fn(array $s): string => hash('sha256',serialize([$name,$s['dev'],$s['ino'],$s['size'],$s['mtime'],$s['ctime']]));
// Independent deadline also limits an orphan if the supervising process dies.
if (function_exists('pcntl_alarm')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGALRM,static fn()=>exit(124));
    pcntl_alarm(20);
}
$handle=@fopen($path,'rb');
if (!$handle) $fail('unreadable');
try {
    $stat=fstat($handle);
    if (!$stat || ($stat['mode'] & 0170000)!==0100000 || $fingerprint($stat)!==$expected) $fail('changed');
    if ($stat['size']<=0) $fail('unreadable');
    if ($stat['size']>2147483648) $fail('limit');
    $hash=hash_init('sha256');
    $read=0;
    while (!feof($handle)) {
        $chunk=@fread($handle,1048576);
        if ($chunk===false || ($chunk==='' && !feof($handle))) $fail('unreadable');
        $read+=strlen($chunk);
        if ($read>$stat['size']) $fail('changed');
        hash_update($hash,$chunk);
    }
    $after=fstat($handle);
    if (!$after || $read!==$stat['size'] || $fingerprint($after)!==$expected) $fail('changed');
    echo json_encode(['status'=>'reference','sha256'=>hash_final($hash),'byte_size'=>$read],JSON_THROW_ON_ERROR);
} finally {
    fclose($handle);
}
