<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\News;
use App\Models\Resource;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Public taxonomy stays reusable, but a hidden-only relation is not discovery metadata. */
final class TagVisibility
{
    public static function metadata(?User $viewer = null): Builder
    {
        return Tag::query()->where(function (Builder $tags) use ($viewer) {
            // Unassigned vocabulary is intentionally public. Preserve existing
            // taxonomy and ancestors of visible game tags without inventing tags.
            $tags->whereDoesntHave('tag_relations')
                ->orWhere(fn (Builder $branch) => TagHierarchy::withVisibleAncestors($branch, $viewer))
                ->orWhereHas('tag_relations', fn (Builder $relations) => $relations
                    ->where('content_type', 'news')
                    ->whereIn('content_id', News::query()->where('approved', 1)->select('id')))
                ->orWhereHas('tag_relations', fn (Builder $relations) => $relations
                    ->where('content_type', 'resource')
                    ->whereIn('content_id', Resource::query()->select('id')));
        });
    }
}
