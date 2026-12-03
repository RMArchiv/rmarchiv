<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use App\Models\UserList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CollectionItems
{
    public static function ordered($query)
    {
        return $query->orderByRaw('COALESCE(position,id) ASC')->orderBy('id');
    }

    public static function revision(array $ids): string
    {
        return hash('sha256',implode(',',array_map('intval',$ids)));
    }

    private function locked(User $actor, int $id, string $ability = 'update'): UserList
    {
        $actor = User::findOrFail($actor->id);
        $list = UserList::visibleTo($actor)->lockForUpdate()->findOrFail($id);
        abort_unless(Gate::forUser($actor)->allows($ability,$list),403);
        return $list;
    }

    public function add(User $actor, int $id, int $gameId): void
    {
        DB::transaction(function () use ($actor,$id,$gameId) {
            $list = $this->locked($actor,$id);
            Game::visibleTo(User::findOrFail($actor->id))->lockForUpdate()->findOrFail($gameId);
            // Current locking read after the parent lock, not a stale snapshot.
            $item = $list->listitems()->where('content_type','game')->where('content_id',$gameId)->lockForUpdate()->first();
            if (!$item) {
                $list->listitems()->create(['content_type'=>'game','content_id'=>$gameId,'user_id'=>$actor->id]);
            }
        },3);
    }

    public function removeGame(User $actor, int $id, int $gameId): void
    {
        DB::transaction(function () use ($actor,$id,$gameId) {
            $list = $this->locked($actor,$id);
            $list->listitems()->where('content_type','game')->where('content_id',$gameId)->delete();
        },3);
    }

    public function removeItem(User $actor, int $id, int $itemId): void
    {
        DB::transaction(function () use ($actor,$id,$itemId) {
            $list = $this->locked($actor,$id);
            $list->listitems()->lockForUpdate()->findOrFail($itemId)->delete();
        },3);
    }

    public function destroy(User $actor, int $id, bool $ownerOnly = false): void
    {
        DB::transaction(function () use ($actor,$id,$ownerOnly) {
            $list = $this->locked($actor,$id,$ownerOnly?'update':'delete');
            $list->listitems()->delete();
            $list->delete();
        },3);
    }

    /** Swap two adjacent visible game groups; never delete or expose hidden rows. */
    public function move(User $actor, int $id, int $gameId, string $direction, string $revision): UserList
    {
        abort_unless(in_array($direction,['up','down'],true),422);
        return DB::transaction(function () use ($actor,$id,$gameId,$direction,$revision) {
            $list = $this->locked($actor,$id);
            $rows = self::ordered($list->listitems()->where('content_type','game'))
                ->lockForUpdate()->get(['id','content_id','position']);
            $visible = Game::visibleTo(User::findOrFail($actor->id))->whereKey($rows->pluck('content_id')->unique()->all())
                ->orderBy('games.id')->lockForUpdate()->pluck('games.id')->flip();
            $groups = $rows->filter(fn ($row)=>$visible->has($row->content_id))->groupBy('content_id');
            $ids = $groups->keys()->map(fn ($id)=>(int)$id)->all();
            abort_unless(isset($groups[$gameId]),404);
            abort_unless(hash_equals(self::revision($ids),$revision),409,__('collections.order_conflict'));
            $at = array_search($gameId,$ids,true);
            $neighbor = $ids[$at+($direction==='up'?-1:1)] ?? null;
            abort_if($neighbor === null,422);
            $a = $groups[$gameId]->first();
            $b = $groups[$neighbor]->first();
            // The group retains every historical item ID. Unmoved groups,
            // hidden games and non-game rows keep their existing positions.
            $list->listitems()->where('content_type','game')->where('content_id',$gameId)
                ->update(['position'=>$b->position ?? $b->id]);
            $list->listitems()->where('content_type','game')->where('content_id',$neighbor)
                ->update(['position'=>$a->position ?? $a->id]);
            return $list;
        },3);
    }
}
