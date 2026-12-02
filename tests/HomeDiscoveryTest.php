<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class HomeDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_discovery_keeps_public_links_visibility_and_widget_preferences(): void
    {
        $owner = ArchiveFixtures::account('home-discovery-owner');
        $other = ArchiveFixtures::account('home-discovery-other');
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true);
        $hidden = ArchiveFixtures::game($owner);
        foreach ([$public, $restricted, $hidden] as $entry) {
            DB::table('games')->where('id', $entry['game'])->update([
                'release_type' => DB::table('games_files')->where('id', $entry['file'])->value('release_type'),
            ]);
        }
        DB::table('games')->where('id', $hidden['game'])->update([
            'title' => 'Home Hidden Fixture', 'invisible_on_start_page' => 1,
        ]);
        DB::table('games_coupdecoeur')->insert([
            'game_id' => $public['game'], 'user_id' => $owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/')->assertOk()
            ->assertSee('id="rm-home-title"', false)
            ->assertSee('href="#rm-global-term"', false)
            ->assertSee('id="rm-home-featured"', false)
            ->assertSee('id="rm-home-added"', false)
            ->assertSee('id="rm-home-releases"', false)
            ->assertSee('id="rm-home-random"', false)
            ->assertSee('class="rm-home-game-card"', false)
            ->assertSee('/games/'.$public['game'].'/screenshot/preview/1/240', false)
            ->assertSee('Synthetic Public Game')
            ->assertDontSee('Synthetic Restricted Game')
            ->assertDontSee('Home Hidden Fixture');

        foreach (['disable_widget_cdc', 'disable_widget_gamesadded', 'disable_widget_gamesreleased', 'disable_widget_alltimetop'] as $setting) {
            $this->actingAs($owner)->post('/user_settings/change/'.$setting.'/1')->assertRedirect(route('user-settings'));
        }
        $this->get('/')->assertOk()
            ->assertDontSee('id="rm-home-featured"', false)
            ->assertDontSee('id="rm-home-added"', false)
            ->assertDontSee('id="rm-home-releases"', false)
            ->assertDontSee('id="rm-home-classics"', false)
            ->assertSee('id="rm-home-random"', false);
        $this->actingAs($other)->get('/')->assertOk()
            ->assertSee('id="rm-home-featured"', false)
            ->assertSee('id="rm-home-added"', false)
            ->assertSee('id="rm-home-releases"', false)
            ->assertDontSee('Synthetic Restricted Game');
        $this->post('/user_settings/nsfw', ['show_nsfw' => 1])->assertRedirect();
        $this->get('/')->assertOk()->assertSee('Synthetic Restricted Game')->assertDontSee('Home Hidden Fixture');
    }

    public function test_empty_catalog_omits_empty_discovery_sections(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="rm-home-title"', false)
            ->assertDontSee('id="rm-home-added"', false)
            ->assertDontSee('id="rm-home-releases"', false)
            ->assertDontSee('id="rm-home-featured"', false)
            ->assertDontSee('id="rm-home-random"', false)
            ->assertDontSee('id="rm-home-classics"', false)
            ->assertDontSee('id="rm-home-month"', false);
        foreach (['en', 'es'] as $locale) {
            $this->assertSame(array_keys(require lang_path('de/home.php')), array_keys(require lang_path($locale.'/home.php')));
        }
    }
}
