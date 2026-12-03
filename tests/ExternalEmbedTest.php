<?php

declare(strict_types=1);

namespace Tests;

use App\Support\ExternalEmbed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ExternalEmbedTest extends TestCase
{
    use RefreshDatabase;

    public function test_youtube_urls_are_normalized_and_unsafe_urls_rejected(): void
    {
        $id = 'jU-323rNfsc';
        foreach ([
            'https://www.youtube.com/watch?v='.$id.'&t=20',
            'http://youtu.be/'.$id,
            'https://m.youtube.com/shorts/'.$id,
            'https://youtube.com/live/'.$id,
            'https://www.youtube-nocookie.com/embed/'.$id,
        ] as $url) {
            $this->assertSame('https://www.youtube-nocookie.com/embed/'.$id, ExternalEmbed::youtube($url));
        }
        foreach ([
            'javascript:alert(1)', '//youtube.com/watch?v='.$id,
            'https://youtube.com.other.invalid/watch?v='.$id,
            'https://youtube.com@other.invalid/watch?v='.$id,
            'https://user@youtube.com/watch?v='.$id,
            'https://youtube.com:444/watch?v='.$id,
            'https://youtube.com/watch?v[]=abc',
            'https://youtu.be/'.$id.'/extra',
            'https://youtube.com/embed/invalid',
            'https://other.invalid/embed/'.$id,
        ] as $url) {
            $this->assertNull(ExternalEmbed::youtube($url));
        }
    }

    public function test_home_and_trailer_do_not_render_active_external_frames(): void
    {
        $this->get('/')->assertOk()->assertSee('data-external-embed', false)
            ->assertSee('data-provider="Discord"', false)
            ->assertDontSee('<iframe', false);

        $owner = ArchiveFixtures::account('embed-fixture');
        $game = ArchiveFixtures::game($owner);
        DB::table('games')->where('id', $game['game'])->update(['youtube' => 'https://youtu.be/jU-323rNfsc']);
        $this->get('/games/'.$game['game'])->assertOk()
            ->assertSee('data-gallery-empty', false)
            ->assertDontSee('data-gallery-dialog', false)
            ->assertDontSee('data-gallery-open', false)
            ->assertSee('data-provider="YouTube"', false)
            ->assertSee('data-src="https://www.youtube-nocookie.com/embed/jU-323rNfsc"', false)
            ->assertDontSee('<iframe', false);

        DB::table('games')->where('id', $game['game'])->update(['youtube' => 'https://other.invalid/embed/jU-323rNfsc']);
        $this->get('/games/'.$game['game'])->assertOk()
            ->assertSee('data-gallery-empty', false)
            ->assertDontSee('data-gallery-dialog', false)
            ->assertDontSee('data-provider="YouTube"', false)
            ->assertDontSee('<iframe', false);
    }

    public function test_embed_activation_notice_is_localized_and_inert(): void
    {
        foreach (['de' => 'Discord laden', 'en' => 'Load Discord', 'es' => 'Cargar Discord'] as $locale => $label) {
            app()->setLocale($locale);
            $html = Blade::render('<x-common.external-embed provider="Discord" :url="$url" />', ['url' => ExternalEmbed::DISCORD]);
            $this->assertStringContainsString($label, $html);
            $this->assertStringContainsString('data-embed-unload hidden', $html);
            $this->assertStringNotContainsString('<iframe', $html);
        }
    }
}
