<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Validated public catalog query parameters. Visibility is applied by the caller. */
final class CatalogFilters
{
    private function __construct(public readonly array $values) {}

    public static function fromRequest(Request $request): self
    {
        $values = [];
        foreach (['maker', 'language', 'tag', 'file_type', 'year_from', 'year_to', 'min_rating', 'file_available', 'genre', 'include_subtags'] as $name) {
            $value = $request->query($name);
            if ($value === null || $value === '') {
                continue;
            }
            abort_unless(is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/D', $value), 422);
            $number = (int) $value;
            $valid = match ($name) {
                'year_from', 'year_to' => $number >= 1900 && $number <= 9999,
                'min_rating' => $number <= 100,
                'file_available', 'include_subtags' => in_array($number, [0, 1], true),
                default => $number >= 1 && $number <= 4294967295,
            };
            abort_unless($valid, 422);
            $values[$name] = $number;
        }
        abort_if(isset($values['year_from'], $values['year_to']) && $values['year_from'] > $values['year_to'], 422);
        $tags = $request->query('tags', []);
        abort_unless(is_array($tags) && array_is_list($tags) && count($tags) <= 10, 422);
        foreach ($tags as $tag) {
            abort_unless(is_string($tag) && preg_match('/\A[1-9][0-9]{0,9}\z/D', $tag) && (int) $tag <= 4294967295, 422);
        }
        $tags = array_values(array_unique(array_map('intval', $tags)));
        if (isset($values['tag'])) {
            $tags = array_values(array_diff($tags, [$values['tag']]));
        }
        abort_if(count($tags) + (int) isset($values['tag']) > 10, 422);
        if ($tags) $values['tags'] = $tags;
        $mode = $request->query('tag_mode', 'all');
        abort_unless(is_string($mode) && in_array($mode, ['all','any'], true), 422);
        if ($tags && $mode === 'any') $values['tag_mode'] = $mode;
        $letter = $request->query('letter') ?? '';
        abort_unless(is_string($letter) && ($letter === '' || preg_match('/\A[A-Za-z#]\z/D', $letter)), 422);
        if ($letter !== '') $values['letter'] = strtoupper($letter);
        $tagQuery = $request->query('tag_q') ?? '';
        abort_unless(is_string($tagQuery) && mb_check_encoding($tagQuery,'UTF-8')
            && mb_strlen($tagQuery) <= 80 && !preg_match('/[\x00-\x1F\x7F]/', $tagQuery), 422);
        if (trim($tagQuery) !== '') $values['tag_q'] = trim($tagQuery);
        $view = $request->query('view');
        abort_unless($view === null || (is_string($view) && in_array($view, ['list','grid'], true)), 422);
        if ($view !== null) $values['view'] = $view;
        return new self($values);
    }

    public function visibleGames(?\App\Models\User $viewer): Builder
    {
        return $this->apply(\App\Models\Game::catalogVisible(GameVisibility::allowsNsfw($viewer)));
    }

    public function apply(Builder $games): Builder
    {
        $v = $this->values;
        foreach (['maker' => 'maker_id', 'language' => 'lang_id'] as $filter => $column) {
            if (isset($v[$filter])) {
                $games->where('games.'.$column, $v[$filter]);
            }
        }
        $tagIds = array_values(array_unique(array_merge(isset($v['tag']) ? [$v['tag']] : [], $v['tags'] ?? [])));
        $subtags = ($v['include_subtags'] ?? 0) === 1;
        if ($tagIds && ($v['tag_mode'] ?? 'all') === 'any') {
            $games->whereHas('tags', fn (Builder $tags) => $subtags
                ? TagHierarchy::match($tags, $tagIds)
                : $tags->whereIn('tag_id', $tagIds));
        } else {
            foreach ($tagIds as $id) {
                $games->whereHas('tags', fn (Builder $tags) => $subtags
                    ? TagHierarchy::match($tags, [$id])
                    : $tags->where('tag_id', $id));
            }
        }
        if (isset($v['genre'])) {
            $games->whereHas('tags', fn (Builder $tags) => TagHierarchy::match($tags, [$v['genre']], true));
        }
        if (isset($v['letter'])) {
            // Use the database title collation, including its accent handling.
            if ($v['letter'] === '#') {
                $games->whereRaw('UPPER(LEFT(games.title, 1)) NOT IN ('.implode(',',array_fill(0,26,'?')).')', range('A','Z'));
            } else {
                $games->whereRaw('UPPER(LEFT(games.title, 1)) = ?', [$v['letter']]);
            }
        }
        if (isset($v['year_from']) || isset($v['year_to'])) {
            // Recorded game release date, not an inferred date from file metadata.
            $games->whereBetween('games.release_date', [
                sprintf('%04d-01-01', $v['year_from'] ?? 1900),
                sprintf('%04d-12-31', $v['year_to'] ?? 9999),
            ])->where(fn (Builder $q) => $q->whereNull('games.release_type')->orWhere('games.release_type', '!=', 99));
        }
        if (isset($v['file_type']) || isset($v['file_available'])) {
            // A catalog file record, not a storage probe or player compatibility claim.
            $available = fn (Builder $files) => $files->whereNull('games_files.deleted_at')->where('games_files.forbidden', 0);
            if (isset($v['file_type'])) {
                $games->whereHas('gamefiles', fn (Builder $files) => $available($files)->where('games_files.release_type', $v['file_type']));
            }
            if (isset($v['file_available'])) {
                $v['file_available'] === 1
                    ? $games->whereHas('gamefiles', $available)
                    : $games->whereDoesntHave('gamefiles', $available);
            }
        }
        if (isset($v['min_rating'])) {
            // Same net-vote formula as the catalog; exclude unrated games.
            $games->whereRaw('(COALESCE(games.voteup, 0) + COALESCE(games.votedown, 0)) > 0')
                ->whereRaw('(COALESCE(games.voteup, 0) - COALESCE(games.votedown, 0)) * 100 >= ? * (COALESCE(games.voteup, 0) + COALESCE(games.votedown, 0))', [$v['min_rating']]);
        }
        return $games;
    }
}
