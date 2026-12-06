<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;

/**
 * Interpret the existing parent_id hierarchy without inventing categories.
 * UNION DISTINCT visits each node (or branch/node pair) once, including cycles.
 * Recursive subqueries keep descendants in SQL, not in unbounded PHP ID arrays.
 */
final class TagHierarchy
{
    public static function match(Builder $relations, array $ids, bool $genre = false): Builder
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $seed = 'SELECT seed.id FROM tags AS seed WHERE seed.id IN ('.$placeholders.')';
        $bindings = $ids;
        if ($genre) {
            $seed .= ' AND EXISTS (SELECT 1 FROM tags AS root WHERE root.id = seed.parent_id AND root.parent_id IS NULL AND LOWER(root.title) = ?)';
            $bindings[] = 'genre';
        }

        return $relations->whereRaw('tag_relations.tag_id IN (
            WITH RECURSIVE branch(id) AS (
                '.$seed.'
                UNION DISTINCT
                SELECT child.id FROM tags AS child JOIN branch ON child.parent_id = branch.id
            ) SELECT id FROM branch
        )', $bindings);
    }

    public static function withVisibleAncestors(Builder $tags, ?\App\Models\User $viewer): Builder
    {
        $visible = Game::catalogVisible(GameVisibility::allowsNsfw($viewer))->select('games.id')->toBase();
        return $tags->whereRaw('tags.id IN (
            WITH RECURSIVE ancestors(id, parent_id) AS (
                SELECT seed.id, seed.parent_id FROM tags AS seed
                    JOIN tag_relations AS relation ON relation.tag_id = seed.id
                    WHERE relation.content_type = ? AND relation.content_id IN ('.$visible->toSql().')
                UNION DISTINCT
                SELECT parent.id, parent.parent_id FROM tags AS parent
                    JOIN ancestors ON parent.id = ancestors.parent_id
            ) SELECT id FROM ancestors
        )', array_merge(['game'], $visible->getBindings()));
    }

    public static function visibleGenres(?\App\Models\User $viewer, ?int $selected = null): \Illuminate\Support\Collection
    {
        $visible = Game::catalogVisible(GameVisibility::allowsNsfw($viewer))->select('games.id')->toBase();
        $query = Tag::where('tags.title', '!=', '')->whereRaw('tags.id IN (
            WITH RECURSIVE genre_branch(genre_id, node_id) AS (
                SELECT seed.id, seed.id FROM tags AS seed
                    JOIN tags AS root ON root.id = seed.parent_id
                    WHERE root.parent_id IS NULL AND LOWER(root.title) = ?
                UNION DISTINCT
                SELECT genre_branch.genre_id, child.id FROM tags AS child
                    JOIN genre_branch ON child.parent_id = genre_branch.node_id
            )
            SELECT genre_branch.genre_id FROM genre_branch
                JOIN tag_relations AS relation ON relation.tag_id = genre_branch.node_id
                WHERE relation.content_type = ? AND relation.content_id IN ('.$visible->toSql().')
        )', array_merge(['genre', 'game'], $visible->getBindings()));

        if ($selected !== null) {
            $query->orderByRaw('CASE WHEN tags.id = ? THEN 0 ELSE 1 END', [$selected]);
        }

        return $query->orderBy('title')->orderBy('id')->limit(61)->get(['id','title']);
    }
}
