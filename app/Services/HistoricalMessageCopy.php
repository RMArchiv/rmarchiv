<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Cmgmyr\Messenger\Models\Message;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Bounded, separately protected snapshot of the one owner-approved mixed image. */
final class HistoricalMessageCopy
{
    public const PREFIX='/storage/message-attachments/historical/';
    private const MAX_BYTES=2097152;
    private const TYPES=[IMAGETYPE_JPEG=>'image/jpeg',IMAGETYPE_PNG=>'image/png',
        IMAGETYPE_GIF=>'image/gif',IMAGETYPE_WEBP=>'image/webp'];

    private static function require(bool $valid): void
    {
        if (!$valid) throw new RuntimeException('Historical message copy refused.');
    }

    private static function key(string $identity,string $source): string
    {
        return hash('sha256','historical-message-copy-v1:'.$identity.':'.$source);
    }

    private static function mime(#[\SensitiveParameter] string $bytes): string
    {
        $info=@getimagesizefromstring($bytes);
        $mime=is_array($info)?(self::TYPES[$info[2]]??null):null;
        self::require($mime!==null && (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)===$mime);
        return $mime;
    }

    public static function validate(string $key,#[\SensitiveParameter] array $binding): void
    {
        self::require(is_string($binding['source_key']??null)
            && preg_match('/\A[0-9a-f]{64}\z/',$binding['source_key'])===1
            && is_string($binding['identity']??null)
            && hash_equals(self::key($binding['identity'],$binding['source_key']),$key)
            && is_string($binding['bytes']??null) && strlen($binding['bytes'])<=4*ceil(self::MAX_BYTES/3)
            && is_string($binding['mime']??null) && in_array($binding['mime'],self::TYPES,true));
        $bytes=base64_decode($binding['bytes'],true);
        self::require(is_string($bytes) && strlen($bytes)>0 && strlen($bytes)<=self::MAX_BYTES
            && hash_equals(base64_encode($bytes),$binding['bytes']) && self::mime($bytes)===$binding['mime']);
    }

    /** Read one canonical single-link file without modifying it or emitting its name. */
    private static function sourceBytes(string $name): string
    {
        self::require(HistoricalMediaReview::regularFile($name));
        $path=Storage::disk('local')->path('attachments/'.$name);
        $stat=@lstat($path);
        self::require(is_array($stat) && $stat['size']>0 && $stat['size']<=self::MAX_BYTES);
        $fp=@fopen($path,'rb');
        self::require(is_resource($fp));
        try {
            $before=fstat($fp);
            self::require(is_array($before) && $before['dev']===$stat['dev'] && $before['ino']===$stat['ino']);
            $bytes=stream_get_contents($fp,self::MAX_BYTES+1);
            $after=fstat($fp);
            clearstatcache(true,$path);
            $current=@lstat($path);
            self::require(is_string($bytes) && strlen($bytes)===$stat['size'] && is_array($after)
                && is_array($current) && $after['size']===$stat['size'] && $after['mtime']===$stat['mtime']
                && $after['ctime']===$stat['ctime'] && $current['dev']===$stat['dev']
                && $current['ino']===$stat['ino'] && $current['nlink']===1
                && HistoricalMediaReview::regularFile($name));
            return $bytes;
        } finally {fclose($fp);}
    }

    /** Preserve message DB bytes, including older restores, by projecting only its exact local reference. */
    public static function project(Message $message,#[\SensitiveParameter] array $bindings): string
    {
        $body=(string)$message->body;
        foreach ($bindings as $key=>$binding) {
            if ($binding['kind']!=='message_copy' || $binding['context_id']!==(int)$message->id
                || !hash_equals($binding['identity'],HistoricalMediaReview::identity($message,'message'))) continue;
            $name=self::sourceName($message,$binding);
            if ($name===null) continue;
            self::require(HistoricalMediaReview::localReference($name,[$body]));
            $pattern='~(^|[\s"\'<(])(?:(?:https?://|//)(?:www\.rmarchiv\.de|rmarchiv\.de|dev\.rmarchiv\.de))?/storage/attachments/'
                .preg_quote($name,'~').'(?=$|[\s"\'<>)\]?#])~i';
            $body=preg_replace_callback($pattern,static fn($m)=>$m[1].self::PREFIX.$key,$body,-1,$count);
            self::require(is_string($body) && $count>0
                && !in_array($name,HistoricalMediaInventory::candidates($body)['names'],true));
        }
        return $body;
    }

    private static function sourceName(Message $message,array $binding): ?string
    {
        foreach (HistoricalMediaInventory::candidates((string)$message->body)['names'] as $name) {
            if (hash_equals($binding['source_key'],hash('sha256',$name))) return $name;
        }
        return null;
    }

    public function plan(HistoricalMediaInventory $inventory,HistoricalMediaBindings $registry): array
    {
        $candidate=$inventory->mixedMessagePlan();
        $message=Message::findOrFail($candidate['message_id']);
        $name=$candidate['name'];
        $source=hash('sha256',$name);
        $identity=HistoricalMediaReview::identity($message,'message');
        $key=self::key($identity,$source);
        $bytes=self::sourceBytes($name);
        $binding=['kind'=>'message_copy','context_id'=>(int)$message->id,'identity'=>$identity,
            'source_key'=>$source,'mime'=>self::mime($bytes),'bytes'=>base64_encode($bytes)];
        self::validate($key,$binding);
        $current=$registry->read(true);
        self::require(!isset($current[$source]));
        if (isset($current[$key])) self::require($current[$key]===$binding);
        foreach ($current as $existingKey=>$existing) {
            self::require($existing['kind']!=='message_copy' || $existingKey===$key);
        }
        self::require(self::project($message,[$key=>$binding])!==(string)$message->body);
        return ['key'=>$key,'binding'=>$binding,'bytes'=>strlen($bytes),
            'plan_sha256'=>hash('sha256',json_encode([$key,$binding],JSON_THROW_ON_ERROR))];
    }

    /** Current participant and current original reference, not mere possession of an opaque URL. */
    public function forViewer(string $key,?User $viewer,HistoricalMediaBindings $registry): ?array
    {
        if (!$viewer || $viewer->isBanned() || !preg_match('/\A[0-9a-f]{64}\z/',$key)) return null;
        $binding=$registry->read()[$key]??null;
        if (!$binding || $binding['kind']!=='message_copy') return null;
        $message=Message::find($binding['context_id']);
        $thread=$message?->thread;
        if (!$message || $message->deleted_at!==null || !$thread || $thread->deleted_at!==null
            || !hash_equals($binding['identity'],HistoricalMediaReview::identity($message,'message'))
            || !Gate::forUser($viewer)->allows('view',$thread)) return null;
        $name=self::sourceName($message,$binding);
        if ($name===null || !HistoricalMediaReview::localReference($name,[$message->body])) return null;
        return ['mime'=>$binding['mime'],'bytes'=>base64_decode($binding['bytes'],true)];
    }
}
