<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Competing public fields, isolated from the shared discovery and catalog fixture. */
final class FuzzyRankingFixture
{
    public const TITLE = 'Zentralwolken';
    public const TERM = 'Zentralwoklen';

    public static function create(int $sourceId): int
    {
        return DB::transaction(function () use ($sourceId): int {
            $source = DB::table('games')->where('id', $sourceId)
                ->where('title', 'Synthetic Public Game')->where('nsfw', 0)
                ->where('internal_qa', 0)->where('is_banned', 0)->whereNull('deleted_at')->first();
            if (!$source || DB::table('games')->where('title', self::TITLE)->exists()
                || DB::table('game_aliases')->where('name', self::TITLE)->exists()) {
                throw new RuntimeException('Unexpected fuzzy ranking fixture state.');
            }
            $maker = DB::table('makers')->insertGetId([
                'title' => 'CI fuzzy ranking maker', 'short' => 'ci-fuzzy-rank', 'website_url' => '',
                'user_id' => $source->user_id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $base = (array) $source;
            unset($base['id']);
            $canonical = DB::table('games')->insertGetId(array_replace($base, [
                'title' => self::TITLE, 'subtitle' => '', 'desc_md' => '', 'desc_html' => '',
                'maker_id' => $maker, 'release_date' => '1999-01-01', 'invisible_on_start_page' => 1,
            ]));
            DB::table('game_aliases')->insert([
                'game_id' => $sourceId, 'name' => self::TITLE, 'published_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $canonical;
        });
    }
}
