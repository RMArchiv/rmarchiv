<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Bounded, private, atomically replaced receipt of the scheduled invocation. */
final class StagedRetentionReceipt
{
    private const NAME = 'last-run.json';
    private const MAX_BYTES = 4096;
    private const COUNTS = ['files','bytes','unknown','linked','protected','candidates','candidate_bytes','removed','errors','entries_scanned'];

    public function write(array $stats): void
    {
        $disk = Storage::disk('staged_retention_receipts');
        $root = rtrim($disk->path(''), DIRECTORY_SEPARATOR);
        if ((!is_dir($root) && !@mkdir($root,0700,true) && !is_dir($root))
            || realpath($root)!==$root || is_link($root)) throw new RuntimeException('Receipt directory unavailable.');
        $receipt = ['scheduled'=>true,'finished_at_utc'=>now('UTC')->format('Y-m-d\TH:i:s\Z'),
            'retention_days'=>30,'inventory_complete'=>($stats['inventory_complete']??false)===true];
        foreach (self::COUNTS as $key) {
            if (isset($stats[$key]) && is_int($stats[$key]) && $stats[$key]>=0) $receipt[$key]=$stats[$key];
        }
        $receipt['success']=$receipt['inventory_complete'] && ($receipt['errors']??1)===0;
        $data = json_encode($receipt, JSON_THROW_ON_ERROR);
        $target = $root.'/'.self::NAME;
        $existing = @lstat($target);
        if ($existing!==false && (!$this->regular($existing) || realpath($target)!==$target)) throw new RuntimeException('Unsafe receipt target.');
        $temporary = @tempnam($root,'.receipt-');
        if ($temporary===false) throw new RuntimeException('Receipt temporary file unavailable.');
        try {
            if (dirname($temporary)!==$root || !@chmod($temporary,0600)
                || file_put_contents($temporary,$data,LOCK_EX)!==strlen($data)
                || !@rename($temporary,$target)) throw new RuntimeException('Receipt write failed.');
        } finally {
            if (is_file($temporary)) @unlink($temporary);
        }
    }

    private function regular(array $stat): bool
    {
        return ($stat['mode'] & 0170000)===0100000 && $stat['nlink']===1;
    }

    public function read(): ?array
    {
        $root = rtrim(Storage::disk('staged_retention_receipts')->path(''), DIRECTORY_SEPARATOR);
        if (!file_exists($root) && !is_link($root)) return null;
        if (realpath($root)!==$root || is_link($root) || !is_dir($root)) throw new RuntimeException('Unsafe receipt directory.');
        $path=$root.'/'.self::NAME;
        clearstatcache(true,$path);
        $stat=@lstat($path);
        if ($stat===false) return null;
        if (!$this->regular($stat) || realpath($path)!==$path || $stat['size']>self::MAX_BYTES) throw new RuntimeException('Invalid receipt.');
        $data=@file_get_contents($path,false,null,0,self::MAX_BYTES+1);
        if (!is_string($data) || strlen($data)>self::MAX_BYTES) throw new RuntimeException('Invalid receipt.');
        $receipt=json_decode($data,true,512,JSON_THROW_ON_ERROR);
        $required=['scheduled','finished_at_utc','retention_days','inventory_complete','errors','removed','success'];
        if (!is_array($receipt) || array_diff($required,array_keys($receipt))
            || array_diff(array_keys($receipt),[...$required,...self::COUNTS])
            || $receipt['scheduled']!==true || $receipt['retention_days']!==30
            || !is_string($receipt['finished_at_utc']) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/D',$receipt['finished_at_utc'])
            || !is_bool($receipt['inventory_complete']) || !is_bool($receipt['success'])) throw new RuntimeException('Invalid receipt schema.');
        foreach (self::COUNTS as $key) {
            if (array_key_exists($key,$receipt) && (!is_int($receipt[$key]) || $receipt[$key]<0)) throw new RuntimeException('Invalid receipt count.');
        }
        if ($receipt['success']!==($receipt['inventory_complete'] && $receipt['errors']===0)) throw new RuntimeException('Invalid receipt status.');
        return $receipt;
    }
}
