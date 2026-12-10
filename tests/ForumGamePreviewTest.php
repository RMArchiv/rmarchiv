<?php

declare(strict_types=1);

namespace Tests;

use App\Helpers\InlineBoxHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ForumGamePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_card_is_valid_phrasing_markup_and_native_links_preserve_forum_context(): void
    {
        $owner = ArchiveFixtures::account('inline-preview-owner');
        $game = ArchiveFixtures::game($owner);
        $id = $game['game'];
        DB::table('games')->where('id', $id)->update([
            'title' => 'Preview <unsafe> title', 'subtitle' => 'Long subtitle',
            'desc_md' => '<img src=x onerror=fixture>', 'comments' => 3,
        ]);
        $thread = ArchiveFixtures::forumThread($owner, 1, now()->toDateTimeString());
        $md = 'Before :'.$id.': after. **Bold**'."\n\n> Quoted :".$id.':';
        DB::table('board_posts')->where('id', $thread['posts'][0])->update(['content_md' => $md]);
        $response = $this->get('/board/thread/'.$thread['thread'].'?page=1')->assertOk()
            ->assertSee('Preview &lt;unsafe&gt; title', false)
            ->assertSee('&lt;img src=x onerror=fixture&gt;', false);
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'. $response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $cards = '//*[@data-inline-game="'.$id.'"]';
        $this->assertSame(2, $xpath->query($cards)->length);
        $this->assertSame(2, $xpath->query($cards.'/ancestor::p')->length);
        $this->assertSame(1, $xpath->query($cards.'/ancestor::blockquote')->length);
        $this->assertSame(0, $xpath->query($cards.'//a//a')->length);
        $this->assertSame(0, $xpath->query($cards.'//*[self::div or self::ul or self::li or self::p]')->length);
        $this->assertSame(2, $xpath->query($cards.'//a[@href="'.route('games.show', $id).'"]')->length);
        $this->assertSame(2, $xpath->query($cards.'//img[@width="100" and @height="75" and @alt="" and @loading="lazy"]')->length);
        $this->assertStringContainsString('Before', $response->getContent());
        $this->assertStringContainsString('after.', $response->getContent());
        $this->assertStringContainsString('<strong>Bold</strong>', $response->getContent());
        $this->getJson('/ac_search/Preview')->assertOk()->assertJsonPath('0.id', $id)
            ->assertJsonPath('0.title', 'Preview <unsafe> title');
        $legacy = $this->getJson('/ac_search/Preview')->json('0.value');
        $this->assertStringContainsString('data-inline-game="'.$id.'"', $legacy);
        $this->assertStringContainsString('Preview &lt;unsafe&gt; title', $legacy);
        DB::table('games_files')->where('id', $game['file'])->update(['forbidden' => 1]);
        $this->assertStringNotContainsString('Fixture full version', InlineBoxHelper::renderMarkdown(':'.$id.':'));
    }

    public function test_bounded_batched_lookup_and_literals_with_no_cross_viewer_cache(): void
    {
        $owner = ArchiveFixtures::account('inline-batch-owner','owner');
        $other = ArchiveFixtures::account('inline-batch-other');
        $a = ArchiveFixtures::game($owner);
        $b = ArchiveFixtures::game($owner);
        $nsfw = ArchiveFixtures::game($owner, true);
        $qa = ArchiveFixtures::game($owner);
        $deleted = ArchiveFixtures::game($owner);
        DB::table('games')->where('id', $qa['game'])->update(['internal_qa' => 1, 'title' => 'Private QA preview']);
        DB::table('games')->where('id', $deleted['game'])->update(['deleted_at' => now(), 'title' => 'Deleted preview']);
        $token = fn($id) => ':'.$id.':';
        $text = implode(' ', array_map($token, [$a['game'], $b['game'], $a['game'], $nsfw['game'], $qa['game'], $deleted['game']]));
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $html = InlineBoxHelper::renderMarkdown($text);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertCount(1, array_filter($queries, fn($q) => preg_match('/\bfrom `games`\b|\bfrom `games` /i', $q['query'])));
        $this->assertSame(3, substr_count($html, 'data-inline-game='));
        $this->assertStringContainsString($token($qa['game']), $html);
        $this->assertStringNotContainsString('Private QA preview', $html);
        $this->assertStringNotContainsString('Deleted preview', $html);
        $this->assertStringNotContainsString('Synthetic Restricted Game', $html);
        $this->actingAs($owner);
        $this->assertStringContainsString('Private QA preview', InlineBoxHelper::renderMarkdown($text));
        $this->actingAs($other);
        $this->assertStringNotContainsString('Private QA preview', InlineBoxHelper::renderMarkdown($text));
        $this->assertStringNotContainsString('Synthetic Restricted Game', InlineBoxHelper::renderMarkdown($text));
        $literal = $token($a['game']);
        $this->assertStringNotContainsString('data-inline-game=', InlineBoxHelper::renderMarkdown('['.$literal.'](https://example.invalid) `'.$literal.'`'));
        $this->assertStringNotContainsString('data-inline-game=', InlineBoxHelper::renderMarkdown($literal, null, false));
        $missing = implode(' ', array_map($token, range(4000000000,4000000029)));
        $this->assertStringNotContainsString('data-inline-game=', InlineBoxHelper::renderMarkdown($missing.' '.$literal));
        $this->assertSame(2, substr_count(InlineBoxHelper::renderMarkdown($literal.' '.$missing.' '.$literal), 'data-inline-game='));
    }
}
