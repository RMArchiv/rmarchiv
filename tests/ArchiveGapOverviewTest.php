<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ArchiveGapOverviewTest extends TestCase
{
    use RefreshDatabase;

    private function addMetadata(int $game, int $user, bool $screen = true, bool $tag = true): void
    {
        if ($screen) {
            DB::table('screenshots')->insert([
                'game_id' => $game, 'user_id' => $user, 'screenshot_id' => 1,
                'filename' => 'synthetic-screen.png', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if ($tag) {
            $id = DB::table('tags')->insertGetId(['title' => 'Gap fixture tag '.$game]);
            DB::table('tag_relations')->insert([
                'tag_id' => $id, 'content_id' => $game, 'content_type' => 'game', 'user_id' => $user,
            ]);
        }
    }

    private function ids($response): array
    {
        return $response->viewData('games')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_overlapping_categories_count_each_visible_game_once_and_match_legacy_lists(): void
    {
        $owner = ArchiveFixtures::account('gap-owner');
        $complete = ArchiveFixtures::game($owner);
        $overlap = ArchiveFixtures::game($owner, false, true);
        $withdrawn = ArchiveFixtures::game($owner);
        $missingTag = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $banned = ArchiveFixtures::game($owner);
        $deleted = ArchiveFixtures::game($owner);
        $internal = ArchiveFixtures::game($owner);

        foreach ([
            [$complete, 'Complete fixture', []],
            [$overlap, 'Overlap fixture', ['desc_md' => '', 'desc_html' => '']],
            [$withdrawn, 'Withdrawn fixture', []],
            [$missingTag, 'Tag fixture', []],
            [$restricted, 'Restricted fixture', []],
            [$banned, 'Banned fixture', ['is_banned' => 1]],
            [$deleted, 'Deleted fixture', ['deleted_at' => now()]],
            [$internal, 'Internal fixture', ['internal_qa' => 1]],
        ] as [$entry, $title, $extra]) {
            DB::table('games')->where('id', $entry['game'])->update(['title' => $title] + $extra);
        }
        $this->addMetadata($complete['game'], $owner->id);
        $this->addMetadata($withdrawn['game'], $owner->id);
        $this->addMetadata($missingTag['game'], $owner->id, true, false);
        DB::table('games_files')->where('id', $withdrawn['file'])->update(['deleted_at' => now()]);
        // A registered non-withdrawn version counts even if its physical bytes
        // are absent; integrity is a separate archive audit.
        $this->assertDatabaseHas('games_files', ['id' => $complete['file'], 'forbidden' => 0]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get('/missing')->assertOk();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $response
            ->assertViewHas('counts', ['gamescreens' => 1, 'gamefiles' => 2, 'gamedesc' => 1, 'notags' => 2])
            ->assertSee(__('contribute.gap_count_help'))
            ->assertDontSee('Complete fixture')->assertDontSee('Restricted fixture')
            ->assertDontSee('Banned fixture')->assertDontSee('Deleted fixture')->assertDontSee('Internal fixture');
        $this->assertSame([$overlap['game'], $missingTag['game'], $withdrawn['game']], $this->ids($response));
        $this->assertSame(3, $response->viewData('games')->total());
        $gapKinds = [
            $overlap['game'] => ['gamescreens', 'gamefiles', 'gamedesc', 'notags'],
            $missingTag['game'] => ['notags'],
            $withdrawn['game'] => ['gamefiles'],
        ];
        $this->assertSame($gapKinds, $response->viewData('gapKinds'));
        $response->assertSee('data-archive-gap="gamefiles"', false)
            ->assertSee(__('contribute.gap_gamedesc'));
        // Three EXISTS projections ride on the game page query, not per-row loads.
        $this->assertCount(1, array_filter($queries, fn ($q) => str_contains($q['query'], 'as `registered_file_exists`')));
        $this->assertLessThanOrEqual(30, count($queries));

        $expected = [
            'gamescreens' => [$overlap['game']],
            'gamefiles' => [$overlap['game'], $withdrawn['game']],
            'gamedesc' => [$overlap['game']],
            'notags' => [$overlap['game'], $missingTag['game']],
        ];
        foreach ($expected as $kind => $ids) {
            $legacy = $this->get('/missing/'.$kind)->assertOk()
                ->assertSee(route('missing.index'));
            $this->assertSame($ids, $this->ids($legacy));
            $this->assertSame(count($ids), $response->viewData('counts')[$kind]);
            $this->assertSame(array_intersect_key($gapKinds, array_flip($ids)), $legacy->viewData('gapKinds'));
        }

        $this->actingAs($owner)->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/missing')->assertOk()->assertSee('Restricted fixture')
            ->assertDontSee('Internal fixture')
            ->assertViewHas('counts', ['gamescreens' => 2, 'gamefiles' => 2, 'gamedesc' => 1, 'notags' => 3])
            ->assertViewHas('games', fn ($games) => $games->total() === 4);
        $this->get('/games')->assertOk()->assertDontSee('data-archive-gaps', false);
        $other = ArchiveFixtures::account('gap-other');
        $this->actingAs($other)->get('/missing')->assertOk()->assertDontSee('Restricted fixture')
            ->assertViewHas('games', fn ($games) => $games->total() === 3);
    }

    public function test_detail_checklist_matches_list_projection_and_respects_visibility(): void
    {
        $owner = ArchiveFixtures::account('gap-detail-owner');
        $complete = ArchiveFixtures::game($owner);
        $withdrawn = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $internal = ArchiveFixtures::game($owner);
        $banned = ArchiveFixtures::game($owner);
        $deleted = ArchiveFixtures::game($owner);
        $this->addMetadata($complete['game'], $owner->id);
        $this->addMetadata($withdrawn['game'], $owner->id);
        DB::table('games_files')->where('id', $withdrawn['file'])->update(['deleted_at' => now()]);
        DB::table('games')->where('id', $internal['game'])->update(['internal_qa' => 1]);
        DB::table('games')->where('id', $banned['game'])->update(['is_banned' => 1]);
        DB::table('games')->where('id', $deleted['game'])->update(['deleted_at' => now()]);
        $list = $this->get('/missing')->assertOk()->viewData('gapKinds');
        $this->get('/games/'.$complete['game'])->assertOk()
            ->assertViewHas('archiveMetadataGaps', [])
            ->assertSee(__('contribute.checklist_help'))
            ->assertSee('id="game-archive-checklist"', false)
            ->assertSee('data-checklist-kind="gamefiles" data-checklist-state="recorded"', false)
            ->assertDontSee('data-checklist-state="missing"', false);
        $this->get('/games/'.$withdrawn['game'])->assertOk()
            ->assertViewHas('archiveMetadataGaps', $list[$withdrawn['game']])
            ->assertSee('data-checklist-kind="gamefiles" data-checklist-state="missing"', false)
            ->assertSee(route('missing.index'));
        foreach ([$restricted, $internal, $banned, $deleted] as $entry) {
            $this->get('/games/'.$entry['game'])->assertNotFound();
        }
        $this->actingAs($owner)->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/games/'.$restricted['game'])->assertOk()
            ->assertViewHas('archiveMetadataGaps', ['gamescreens', 'notags']);
        $this->get('/games/'.$internal['game'])->assertNotFound();
    }

    public function test_stable_pagination_sort_links_and_normalization(): void
    {
        $owner = ArchiveFixtures::account('gap-sort-owner');
        $first = ArchiveFixtures::game($owner);
        $second = ArchiveFixtures::game($owner);
        $third = ArchiveFixtures::game($owner);
        foreach ([$first, $second, $third] as $entry) {
            DB::table('games')->where('id', $entry['game'])->update(['title' => 'Equal fixture']);
        }
        DB::table('user_settings')->where('user_id', $owner->id)->update(['rows_per_page_games' => 1]);
        $this->actingAs($owner->fresh());
        foreach ([$first, $second, $third] as $i => $entry) {
            $response = $this->get('/missing/title/desc?page='.($i+1))->assertOk()
                ->assertViewHas('games', fn ($games) => $games->total() === 3)
                ->assertSee(route('missing.index', ['title', 'asc']));
            $this->assertSame([$entry['game']], $this->ids($response));
        }
        $this->get('/missing/game.release_date/desc')->assertOk()->assertViewHas('orderby', 'release_date');
        $this->get('/missing/invalid/invalid')->assertOk()->assertViewHas('orderby', 'title')
            ->assertViewHas('direction', 'asc');
    }
}
