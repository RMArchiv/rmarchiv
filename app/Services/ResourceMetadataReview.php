<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\HistoricalGameLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Candidate staff workflow, callable only against the isolated test database. */
final class ResourceMetadataReview
{
    private function guard(): void
    {
        abort_unless(config('resource_metadata.write_enabled') === true
            && HistoricalMediaBindings::isolatedTest()
            && DB::connection()->getDatabaseName()==='rmarchiv_test'
            && DB::connection()->getConfig('username')==='rmarchiv_test'
            && in_array(DB::connection()->getConfig('host'),['127.0.0.1','rmarchiv-test-db'],true),403);
        abort_unless(app(ResourceMetadataActorPrivacy::class)->available(DB::connection()),409);
    }

    private function actor(User $actor): int
    {
        $fresh = User::query()->lockForUpdate()->find($actor->id);
        abort_unless($fresh && !$fresh->isBanned(),403);
        // Read role membership directly, rather than relying on stale role cache.
        abort_unless(DB::table('user_role_user')->join('user_roles','user_roles.id','=','user_role_user.role_id')
            ->where('user_role_user.user_id',$fresh->id)->where('user_role_user.user_type',User::class)
            ->whereIn('user_roles.name',['admin','owner'])->exists(),403);
        return (int)$fresh->id;
    }

    private function transaction(User $actor,int $resource,callable $action): mixed
    {
        $this->guard();
        return DB::transaction(function () use ($actor,$resource,$action) {
            $id=$this->actor($actor);
            abort_unless(DB::table('resources')->where('id',$resource)->lockForUpdate()->first(['id']),404);
            return $action($id);
        },3);
    }

    private function text(mixed $value,int $max,bool $multiline=false): string
    {
        abort_unless(is_string($value) && mb_check_encoding($value,'UTF-8'),422);
        // Current legacy DB charset may be utf8mb3. Reject non-BMP and invisible controls.
        $pattern=$multiline ? '/[^\P{C}\t\r\n]|[\x{10000}-\x{10ffff}]/u' : '/\p{C}|[\x{10000}-\x{10ffff}]/u';
        abort_unless(preg_match($pattern,$value)===0,422);
        $value=trim($value);
        abort_unless($value!=='' && mb_strlen($value)<=$max,422);
        return $value;
    }

    private function input(array $input): array
    {
        $rules=[
            'kind'=>['required','in:maker,creator,license,tool_version,tool_compatibility'],
            'maker_id'=>['nullable','integer','min:1','max:4294967295'],
            'label'=>['nullable','string','max:255'],
            'source_label'=>['required','string','max:255'],
            'source_url'=>['nullable','string','max:2048'],
            'evidence'=>['required','string','max:4000'],
        ];
        abort_if(array_diff(array_keys($input),array_keys($rules)),422);
        $v=Validator::make($input,$rules);
        abort_if($v->fails(),422);
        $data=$v->validated();
        $maker=$data['maker_id']??null;
        $label=$data['label']??null;
        abort_unless($data['kind']==='maker' ? $maker!==null && $label===null : $maker===null && $label!==null,422);
        $url=$data['source_url']??null;
        if ($url!==null) {
            $url=HistoricalGameLinks::httpUrl($this->text($url,2048));
            abort_unless($url!==null,422);
        }
        return [
            'kind'=>$data['kind'],'maker_id'=>$maker===null?null:(int)$maker,
            'label'=>$label===null?null:$this->text($label,255),
            'source_label'=>$this->text($data['source_label'],255),
            'source_url'=>$url,'evidence'=>$this->text($data['evidence'],4000,true),
        ];
    }

    private function scope(int $resource,string $kind,int $code): void
    {
        if (in_array($kind,['tool_version','tool_compatibility'],true)) {
            abort_unless(DB::table('resources')->where('id',$resource)->lockForUpdate()->first(['type'])?->type==='tools',$code);
        }
    }

    private function activeMaker(?int $maker,int $code): void
    {
        if ($maker!==null) abort_unless(DB::table('makers')->where('id',$maker)->whereNull('deleted_at')->lockForUpdate()->first(['id']),$code);
    }

    private function current(int $resource,int $claim,int $revision): object
    {
        $row=DB::table('resource_metadata_claims')->where('resource_id',$resource)->where('id',$claim)->lockForUpdate()->first();
        abort_unless($row,404);
        abort_unless($revision>=1 && $revision<PHP_INT_MAX && (int)$row->revision===$revision && $row->withdrawn_at===null
            && in_array($row->status,['pending','accepted','rejected'],true),409);
        return $row;
    }

    private function change(object $row,array $values): void
    {
        abort_unless(DB::table('resource_metadata_claims')->where('id',$row->id)->where('revision',$row->revision)
            ->update($values+['revision'=>(int)$row->revision+1,'updated_at'=>now()])===1,409);
    }

    private function insert(int $actor,int $resource,array $data,?int $previous=null): int
    {
        return DB::table('resource_metadata_claims')->insertGetId($data+[
            'resource_id'=>$resource,'recorded_by'=>$actor,'supersedes_id'=>$previous,
            'status'=>'pending','revision'=>1,'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function submit(User $actor,int $resource,array $input): int
    {
        return $this->transaction($actor,$resource,function (int $id) use ($resource,$input) {
            $data=$this->input($input);
            $this->scope($resource,$data['kind'],422);
            $this->activeMaker($data['maker_id'],422);
            return $this->insert($id,$resource,$data);
        });
    }

    public function review(User $actor,int $resource,int $claim,int $revision,bool $accept): void
    {
        $this->transaction($actor,$resource,function (int $id) use ($resource,$claim,$revision,$accept) {
            $row=$this->current($resource,$claim,$revision);
            abort_unless($row->status==='pending',409);
            abort_unless($row->recorded_by!==null && (int)$row->recorded_by!==$id,403);
            if ($accept) $this->scope($resource,$row->kind,409);
            if ($accept && $row->kind==='maker') {
                abort_unless($row->maker_id!==null,409);
                $this->activeMaker((int)$row->maker_id,409);
            }
            $this->change($row,['status'=>$accept?'accepted':'rejected','reviewed_by'=>$id,'reviewed_at'=>now()]);
        });
    }

    public function publish(User $actor,int $resource,int $claim,int $revision): void
    {
        $this->transaction($actor,$resource,function (int $id) use ($resource,$claim,$revision) {
            $row=$this->current($resource,$claim,$revision);
            abort_unless($row->status==='accepted' && $row->published_at===null && $row->publication_verified_at===null && $row->reviewed_at!==null
                && $row->reviewed_at<=now()->toDateTimeString(),409);
            abort_unless($row->recorded_by!==null && $row->reviewed_by!==null
                && (int)$row->recorded_by!==(int)$row->reviewed_by && (int)$row->recorded_by!==$id,403);
            $this->scope($resource,$row->kind,409);
            if ($row->kind==='maker') {
                abort_unless($row->maker_id!==null,409);
                $this->activeMaker((int)$row->maker_id,409);
            } else {
                // A conflicting scalar claim cannot become public until resolved.
                $existing=DB::table('resource_metadata_claims')->where('resource_id',$resource)
                    ->where('kind',$row->kind)->where('status','accepted')->whereNotNull('published_at')
                    ->whereNull('withdrawn_at')->where('id','!=',$claim)->lockForUpdate()->pluck('label');
                abort_if($existing->contains(fn($label)=>$label!==$row->label),409);
            }
            // Revalidate stored evidence rather than treating an old accepted row as proof.
            try {
                $this->input(array_intersect_key((array)$row,array_flip(['kind','maker_id','label','source_label','source_url','evidence'])));
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                if ($error->getStatusCode()!==422) throw $error;
                abort(409);
            }
            $stamp=now();
            $this->change($row,['published_by'=>$id,'published_at'=>$stamp,'publication_verified_at'=>$stamp]);
        });
    }

    private function withdrawRow(object $row,int $id,string $reason): void
    {
        $this->change($row,['status'=>'withdrawn','withdrawn_from_status'=>$row->status,
            'withdrawn_by'=>$id,'withdrawn_at'=>now(),'withdrawal_reason'=>$reason]);
    }

    public function withdraw(User $actor,int $resource,int $claim,int $revision,string $reason): void
    {
        $this->transaction($actor,$resource,function (int $id) use ($resource,$claim,$revision,$reason) {
            $this->withdrawRow($this->current($resource,$claim,$revision),$id,$this->text($reason,500));
        });
    }

    public function correct(User $actor,int $resource,int $claim,int $revision,array $input,string $reason): int
    {
        return $this->transaction($actor,$resource,function (int $id) use ($resource,$claim,$revision,$input,$reason) {
            $row=$this->current($resource,$claim,$revision);
            $data=$this->input($input);
            abort_unless($data['kind']===$row->kind,422);
            $this->scope($resource,$data['kind'],422);
            $this->activeMaker($data['maker_id'],422);
            // Withdraw questionable public data immediately; corrected values start private.
            $this->withdrawRow($row,$id,$this->text($reason,500));
            return $this->insert($id,$resource,$data,$claim);
        });
    }
}
