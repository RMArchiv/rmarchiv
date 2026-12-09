<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\News;
use App\Models\User;
use App\Support\MediaVisibility;
use Cmgmyr\Messenger\Models\Message;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Independent, private, immutable policy registry. A database restore cannot
 * silently remove bindings and a missing/deleted parent never becomes public.
 */
final class HistoricalMediaBindings
{
    private const MAX_BYTES=4194304;
    private const MAX_BINDINGS=10000;
    private const FILE='bindings.json';

    public static function isolatedTest(): bool
    {
        return app()->environment('testing') && getenv('RMARCHIV_TEST_ISOLATED')==='1'
            && config('database.default')==='mysql'
            && config('database.connections.mysql.database')==='rmarchiv_test'
            && in_array(config('database.connections.mysql.host'),['127.0.0.1','rmarchiv-test-db'],true);
    }

    private function root(): string
    {
        return rtrim((string)config('filesystems.disks.historical_media_policy.root'),DIRECTORY_SEPARATOR);
    }

    private function validRoot(string $root): bool
    {
        clearstatcache(true,$root);
        $stat=@lstat($root);
        return is_array($stat) && ($stat['mode']&0170000)===0040000
            && ($stat['mode']&0777)===0700 && realpath($root)===$root;
    }

    private function validate(array $document): array
    {
        if (array_keys($document)!==['version','bindings'] || $document['version']!==1
            || !is_array($document['bindings']) || count($document['bindings'])>self::MAX_BINDINGS) {
            throw new RuntimeException('Invalid historical media registry.');
        }
        $copies=0;
        foreach ($document['bindings'] as $key=>$binding) {
            if (!is_string($key) || !preg_match('/\A[0-9a-f]{64}\z/',$key)
                || !is_array($binding)
                || !in_array($binding['kind']??null,['message','news','message_copy'],true)
                || array_keys($binding)!==(($binding['kind']==='message_copy')
                    ? ['kind','context_id','identity','source_key','mime','bytes'] : ['kind','context_id','identity'])
                || !is_int($binding['context_id']) || $binding['context_id']<1
                || !is_string($binding['identity']) || !preg_match('/\A[0-9a-f]{64}\z/',$binding['identity'])) {
                throw new RuntimeException('Invalid historical media registry.');
            }
            if ($binding['kind']==='message_copy') {
                HistoricalMessageCopy::validate($key,$binding);
                if (++$copies>1 || isset($document['bindings'][$binding['source_key']])) {
                    throw new RuntimeException('Invalid historical media copy registry.');
                }
            }
        }
        return $document['bindings'];
    }

    /** Never emit the registry or its keys to user-facing output. */
    public function read(bool $requireRegistry = false): array
    {
        $root=$this->root();
        $path=$root.DIRECTORY_SEPARATOR.self::FILE;
        clearstatcache(true,$path);
        $stat=@lstat($path);
        if ($stat===false && !$requireRegistry && self::isolatedTest() && !config('historical_media.require_registry',false)
            && !is_link($root) && !is_link($path)) {
            return []; // Empty disposable CI baseline, not a DEV/PROD fallback.
        }
        if (!$this->validRoot($root) || !is_array($stat)
            || ($stat['mode']&0170000)!==0100000 || ($stat['mode']&0777)!==0600
            || $stat['nlink']!==1 || $stat['size']<1 || $stat['size']>self::MAX_BYTES
            || realpath($path)!==$path) {
            throw new RuntimeException('Historical media registry unavailable.');
        }
        $handle=@fopen($path,'rb');
        if ($handle===false) throw new RuntimeException('Historical media registry unavailable.');
        try {
            $opened=fstat($handle);
            if (!$opened || $opened['dev']!==$stat['dev'] || $opened['ino']!==$stat['ino']) {
                throw new RuntimeException('Historical media registry changed.');
            }
            $data=stream_get_contents($handle,self::MAX_BYTES+1);
            $after=fstat($handle);
            clearstatcache(true,$path);
            $current=@lstat($path);
            if ($data===false || strlen($data)!==$stat['size'] || !$after || !$current
                || $after['size']!==$stat['size'] || $after['mtime']!==$stat['mtime']
                || $after['ctime']!==$stat['ctime'] || $current['ino']!==$stat['ino']
                || $current['dev']!==$stat['dev'] || $current['nlink']!==1) {
                throw new RuntimeException('Historical media registry changed.');
            }
            return $this->validate(json_decode($data,true,16,JSON_THROW_ON_ERROR));
        } finally {
            fclose($handle);
        }
    }

    /** Canonical bytes of a real, validated registry, never the CI fallback. */
    public function snapshot(): string
    {
        $bindings=$this->read(true);
        ksort($bindings,SORT_STRING);
        return json_encode(['version'=>1,'bindings'=>$bindings],JSON_THROW_ON_ERROR);
    }

    /** Validate a bounded canonical backup sidecar without touching the live registry. */
    public function decodeSnapshot(#[\SensitiveParameter] string $bytes): array
    {
        if (strlen($bytes)<1 || strlen($bytes)>self::MAX_BYTES) {
            throw new RuntimeException('Invalid historical media registry snapshot.');
        }
        $bindings=$this->validate(json_decode($bytes,true,16,JSON_THROW_ON_ERROR));
        ksort($bindings,SORT_STRING);
        if (!hash_equals(json_encode(['version'=>1,'bindings'=>$bindings],JSON_THROW_ON_ERROR),$bytes)) {
            throw new RuntimeException('Noncanonical historical media registry snapshot.');
        }
        return $bindings;
    }

    /** One-shot publication. Never replace or remove an existing registry. */
    public function publish(array $bindings): bool
    {
        ksort($bindings,SORT_STRING);
        $document=['version'=>1,'bindings'=>$bindings];
        $this->validate($document);
        $data=json_encode($document,JSON_THROW_ON_ERROR);
        if (strlen($data)>self::MAX_BYTES) throw new RuntimeException('Historical media registry exceeds budget.');
        $root=$this->root();
        if (!is_dir($root) && !@mkdir($root,0700,true)) {
            throw new RuntimeException('Historical media registry unavailable.');
        }
        if (!$this->validRoot($root)) throw new RuntimeException('Historical media registry unavailable.');
        $path=$root.DIRECTORY_SEPARATOR.self::FILE;
        if (file_exists($path) || is_link($path)) {
            if ($this->read()===$bindings) return false;
            throw new RuntimeException('Existing historical media registry must be retained.');
        }
        $scratch=$root.DIRECTORY_SEPARATOR.'.new-'.bin2hex(random_bytes(16));
        $previous=umask(0077);
        $handle=false;
        try {
            $handle=@fopen($scratch,'x+b');
            if ($handle===false || fwrite($handle,$data)!==strlen($data)
                || !fflush($handle) || !fsync($handle)) {
                throw new RuntimeException('Historical media registry write failed.');
            }
            fclose($handle);
            $handle=false;
            // Atomic create without replacing an earlier approved binding.
            if (!@link($scratch,$path)) {
                throw new RuntimeException('Historical media registry publication refused.');
            }
        } finally {
            if (is_resource($handle)) fclose($handle);
            if (is_file($scratch)) @unlink($scratch);
            umask($previous);
        }
        if ($this->read()!==$bindings) throw new RuntimeException('Historical media registry verification failed.');
        return true;
    }

    /**
     * Explicit single-case owner-approved extension. Existing bindings remain
     * byte-for-byte identical. The initial publication/recovery API still
     * never replaces an existing register. Only the private manifest changes.
     */
    public function addMessageCopy(string $key, #[\SensitiveParameter] array $binding): bool
    {
        if (($binding['kind']??null)!=='message_copy') throw new RuntimeException('Invalid message copy.');
        HistoricalMessageCopy::validate($key,$binding);
        $root=$this->root();
        if (!$this->validRoot($root)) throw new RuntimeException('Historical media registry unavailable.');
        $lock=$root.'/.extension-lock';
        if (!@mkdir($lock,0700)) throw new RuntimeException('Historical media registry extension busy.');
        $scratch=null;
        $handle=false;
        $previous=umask(0077);
        try {
            $before=$this->read(true);
            if (isset($before[$binding['source_key']])) throw new RuntimeException('Public source is already bound.');
            if (isset($before[$key])) {
                if ($before[$key]!==$binding) throw new RuntimeException('Existing message copy must be retained.');
                return false;
            }
            // This authorization covers precisely one mixed case, not a bulk copy facility.
            foreach ($before as $existing) {
                if ($existing['kind']==='message_copy') throw new RuntimeException('Additional message copy refused.');
            }
            $after=$before+[$key=>$binding];
            ksort($after,SORT_STRING);
            $document=['version'=>1,'bindings'=>$after];
            $this->validate($document);
            $data=json_encode($document,JSON_THROW_ON_ERROR);
            if (strlen($data)>self::MAX_BYTES) throw new RuntimeException('Historical media registry exceeds budget.');
            $scratch=$root.'/.new-'.bin2hex(random_bytes(16));
            $handle=@fopen($scratch,'x+b');
            if ($handle===false || fwrite($handle,$data)!==strlen($data) || !fflush($handle) || !fsync($handle)) {
                throw new RuntimeException('Historical media registry write failed.');
            }
            fclose($handle);
            $handle=false;
            if ($this->read(true)!==$before || !@rename($scratch,$root.'/'.self::FILE)) {
                throw new RuntimeException('Historical media registry extension refused.');
            }
            $scratch=null;
            if ($this->read(true)!==$after) throw new RuntimeException('Historical media registry verification failed.');
            return true;
        } finally {
            if (is_resource($handle)) fclose($handle);
            if ($scratch!==null && is_file($scratch)) @unlink($scratch);
            umask($previous);
            @rmdir($lock);
        }
    }

    public function readable(string $filename,?User $viewer): bool
    {
        $binding=$this->read()[hash('sha256',$filename)]??null;
        if ($binding===null) return true;
        if ($binding['kind']==='message_copy' || $viewer?->isBanned()) return false;
        if ($binding['kind']==='message') {
            if (!$viewer) return false;
            $message=Message::find($binding['context_id']);
            $thread=$message?->thread;
            return $message!==null && $message->deleted_at===null && $thread!==null && $thread->deleted_at===null
                && hash_equals($binding['identity'],HistoricalMediaReview::identity($message,'message'))
                && HistoricalMediaReview::localReference($filename,[$message->body])
                && Gate::forUser($viewer)->allows('view',$thread);
        }
        $news=News::find($binding['context_id']);
        return $news!==null && $news->deleted_at===null
            && hash_equals($binding['identity'],HistoricalMediaReview::identity($news,'news'))
            && HistoricalMediaReview::localReference($filename,[$news->news_md,$news->news_html])
            && MediaVisibility::content($news,$viewer,false);
    }
}
