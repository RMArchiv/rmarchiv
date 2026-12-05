<?php
declare(strict_types=1);

// Internal CLI worker: read only, no application bootstrap or database connection.
if (PHP_SAPI!=='cli' || $argc!==6) exit(2);
[, $path,$name,$expected,$parentArg,$timeoutArg]=$argv;
if (!ctype_digit($parentArg) || !ctype_digit($timeoutArg) || (int)$parentArg<=1 || (int)$timeoutArg<1 || (int)$timeoutArg>180) exit(2);
$parent=(int)$parentArg;
$timeout=(int)$timeoutArg;
$fail=static function(string $state): never {
    echo json_encode(['status'=>$state],JSON_THROW_ON_ERROR);
    exit(0);
};
$fingerprint=static fn(array $s): string => hash('sha256',serialize([$name,$s['dev'],$s['ino'],$s['size'],$s['mtime'],$s['ctime']]));
// Linux CLI contract: a separate watchdog monitors both the supervisor and deadline,
// including while the reader is stopped or blocked. Fail closed without required extensions.
if (!function_exists('pcntl_fork') || !function_exists('posix_getppid') || !function_exists('posix_kill')) exit(2);
if (posix_getppid()!==$parent) exit(125);
$reader=getmypid();
$deadline=hrtime(true)+$timeout*1000000000;
$watchdog=pcntl_fork();
if ($watchdog<0) exit(2);
if ($watchdog===0) {
    // Close inherited output pipes so this process cannot keep the supervisor waiting.
    fclose(STDIN); fclose(STDOUT); fclose(STDERR);
    while (posix_getppid()===$reader) {
        $state=@file_get_contents('/proc/'.$reader.'/status');
        if (!is_string($state) || !preg_match('/^PPid:\\s*'. $parent .'\\s*$/m',$state) || hrtime(true)>=$deadline) {
            posix_kill($reader,SIGKILL);
            break;
        }
        usleep(50000);
    }
    exit(0);
}
register_shutdown_function(static function() use ($watchdog): void {
    posix_kill($watchdog,SIGTERM);
    pcntl_waitpid($watchdog,$status);
});
pcntl_async_signals(true);
pcntl_signal(SIGALRM,static fn()=>exit(124));
pcntl_alarm($timeout);
$handle=@fopen($path,'rb');
if (!$handle) $fail('unreadable');
try {
    $stat=fstat($handle);
    if (!$stat || ($stat['mode'] & 0170000)!==0100000 || $fingerprint($stat)!==$expected) $fail('changed');
    if ($stat['size']<=0) $fail('unreadable');
    if ($stat['size']>2147483648) $fail('limit');
    $hash=hash_init('sha256');
    $read=0;
    // Read no more than the originally validated size, even if a file grows.
    while ($read < $stat['size'] && !feof($handle)) {
        $chunk=@fread($handle,min(1048576,$stat['size']-$read));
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
