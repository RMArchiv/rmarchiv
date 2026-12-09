<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GamesFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ArchiveFixity
{
    public const MAX_BYTES=2147483648;
    public const MAX_SECONDS=180;

    public static function timeoutForBytes(int $bytes): int
    {
        return min(self::MAX_SECONDS, max(20, 10 + (int)ceil($bytes / (16 * 1024 * 1024))));
    }

    /** Orphan cleanup requires a Linux init that reaps adopted children. */
    public static function workerEnvironmentReady(): bool
    {
        return PHP_SAPI==='cli' && getmypid()>1 && function_exists('pcntl_fork')
            && function_exists('posix_getppid') && function_exists('posix_kill')
            && in_array(trim((string)@file_get_contents('/proc/1/comm')), ['systemd','init','tini','docker-init','dumb-init'],true);
    }

    public function __construct(private ArchiveDownload $archive)
    {
    }

    /** Explicit single-file receipt. Never extracts, modifies or executes archive bytes. */
    public function check(int $fileId,string $requestKey): array
    {
        abort_unless(config('preservation.fixity_enabled')===true,404);
        abort_unless(self::workerEnvironmentReady(),503);
        abort_unless($fileId>0 && $fileId<=4294967295 && preg_match('/\\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\\z/',$requestKey),422);
        // Serialize explicit checks per file. No web caller or automatic scheduler.
        return DB::transaction(function () use ($fileId,$requestKey) {
            $file=GamesFile::withTrashed()->lockForUpdate()->findOrFail($fileId);
            $receipts=DB::table('archive_file_checks')->where('gamefile_id',$fileId);
            $prior=(clone $receipts)->where('request_key',$requestKey)->first();
            if ($prior) return $this->result($prior);
            $sample=$this->observe($file);
            if ($sample['status']==='reference') {
                $reference=(clone $receipts)->where('status','reference')->orderBy('id')->first();
                if ($reference) {
                    $sample['status']=hash_equals($reference->sha256,$sample['sha256'])
                        && (int)$reference->byte_size===$sample['byte_size']?'matched':'mismatch';
                }
            }
            $id=DB::table('archive_file_checks')->insertGetId(array_merge($sample,[
                'gamefile_id'=>$fileId,'request_key'=>$requestKey,'checked_at'=>now(),
            ]));
            return $this->result(DB::table('archive_file_checks')->where('id',$id)->first());
        });
    }

    private function result(object $row): array
    {
        return ['id'=>(int)$row->id,'status'=>$row->status,'checked_at'=>$row->checked_at];
    }

    private function fingerprint(string $name,array $stat): string
    {
        return hash('sha256',serialize([$name,$stat['dev'],$stat['ino'],$stat['size'],$stat['mtime'],$stat['ctime']]));
    }

    /** Compare a recorded stat fingerprint without exposing the private hash. */
    public function snapshotMatches(GamesFile $file,string $snapshot): bool
    {
        return $snapshot!=='' && $this->snapshot($file)===$snapshot;
    }

    /** Internal canonical filesystem identity, not a byte-level fixity receipt. */
    public function snapshot(GamesFile $file): ?string
    {
        try {
            clearstatcache(true);
            $path=$this->archive->path($file->filename,'games');
            $stat=@stat($path);
            return is_array($stat) && ($stat['mode'] & 0170000)===0100000
                ? $this->fingerprint($file->filename,$stat):null;
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode()===404) return null;
            throw $e;
        }
    }

    private function observe(GamesFile $file): array
    {
        $failure=fn($state)=>['status'=>$state,'sha256'=>null,'byte_size'=>null,'snapshot'=>null];
        $before=$this->snapshot($file);
        if ($before===null) return $failure('missing');
        try {
            $path=$this->archive->path($file->filename,'games');
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode()===404) return $failure('changed');
            throw $e;
        }
        $size=@filesize($path);
        if ($size===false || $size<=0) return $failure('unreadable');
        if ($size>self::MAX_BYTES) return $failure('limit');
        $timeout=self::timeoutForBytes($size);
        $worker=new \Symfony\Component\Process\Process([PHP_BINARY,base_path('scripts/fixity-read.php'),$path,$file->filename,$before,(string)getmypid(),(string)$timeout]);
        $worker->setTimeout($timeout+2);
        try {
            $worker->run();
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException|\Symfony\Component\Process\Exception\ProcessSignaledException $e) {
            return $failure('limit');
        }
        if ($worker->getExitCode()===124 || ($worker->hasBeenSignaled() && $worker->getTermSignal()===9)) return $failure('limit');
        if (!$worker->isSuccessful()) return $failure('unreadable');
        $sample=json_decode($worker->getOutput(),true);
        if (!is_array($sample)) return $failure('unreadable');
        if (($sample['status']??null)!=='reference') {
            return $failure(in_array($sample['status']??null,['limit','changed','unreadable'],true)?$sample['status']:'unreadable');
        }
        if (!is_string($sample['sha256']??null) || !preg_match('/\\A[0-9a-f]{64}\\z/',$sample['sha256'])
            || !is_int($sample['byte_size']??null) || $sample['byte_size']<=0 || $sample['byte_size']>self::MAX_BYTES
            || $this->snapshot($file)!==$before) return $failure('changed');
        return ['status'=>'reference','sha256'=>$sample['sha256'],'byte_size'=>$sample['byte_size'],'snapshot'=>$before];
    }

    /** Latest recorded observation, not a live cryptographic verification. */
    public function assessments($files): array
    {
        if ($files->isEmpty()) return [];
        $latest=DB::table('archive_file_checks')->whereIn('gamefile_id',$files->pluck('id'))
            ->groupBy('gamefile_id')->selectRaw('MAX(id) AS id');
        $rows=DB::table('archive_file_checks')->whereIn('id',$latest)->get()->keyBy('gamefile_id');
        $result=[];
        foreach ($files as $file) {
            $row=$rows->get($file->id);
            $state=$row->status??'unknown';
            if ($row && in_array($state,['reference','matched','mismatch'],true)
                && $this->snapshot($file)!==$row->snapshot) $state='stale';
            $result[]=['file_id'=>$file->id,'state'=>$state,'checked_at'=>$row->checked_at??null];
        }
        return $result;
    }
}
