<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\ResourceFavoriteVisibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Private foundation only. Actor comes from trusted authentication context. */
final class ResourceFavorites
{
    private function isolated(): bool
    {
        return HistoricalMediaBindings::isolatedTest()
            && DB::connection()->getDatabaseName()==='rmarchiv_test'
            && DB::connection()->getConfig('username')==='rmarchiv_test'
            && in_array(DB::connection()->getConfig('host'),['127.0.0.1','rmarchiv-test-db'],true);
    }

    public function enabled(): bool
    {
        return config('resource_library.enabled')===true && $this->isolated();
    }

    public function enabledFor(?User $actor): bool
    {
        return $this->enabled() && app(ResourceLibraryQaAccess::class)->allows($actor);
    }

    private function guard(bool $enabled): void
    {
        abort_unless($this->isolated(),404);
        if ($enabled) abort_unless($this->enabled(),404);
        abort_unless(ResourceFavoriteSchema::available(DB::connection()),404);
    }

    public function requireEnabled(): void
    {
        $this->guard(true);
    }

    public function requireEnabledFor(User $actor): void
    {
        $this->guard(true);
        abort_unless(app(ResourceLibraryQaAccess::class)->allows($actor),404);
    }

    private function actor(User $actor,bool $enabled=true,bool $lock=false): User
    {
        $this->guard($enabled);
        $fresh=User::query()->when($lock,fn($q)=>$q->lockForUpdate())->findOrFail($actor->id);
        abort_if($fresh->isBanned(),403);
        abort_unless(app(ResourceLibraryQaAccess::class)->allows($fresh),404);
        return $fresh;
    }

    private function owned(User $actor): Builder
    {
        return DB::table('user_resource_favorites')->where('user_id',$actor->id);
    }

    private function validId(int $id): void
    {
        abort_unless($id>0 && $id<=4294967295,422);
    }

    /** Explicit desired state, not a toggle. Repeated add preserves the timestamp. */
    public function add(User $actor,int $resource,?int $generation=null): void
    {
        $this->validId($resource);
        $this->guard(true);
        DB::transaction(function() use($actor,$resource,$generation){
            $fresh=$this->actor($actor,true,true);
            if ($generation!==null) app(PlaytimeGeneration::class)->requireCurrent($fresh,$generation);
            // Only current canonical catalog identities; no file access is granted.
            $entry=DB::table('resources')->where('id',$resource)->lockForUpdate()->first(['id','type','cat']);
            abort_unless(ResourceFavoriteVisibility::linkable($entry),404);
            $owned=$this->owned($fresh)->where('resource_id',$resource);
            if ($owned->lockForUpdate()->first(['id'])) return;
            DB::table('user_resource_favorites')->insert(['user_id'=>$fresh->id,'resource_id'=>$resource,'created_at'=>now()]);
        },3);
    }

    /** Removal remains available in isolated privacy mode even if collection is disabled. */
    public function remove(User $actor,int $resource,?int $generation=null): void
    {
        $this->validId($resource);
        $this->guard(false);
        DB::transaction(function() use($actor,$resource,$generation){
            $fresh=$this->actor($actor,false,true);
            if ($generation!==null) app(PlaytimeGeneration::class)->requireCurrent($fresh,$generation);
            $this->owned($fresh)->where('resource_id',$resource)->delete();
        },3);
    }

    public function contains(User $actor,int $resource): bool
    {
        $this->validId($resource);
        $fresh=$this->actor($actor);
        return $this->owned($fresh)->where('resource_id',$resource)->exists();
    }

    /** No unbounded lists or public aggregate. Only the authenticated owner's IDs. */
    public function overview(User $actor,int $page=1): LengthAwarePaginator
    {
        abort_unless($page>=1 && $page<=100000,422);
        $fresh=$this->actor($actor);
        return $this->owned($fresh)->orderByDesc('id')->paginate(25,['resource_id','created_at'],'page',$page);
    }

    /** Isolated self-service data scope. Full export/replay integration is a release gate. */
    public function export(User $actor): iterable
    {
        $fresh=$this->actor($actor,false);
        foreach($this->owned($fresh)->select('id','resource_id','created_at')->lazyById(100) as $row){
            yield ['resource_id'=>(int)$row->resource_id,'created_at'=>$row->created_at];
        }
    }

    public function clear(User $actor): void
    {
        $this->guard(false);
        DB::transaction(function() use($actor){
            $fresh=$this->actor($actor,false,true);
            $this->owned($fresh)->delete();
        },3);
    }
}
