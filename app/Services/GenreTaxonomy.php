<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tag;
use App\Models\User;
use App\Support\TagVisibility;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Explicit editorial maintenance of the existing Genre tag subtree. */
final class GenreTaxonomy
{
    public const MAX_DEPTH = 4;
    private const MAX_TAGS = 10000;
    private const STATE = 'genre_taxonomy_state';
    private const MIGRATION = '2026_12_11_090000_prepare_genre_taxonomy_admin';

    public function ready(): bool
    {
        return Schema::hasTable(self::STATE)
            && DB::table('migrations')->where('migration',self::MIGRATION)->count()===1;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['parent_id'=>__('genre_taxonomy.'.$message)]);
    }

    private function root(bool $lock=false): ?int
    {
        // Match the exact root semantics already used by TagHierarchy.
        $query=DB::table('tags')->whereRaw('LOWER(title) = ?', ['genre'])->limit(2);
        if ($lock) $query->lockForUpdate();
        $matches=$query->get(['id','parent_id']);
        if ($matches->count()>1 || ($matches->count()===1 && $matches[0]->parent_id!==null)) {
            abort(409,__('genre_taxonomy.ambiguous_root'));
        }
        return $matches->isEmpty()?null:(int)$matches[0]->id;
    }

    public function overview(User $actor): array
    {
        Gate::forUser($actor)->authorize('manage-genre-taxonomy');
        if (!$this->ready()) return ['ready'=>false,'root'=>null,'revision'=>null,'ambiguous'=>false];
        $state=DB::table(self::STATE)->where('id',1)->first();
        abort_unless($state,503);
        try {
            $root=$this->root();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            if ($error->getStatusCode()!==409) throw $error;
            return ['ready'=>true,'root'=>null,'revision'=>(string)$state->revision,'ambiguous'=>true];
        }
        if ($root!==null && !TagVisibility::metadata($actor)->whereKey($root)->exists()) {
            return ['ready'=>true,'root'=>null,'revision'=>(string)$state->revision,'ambiguous'=>true];
        }
        return ['ready'=>true,'root'=>$root,'revision'=>(string)$state->revision,'ambiguous'=>false];
    }

    private function lockedState(int $revision): object
    {
        abort_unless($this->ready(),503);
        $state=DB::table(self::STATE)->where('id',1)->lockForUpdate()->first();
        abort_unless($state,503);
        abort_unless((string)$state->revision===(string)$revision,409,__('genre_taxonomy.stale'));
        abort_if($revision>=PHP_INT_MAX,409);
        return $state;
    }

    private function lockedTree(): array
    {
        $rows=DB::table('tags')->orderBy('id')->limit(self::MAX_TAGS+1)->lockForUpdate()->get(['id','parent_id']);
        abort_if($rows->count()>self::MAX_TAGS,409,__('genre_taxonomy.capacity'));
        $tree=[];
        foreach ($rows as $row) $tree[(int)$row->id]=$row->parent_id===null?null:(int)$row->parent_id;
        return $tree;
    }

    /** Return the path from the node to its top-level ancestor, rejecting invalid legacy chains. */
    private function ancestors(array $tree,int $node): array
    {
        $path=[];
        $seen=[];
        while (true) {
            if (!array_key_exists($node,$tree) || isset($seen[$node])) $this->invalid('invalid_chain');
            $seen[$node]=true;
            $path[]=$node;
            if ($tree[$node]===null) return $path;
            $node=$tree[$node];
        }
    }

    private function subtree(array $tree,int $node): array
    {
        $children=[];
        foreach ($tree as $id=>$parent) {
            if ($parent!==null) $children[$parent][]=$id;
        }
        $stack=[[$node,0]];
        $seen=[];
        $height=0;
        while ($stack!==[]) {
            [$id,$depth]=array_pop($stack);
            if (isset($seen[$id])) $this->invalid('invalid_chain');
            $seen[$id]=true;
            $height=max($height,$depth);
            foreach ($children[$id]??[] as $child) $stack[]=[$child,$depth+1];
        }
        return [$height,array_keys($seen)];
    }

    public function createRoot(User $actor,int $revision): void
    {
        Gate::forUser($actor)->authorize('manage-genre-taxonomy');
        DB::transaction(function () use ($revision): void {
            $this->lockedState($revision);
            $this->lockedTree();
            if ($this->root(true)!==null) $this->invalid('root_exists');
            Tag::create(['title'=>'Genre']);
            DB::table(self::STATE)->where('id',1)->update(['revision'=>$revision+1]);
        },3);
    }

    public function reparent(User $actor,int $tagId,?int $parentId,int $revision): void
    {
        Gate::forUser($actor)->authorize('manage-genre-taxonomy');
        DB::transaction(function () use ($actor,$tagId,$parentId,$revision): void {
            $this->lockedState($revision);
            $tree=$this->lockedTree();
            $root=$this->root(true);
            if ($root===null) $this->invalid('missing_root');
            abort_unless(array_key_exists($tagId,$tree)
                && TagVisibility::metadata($actor)->whereKey($tagId)->exists()
                && TagVisibility::metadata($actor)->whereKey($root)->exists(),404);
            if ($tagId===$root || $tagId===$parentId) $this->invalid('cycle');
            $current=$this->ancestors($tree,$tagId);
            $inside=end($current)===$root;
            if (!$inside && $tree[$tagId]!==null) $this->invalid('outside_branch');
            [$height,$nodes]=$this->subtree($tree,$tagId);
            if (TagVisibility::metadata($actor)->whereIn('tags.id',$nodes)->count()!==count($nodes)) {
                $this->invalid('outside_branch');
            }
            // Never silently classify or unclassify an existing unrelated branch.
            if ((!$inside || $parentId===null) && $height>0) $this->invalid('leaf_only');
            if ($parentId!==null) {
                if ($parentId<1 || $parentId>2147483647 || !array_key_exists($parentId,$tree)
                    || !TagVisibility::metadata($actor)->whereKey($parentId)->exists()) $this->invalid('parent_invalid');
                $target=$this->ancestors($tree,$parentId);
                if (end($target)!==$root) $this->invalid('outside_branch');
                if (in_array($tagId,$target,true)) $this->invalid('cycle');
                // Root is depth zero. The prospective depth of the moved
                // node equals the number of nodes in its new parent's path.
                if (count($target)+$height>self::MAX_DEPTH) $this->invalid('depth');
            } elseif (!$inside) {
                $this->invalid('outside_branch');
            }
            if ($tree[$tagId]===$parentId) return;
            $tag=Tag::query()->findOrFail($tagId);
            $tag->parent_id=$parentId;
            $tag->save();
            DB::table(self::STATE)->where('id',1)->update(['revision'=>$revision+1]);
        },3);
    }
}
