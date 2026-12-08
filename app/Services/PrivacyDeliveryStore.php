<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * One outstanding grant per account, outside DB/session/storage backups.
 * This intentionally supports one web runtime with a private tmpfs only.
 * Never mount, copy or restore the grant directory from a backup.
 */
final class PrivacyDeliveryStore
{
    public const TTL = 1800;
    public const SESSION_SUBJECT = 'privacy_delivery_subject';
    private const PREFIX = 'rmarchiv-privacy-delivery-';

    public static function enabled(): bool
    {
        return config('privacy_delivery.enabled') === true && config('app.debug') === false;
    }

    private function dev(): bool
    {
        return !app()->environment('testing') && config('app.url')==='https://dev.rmarchiv.de'
            && \App\Support\InternalQaCommandEnvironment::refusal()===null;
    }

    public function operator(User $actor): User
    {
        abort_unless(self::enabled(),404);
        abort_unless((int)Auth::guard('web')->id()===(int)$actor->id,403);
        return $this->eligibleOperator((int)$actor->id);
    }

    private function eligibleOperator(int $id): User
    {
        $fresh=User::find($id);
        abort_unless($fresh instanceof User && !$fresh->isBanned() && $fresh->hasRole('owner'),403);
        if ($this->dev()) {
            abort_unless($fresh->name==='RMArchiv-QA',403);
        } elseif (app()->environment('testing')) {
            abort_unless(getenv('GITHUB_ACTIONS')==='true' && getenv('RMARCHIV_TEST_ISOLATED')==='1'
                && $fresh->name==='ci-privacy-delivery-owner' && $fresh->email===$fresh->name.'@example.invalid',403);
        } else {
            $id=config('privacy_delivery.operator_id');
            abort_unless(app()->environment('production') && config('app.url')==='https://rmarchiv.de'
                && is_numeric($id) && ctype_digit((string)$id) && (int)$id===(int)$fresh->id,403);
        }
        return $fresh;
    }

    private function subject(int $id): User
    {
        $actor=User::find($id);
        abort_unless($actor instanceof User && $actor->isBanned(),403);
        if ($this->dev() || app()->environment('testing')) {
            $prefix=$this->dev()?'RMArchiv-QA-TEST-privacy-':'ci-privacy-delivery-';
            abort_unless(str_starts_with($actor->name,$prefix)
                && (!$this->dev() || in_array($actor->name,['RMArchiv-QA-TEST-privacy-a-734','RMArchiv-QA-TEST-privacy-b-734'],true))
                && $actor->email===$actor->name.'@example.invalid',403);
        }
        return $actor;
    }

    private function directory(bool $create): string
    {
        // Require the real ephemeral mount, not a directory on persistent disk.
        $tmpfs=false;
        foreach (@file('/proc/self/mountinfo',FILE_IGNORE_NEW_LINES)?:[] as $line) {
            $parts=explode(' - ',$line,2);
            $fields=explode(' ',$parts[0]);
            if (($fields[4]??null)==='/dev/shm' && str_starts_with($parts[1]??'','tmpfs ')) $tmpfs=true;
        }
        if (!$tmpfs || !function_exists('posix_geteuid') || realpath('/dev/shm')!=='/dev/shm') {
            throw new RuntimeException('Private ephemeral grant store unavailable.');
        }
        $key=config('app.key');
        if (!is_string($key)||strlen($key)<32) throw new RuntimeException('Grant key unavailable.');
        $path='/dev/shm/'.self::PREFIX.hash('sha256',config('app.env')."\0".config('app.url')."\0".$key);
        if ($create && !file_exists($path)) @mkdir($path,0700);
        clearstatcache(true,$path);
        $stat=@lstat($path);
        if (!$create && !$stat) abort(403);
        if (!$stat || realpath($path)!==$path || ($stat['mode']&0177777)!==0040700
            || $stat['uid']!==posix_geteuid()) {
            throw new RuntimeException('Private ephemeral grant directory unavailable.');
        }
        return $path;
    }

    private function access(int $id,bool $create,callable $fn): mixed
    {
        abort_unless(self::enabled() && $id>0,403);
        $path=$this->directory($create).'/'.hash_hmac('sha256',(string)$id,config('app.key'));
        if (!$create && !is_file($path)) abort(403);
        $old=umask(0077);
        try {$fp=@fopen($path,$create?'c+b':'r+b');} finally {umask($old);}
        if (!is_resource($fp)) abort(403);
        try {
            $stat=fstat($fp);$named=@lstat($path);
            if (!$stat || !$named || ($stat['mode']&0177777)!==0100600
                || $stat['uid']!==posix_geteuid() || $stat['nlink']!==1
                || $named['ino']!==$stat['ino'] || $named['dev']!==$stat['dev']
                || realpath($path)!==$path || !flock($fp,LOCK_EX)) {
                throw new RuntimeException('Grant store lock unavailable.');
            }
            $raw=stream_get_contents($fp,4097);
            $row=null;
            if (is_string($raw) && $raw!=='' && strlen($raw)<=4096) {
                try {$row=json_decode($raw,true,8,JSON_THROW_ON_ERROR);} catch (\JsonException) {}
            }
            // Remove expired grant metadata on its next access, even if the
            // request is rejected. Keep only a non-authorizing state marker.
            if (is_array($row) && is_int($row['expires']??null) && $row['expires']<=now()->timestamp) {
                $row=['state'=>'expired'];
                $this->writeRecord($fp,$row);
            }
            // Callback returns replacement record and result. An invalid or
            // interrupted write never grants access (only fresh issuance can replace it).
            [$replacement,$result]=$fn(is_array($row)?$row:null);
            if ($replacement!==null) $this->writeRecord($fp,$replacement);
            return $result;
        } finally {fclose($fp);}
    }

    private function writeRecord($fp,array $row): void
    {
        $bytes=json_encode($row,JSON_THROW_ON_ERROR);
        if (!rewind($fp)||!ftruncate($fp,0)||fwrite($fp,$bytes)!==strlen($bytes)||!fflush($fp)||!fsync($fp)) {
            throw new RuntimeException('Grant state write failed.');
        }
    }

    private function identity(User $actor): string
    {
        $row=DB::table('users')->where('id',$actor->id)->first(['id','created_at']);
        abort_unless($row,403);
        return app(DatabaseErasureJournal::class)->identity($row);
    }

    private function journalHead(): string
    {
        $head=DB::table(DatabaseErasureJournal::TABLE)->orderByDesc('sequence')->value('digest');
        abort_unless(is_string($head)&&preg_match('/\A[a-f0-9]{64}\z/',$head),503);
        return $head;
    }

    public function issue(User $operator,int $id,string $case,string $method,bool $verified,string $verifiedName): array
    {
        $issuer=$this->operator($operator);
        abort_unless($verified && preg_match('/\A[a-zA-Z0-9-]{1,48}\z/',$case)
            && in_array($method,['known-contact','alternative-community'],true),422);
        $actor=$this->subject($id);
        abort_unless((int)$actor->id!==(int)$issuer->id && hash_equals($actor->name,$verifiedName),403);
        $code=bin2hex(random_bytes(32));
        $expires=now()->timestamp+self::TTL;
        // Keep an independent issuance identity through the claim. Two grants
        // for the same case in the same second must never compare equal.
        $row=['issuance'=>bin2hex(random_bytes(32)),'subject'=>$id,'identity'=>$this->identity($actor),'generation'=>app(PlaytimeGeneration::class)->current($actor),
            'journal'=>$this->journalHead(),'expires'=>$expires,'state'=>'issued','code'=>hash('sha256',$code),
            'session'=>null,'case'=>$case,'method'=>$method,'issuer'=>(int)$issuer->id,
            'issuer_identity'=>$this->identity($issuer)];
        $this->access($id,true,fn($previous)=>[$row,null]);
        return ['subject'=>$id,'code'=>$code,'expires'=>$expires];
    }

    public function revoke(User $operator,int $id): void
    {
        $this->operator($operator);
        $this->subject($id);
        $this->access($id,false,fn($row)=>[['state'=>'revoked'],null]);
    }

    private function valid(?array $row,int $id,string $state): User
    {
        abort_unless(is_array($row) && is_string($row['issuance']??null)
            && preg_match('/\A[a-f0-9]{64}\z/',$row['issuance']) && ($row['subject']??null)===$id && ($row['state']??null)===$state
            && is_int($row['expires']??null) && $row['expires']>now()->timestamp
            && $row['expires']<=now()->timestamp+self::TTL,403);
        abort_unless(is_int($row['issuer']??null) && is_string($row['issuer_identity']??null),403);
        $issuer=$this->eligibleOperator($row['issuer']);
        abort_unless(hash_equals($row['issuer_identity'],$this->identity($issuer)),403);
        $actor=$this->subject($id);
        abort_unless(is_string($row['identity']??null) && hash_equals($row['identity'],$this->identity($actor))
            && ($row['generation']??null)===app(PlaytimeGeneration::class)->current($actor)
            && is_string($row['journal']??null) && hash_equals($row['journal'],$this->journalHead()),403);
        return $actor;
    }

    public function login(int $id,#[\SensitiveParameter] string $code,string $session): void
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/',$code) && $session!=='',403);
        $this->access($id,false,function ($row) use ($id,$code,$session) {
            $this->valid($row,$id,'issued');
            abort_unless(is_string($row['code']??null)&&hash_equals($row['code'],hash('sha256',$code)),403);
            $row['state']='authenticated';$row['code']=null;$row['session']=hash('sha256',$session);
            return [$row,null];
        });
    }

    public function ready(int $id,string $session): void
    {
        $this->access($id,false,function ($row) use ($id,$session) {
            $this->valid($row,$id,'authenticated');
            abort_unless(is_string($row['session']??null)&&hash_equals($row['session'],hash('sha256',$session)),403);
            return [null,null];
        });
    }

    /** Consume before any export read. No failed transfer is automatically retried. */
    public function claim(int $id,string $session): array
    {
        return $this->access($id,false,function ($row) use ($id,$session) {
            $this->valid($row,$id,'authenticated');
            abort_unless(is_string($row['session']??null)&&hash_equals($row['session'],hash('sha256',$session)),403);
            $row['state']='claimed';$row['session']=null;
            return [$row,$row];
        });
    }

    public function finish(array $claim,int $id): bool
    {
        return $this->access($id,false,function ($current) use ($claim,$id) {
            if ($current!==$claim) return [null,false];
            // Final atomic release check, including expiry and revocation.
            try {$this->valid($current,$id,'claimed');} catch (\Throwable) {return [['state'=>'consumed'],false];}
            return [['state'=>'consumed'],true];
        });
    }

    public function checkClaim(array $row,int $id): User
    {
        return $this->access($id,false,function ($current) use ($row,$id) {
            abort_unless($current===$row,403);
            return [null,$this->valid($current,$id,'claimed')];
        });
    }
}
