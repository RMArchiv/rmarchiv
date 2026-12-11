<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\ResourceFavoriteVisibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Private, isolated candidate. No public visibility or file access grant. */
final class ResourceCollections
{
    public const MAX_COLLECTIONS=100;
    public const MAX_ITEMS=1000;

    private function isolated(): bool
    {
        return HistoricalMediaBindings::isolatedTest()
            && DB::connection()->getDatabaseName()==='rmarchiv_test'
            && DB::connection()->getConfig('username')==='rmarchiv_test'
            && in_array(DB::connection()->getConfig('host'),['127.0.0.1','rmarchiv-test-db'],true);
    }

    public function enabled(): bool
    {
        return config('resource_library.collections_enabled')===true && $this->isolated();
    }

    public function enabledFor(?User $actor): bool
    {
        return $this->enabled() && app(ResourceLibraryQaAccess::class)->allows($actor);
    }

    public function requireEnabled(): void
    {
        abort_unless($this->enabled(),404);
        abort_unless(ResourceCollectionSchema::available(DB::connection()),404);
    }

    public function requireEnabledFor(User $actor): void
    {
        $this->requireEnabled();
        abort_unless(app(ResourceLibraryQaAccess::class)->allows($actor),404);
    }

    public function metadata(User $actor,int $id): object
    {
        return $this->collection($this->actor($actor),$id);
    }

    private function actor(User $actor,bool $enabled=true,bool $lock=false): User
    {
        abort_unless($this->isolated() && (!$enabled || $this->enabled()),404);
        abort_unless(ResourceCollectionSchema::available(DB::connection()),404);
        $fresh=User::query()->when($lock,fn($q)=>$q->lockForUpdate())->findOrFail($actor->id);
        abort_if($fresh->isBanned(),403);
        abort_unless(app(ResourceLibraryQaAccess::class)->allows($fresh),404);
        return $fresh;
    }

    private function owned(User $actor): Builder
    {
        return DB::table(ResourceCollectionSchema::COLLECTIONS)->where('user_id',$actor->id);
    }

    private function collection(User $actor,int $id,bool $lock=false): object
    {
        abort_unless($id>0,422);
        $row=$this->owned($actor)->where('id',$id)->when($lock,fn($q)=>$q->lockForUpdate())
            ->select(['id','revision','created_at','updated_at'])->selectRaw('CAST(title AS BINARY) AS title')->first();
        abort_unless($row,404);
        return $row;
    }

    private function title(string $title): string
    {
        abort_unless(preg_match('/\A[\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]{1,120}\z/u',$title)===1,422);
        $title=trim($title,' ');
        abort_if($title==='' || preg_match('/\A[\p{Z}\p{Cf}]+\z/u',$title)===1,422);
        return $title;
    }

    private function page(int $page): void
    {
        abort_unless($page>=1 && $page<=100000,422);
    }

    private function itemsFor(int $id): Builder
    {
        return DB::table(ResourceCollectionSchema::ITEMS)->where('collection_id',$id);
    }

    private function fence(User $actor,int $generation): void
    {
        app(PlaytimeGeneration::class)->requireCurrent($actor,$generation);
    }

    public function create(User $actor,string $title,int $generation): int
    {
        $title=$this->title($title);
        return DB::transaction(function() use($actor,$title,$generation){
            $fresh=$this->actor($actor,true,true);
            $this->fence($fresh,$generation);
            abort_if($this->owned($fresh)->count()>=self::MAX_COLLECTIONS,409);
            $now=now()->format('Y-m-d H:i:s');
            DB::insert('INSERT INTO user_resource_collections (user_id,title,revision,created_at,updated_at) VALUES (?,CONVERT(UNHEX(?) USING utf8mb4),0,?,?)',
                [$fresh->id,bin2hex($title),$now,$now]);
            $id=(int)DB::getPdo()->lastInsertId();
            abort_unless($this->collection($fresh,$id)->title===$title,409);
            return (int)$id;
        },3);
    }

    public function rename(User $actor,int $id,string $title,int $revision,int $generation): void
    {
        $title=$this->title($title);
        DB::transaction(function() use($actor,$id,$title,$revision,$generation){
            $fresh=$this->actor($actor,true,true);
            $this->fence($fresh,$generation);
            $row=$this->collection($fresh,$id,true);
            abort_unless($revision>=0 && (int)$row->revision===$revision,409);
            if ($row->title===$title) return;
            abort_if($revision>=PHP_INT_MAX,409);
            DB::update('UPDATE user_resource_collections SET title=CONVERT(UNHEX(?) USING utf8mb4),revision=?,updated_at=? WHERE id=? AND user_id=?',
                [bin2hex($title),$revision+1,now()->format('Y-m-d H:i:s'),$id,$fresh->id]);
            abort_unless($this->collection($fresh,$id)->title===$title,409);
        },3);
    }

    public function delete(User $actor,int $id,int $revision,int $generation): void
    {
        DB::transaction(function() use($actor,$id,$revision,$generation){
            $fresh=$this->actor($actor,false,true);
            $this->fence($fresh,$generation);
            $row=$this->collection($fresh,$id,true);
            abort_unless($revision>=0 && (int)$row->revision===$revision,409);
            $this->owned($fresh)->where('id',$id)->delete();
        },3);
    }

    /** Explicit desired state; remove even when the catalog identity changed. */
    public function replaceItem(User $actor,int $id,int $resource,bool $selected,int $generation): void
    {
        abort_unless($resource>0 && $resource<=4294967295,422);
        DB::transaction(function() use($actor,$id,$resource,$selected,$generation){
            $fresh=$this->actor($actor,$selected,true);
            $this->fence($fresh,$generation);
            $row=$this->collection($fresh,$id,true);
            $items=$this->itemsFor($id);
            if (!$selected) {
                if ($items->where('resource_id',$resource)->delete()===1) $this->advanceRevision($fresh,$id,(int)$row->revision);
                return;
            }
            $entry=DB::table('resources')->where('id',$resource)->lockForUpdate()->first(['id','type','cat']);
            abort_unless(ResourceFavoriteVisibility::linkable($entry),404);
            if ((clone $items)->where('resource_id',$resource)->exists()) return;
            abort_if($items->count()>=self::MAX_ITEMS,409);
            DB::table(ResourceCollectionSchema::ITEMS)->insert([
                'collection_id'=>$id,'resource_id'=>$resource,'created_at'=>now(),
            ]);
            $this->advanceRevision($fresh,$id,(int)$row->revision);
        },3);
    }

    private function advanceRevision(User $actor,int $id,int $revision): void
    {
        abort_if($revision>=PHP_INT_MAX,409);
        $this->owned($actor)->where('id',$id)->update(['revision'=>$revision+1,'updated_at'=>now()]);
    }

    /** Bounded choices on the canonical resource detail, never a public aggregate. */
    public function choices(User $actor,int $resource): array
    {
        $fresh=$this->actor($actor);
        $rows=$this->owned($fresh)->orderBy('id')->select('id')->selectRaw('CAST(title AS BINARY) AS title')->limit(self::MAX_COLLECTIONS+1)->get();
        abort_if($rows->count()>self::MAX_COLLECTIONS,409);
        $selected=DB::table(ResourceCollectionSchema::ITEMS)->where('resource_id',$resource)
            ->whereIn('collection_id',$this->owned($fresh)->select('id'))->pluck('collection_id')->map(fn($id)=>(int)$id)->all();
        return $rows->map(fn($row)=>['id'=>(int)$row->id,'title'=>$row->title,'selected'=>in_array((int)$row->id,$selected,true)])->all();
    }

    public function overview(User $actor,int $page=1): LengthAwarePaginator
    {
        $this->page($page);
        return $this->owned($this->actor($actor))->orderByDesc('id')
            ->select(['id','revision','created_at','updated_at'])->selectRaw('CAST(title AS BINARY) AS title')
            ->paginate(25,['*'],'page',$page);
    }

    public function items(User $actor,int $id,int $page=1): LengthAwarePaginator
    {
        $this->page($page);
        $fresh=$this->actor($actor);
        $this->collection($fresh,$id);
        // Keep ownership in the actual page query as well.
        return $this->itemsFor($id)->whereIn('collection_id',$this->owned($fresh)->select('id'))
            ->orderByDesc('id')->paginate(25,['resource_id','created_at'],'page',$page);
    }
}
