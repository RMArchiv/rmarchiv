<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RelatedGames
{
    /** A bounded, non-personalized projection for an already visible source game. */
    public function forVisibleGame(Game $source, ?User $viewer): Collection
    {
        $sharedTags = DB::table('tag_relations as candidate')
            ->join('tag_relations as source', 'source.tag_id', '=', 'candidate.tag_id')
            ->join('tags', 'tags.id', '=', 'candidate.tag_id')
            ->where('source.content_type', 'game')->where('source.content_id', $source->id)
            ->where('candidate.content_type', 'game')
            ->groupBy('candidate.content_id')
            ->selectRaw('candidate.content_id as game_id, COUNT(DISTINCT candidate.tag_id) as shared_tags');

        $sharedDevelopers = DB::table('games_developer as candidate')
            ->join('games_developer as source', 'source.developer_id', '=', 'candidate.developer_id')
            ->join('developer', 'developer.id', '=', 'candidate.developer_id')
            ->where('source.game_id', $source->id)
            ->whereNull('source.deleted_at')->whereNull('candidate.deleted_at')->whereNull('developer.deleted_at')
            ->where('developer.internal_qa', 0)
            ->groupBy('candidate.game_id')
            ->selectRaw('candidate.game_id, COUNT(DISTINCT candidate.developer_id) as shared_developers');

        // A missing maker relation is not evidence of similarity.
        $maker = $source->maker?->id ?? 0;
        $query = Game::visibleTo($viewer)->where('games.internal_qa', 0)->where('games.id', '<>', $source->id)
            ->leftJoinSub($sharedTags, 'related_tags', 'related_tags.game_id', '=', 'games.id')
            ->leftJoinSub($sharedDevelopers, 'related_developers', 'related_developers.game_id', '=', 'games.id')
            ->where(function ($query) use ($maker) {
                $query->whereNotNull('related_tags.game_id')->orWhereNotNull('related_developers.game_id');
                if ($maker > 0) $query->orWhere('games.maker_id', $maker);
            })
            ->select(['games.id','games.title','games.subtitle','games.nsfw'])
            ->selectRaw('COALESCE(related_tags.shared_tags,0) as shared_tags, COALESCE(related_developers.shared_developers,0) as shared_developers')
            ->selectRaw('CASE WHEN ? > 0 AND games.maker_id = ? THEN 1 ELSE 0 END AS same_maker', [$maker,$maker])
            ->selectRaw('3 * LEAST(COALESCE(related_tags.shared_tags,0),5) + 8 * LEAST(COALESCE(related_developers.shared_developers,0),3) + CASE WHEN ? > 0 AND games.maker_id = ? THEN 1 ELSE 0 END AS similarity_score', [$maker,$maker])
            ->selectRaw('EXISTS (SELECT 1 FROM screenshots WHERE screenshots.game_id = games.id AND screenshots.screenshot_id = 1) AS has_title_screen')
            ->orderByDesc('similarity_score')->orderBy('games.id')->limit(6);

        // Only a compact public projection, no votes accessor or user profiles.
        return $query->toBase()->get();
    }
}
