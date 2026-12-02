<?php

declare(strict_types=1);

namespace Tests;

use App\Helpers\InlineBoxHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ContentBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_markup_preserves_safe_formatting_without_reinterpreting_attributes(): void
    {
        $markup = '[color=#aabbcc]safe[/color] ~~strike~~ **bold**';
        $html = InlineBoxHelper::renderMarkdown($markup);
        $this->assertStringContainsString('<span style="color: #aabbcc;">safe</span>', $html);
        $this->assertStringContainsString('<s>strike</s>', $html);
        $this->assertStringContainsString('<strong>bold</strong>', $html);
        $bad = InlineBoxHelper::renderMarkdown('[color=red;position:fixed]no[/color] [color=red" onclick="fixture]no[/color]');
        $this->assertStringNotContainsString('<span style=', $bad);
        $this->assertStringNotContainsString(' onclick="', $bad);
        $link = InlineBoxHelper::renderMarkdown('[link](https://example.invalid/ "[color=red]test[/color]")');
        $this->assertStringNotContainsString('<span style=', $link);
        $this->assertStringContainsString('[color=red]test[/color]', $link);
        $code = InlineBoxHelper::renderMarkdown("\x60[color=red]literal[/color]\x60");
        $this->assertStringContainsString('<code>[color=red]literal[/color]</code>', $code);
        $this->assertStringNotContainsString('<img', InlineBoxHelper::markdownHtml(null, '<img src=x onerror=fixture>'));
        $this->assertStringNotContainsString('javascript:', InlineBoxHelper::markdownHtml('[bad](javascript:fixture)'));
    }

    public function test_inline_games_filter_restricted_targets_and_escape_description(): void
    {
        $owner = ArchiveFixtures::account('inline-owner');
        $visible = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $banned = ArchiveFixtures::game($owner);
        DB::table('games')->where('id', $banned['game'])->update(['is_banned' => 1, 'title' => 'Banned fixture title']);
        DB::table('games')->where('id', $visible['game'])->update(['desc_md' => '<img src=x onerror=fixture>']);
        $text = ':'.$visible['game'].': :'.$restricted['game'].': :'.$banned['game'].':';
        $html = InlineBoxHelper::renderMarkdown($text);
        $this->assertStringContainsString('Synthetic Public Game', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=fixture&gt;', $html);
        $this->assertStringNotContainsString('<img src=x onerror=fixture>', $html);
        $this->assertStringNotContainsString('Synthetic Restricted Game', $html);
        $this->assertStringNotContainsString('Banned fixture title', $html);
        $this->actingAs($owner);
        $this->assertStringNotContainsString('Synthetic Restricted Game', InlineBoxHelper::renderMarkdown($text));
        DB::table('user_settings')->where('user_id', $owner->id)->update(['show_nsfw' => 1]);
        $owner->unsetRelation('settings');
        $html = InlineBoxHelper::renderMarkdown($text);
        $this->assertStringContainsString('Synthetic Restricted Game', $html);
        $this->assertStringNotContainsString('Banned fixture title', $html);
        $this->assertStringNotContainsString('Synthetic Public Game', InlineBoxHelper::renderMarkdown('[link](https://example.invalid/ ":'.$visible['game'].':")'));
    }

    public function test_api_regenerates_historical_html_instead_of_returning_stored_markup(): void
    {
        $owner = ArchiveFixtures::account('html-owner');
        $game = ArchiveFixtures::game($owner);
        DB::table('comments')->insert([
            'user_id' => $owner->id, 'content_id' => $game['game'], 'content_type' => 'game',
            'comment_md' => '**safe comment**', 'comment_html' => '<img src=x onerror=fixture>',
            'vote_up' => 0, 'vote_down' => 0, 'deleted' => 0, 'delete_reason' => '', 'created_at' => now(),
        ]);
        $this->getJson('/api/v3/comments?type=game&id='.$game['game'])->assertOk()
            ->assertJsonPath('data.0.comment_html', "<p><strong>safe comment</strong></p>\n");
        $this->assertDatabaseHas('comments', ['comment_html' => '<img src=x onerror=fixture>']);
    }

    public function test_private_api_responses_have_no_store_and_no_conditional_reuse(): void
    {
        $owner = ArchiveFixtures::account('cache-owner');
        $other = ArchiveFixtures::account('cache-other');
        $game = ArchiveFixtures::game($owner);
        ArchiveFixtures::savegame($owner, $game['file']);
        ArchiveFixtures::report($owner, $game['game']);
        foreach ([$owner, $other] as $user) {
            DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', 'cache-fixture-'.$user->id)]);
        }
        foreach (['/api/v3/users/me', '/api/v3/gamefiles/'.$game['file'].'/savegames', '/api/v3/reports', '/api/v3/users/me/downloads', '/api/v2/test'] as $path) {
            $response = $this->getJson($path, ['Authorization' => 'Bearer cache-fixture-'.$owner->id, 'If-None-Match' => '*'])
                ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag');
            $this->getJson($path, ['Authorization' => 'Bearer cache-fixture-'.$other->id, 'If-None-Match' => '*'])
                ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag')
                ->assertDontSee('synthetic-save-data');
        }
        $this->getJson('/api/v3/reports')->assertUnauthorized();
        $this->getJson('/api/v3/gamefiles/'.$game['file'].'/savegames', ['Authorization' => 'Bearer cache-fixture-'.$other->id])
            ->assertOk()->assertJsonPath('data', []);
    }
}
