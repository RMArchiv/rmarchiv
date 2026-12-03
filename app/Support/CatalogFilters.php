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
        foreach (['maker', 'language', 'tag', 'file_type', 'year_from', 'year_to', 'min_rating', 'file_available'] as $name) {
            $value = $request->query($name);
            if ($value === null || $value === '') {
                continue;
            }
            abort_unless(is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/D', $value), 422);
            $number = (int) $value;
            $valid = match ($name) {
                'year_from', 'year_to' => $number >= 1900 && $number <= 9999,
                'min_rating' => $number <= 100,
                'file_available' => in_array($number, [0, 1], true),
                default => $number >= 1 && $number <= 4294967295,
            };
            abort_unless($valid, 422);
            $values[$name] = $number;
        }
        abort_if(isset($values['year_from'], $values['year_to']) && $values['year_from'] > $values['year_to'], 422);
        return new self($values);
    }

    public function apply(Builder $games): Builder
    {
        $v = $this->values;
        foreach (['maker' => 'maker_id', 'language' => 'lang_id'] as $filter => $column) {
            if (isset($v[$filter])) {
                $games->where('games.'.$column, $v[$filter]);
            }
        }
        if (isset($v['tag'])) {
            $games->whereHas('tags', fn (Builder $tags) => $tags->where('tag_id', $v['tag']));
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
