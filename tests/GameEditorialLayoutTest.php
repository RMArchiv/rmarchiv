<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class GameEditorialLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_detail_sections_preserve_download_access_and_editor_permissions(): void
    {
        $member = ArchiveFixtures::account('editorial-member');
        $game = ArchiveFixtures::game($member);
        $path = '/games/'.$game['game'];
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>'games/editorial-fixture.zip']);
        \Illuminate\Support\Facades\Storage::disk('local')->put('games/editorial-fixture.zip', ArchiveFixtures::zipBytes('synthetic editorial fixture'));
        $this->get($path)->assertOk()
            ->assertSee('rm-game-heading', false)
            ->assertSee('href="#game-downloads"', false)
            ->assertSee('id="game-description"', false)
            ->assertSee('id="game-comments"', false)
            ->assertSee('/games/download/'.$game['file'].'/')
            ->assertDontSee(route('games.edit', ['game' => $game['game']]));
        DB::table('games_files')->where('id', $game['file'])->update(['forbidden' => 1, 'reason' => 'Fixture restriction']);
        $this->get($path)->assertOk()
            ->assertSee('Fixture restriction')
            ->assertSee('data-state="forbidden"', false)
            ->assertDontSee('/games/download/'.$game['file'].'/');
        $this->actingAs($member)->get($path.'/edit')->assertForbidden();
        $this->get($path)->assertOk()->assertDontSee(route('games.edit', ['game' => $game['game']]));
    }

    public function test_editor_form_preserves_input_and_links_validation_to_unique_fields(): void
    {
        $editor = ArchiveFixtures::account('editorial-editor', 'editorial-role');
        $role = DB::table('user_roles')->where('name', 'editorial-role')->value('id');
        $permission = DB::table('user_permissions')->where('name', 'create-games')->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name' => 'create-games']);
        DB::table('user_permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
        $game = ArchiveFixtures::game($editor);
        $path = '/games/'.$game['game'];
        $model = DB::table('games')->where('id', $game['game'])->first();
        $this->actingAs($editor->fresh())->get($path.'/edit')->assertOk()
            ->assertSee('id="edit-general"', false)
            ->assertSee('id="subtitle"', false)
            ->assertSee('for="subtitle"', false);
        $this->from($path.'/edit')->put($path, [
            'title' => '', 'subtitle' => 'Retained subtitle',
            'maker' => $model->maker_id, 'language' => 'en',
            'releasedate_day' => 15, 'releasedate_month' => 6, 'releasedate_year' => 2005,
            'msg' => 'Retained description', 'websiteurl' => 'https://example.invalid/',
            'license' => $model->license_id,
        ])->assertRedirect(url($path.'/edit'))->assertSessionHasErrors('title');
        $response = $this->get($path.'/edit')->assertOk()
            ->assertSee('Retained subtitle')->assertSee('Retained description')
            ->assertSee('https://example.invalid/')
            ->assertSee('aria-describedby="title-error"', false)
            ->assertSee('id="title-error"', false);
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xp = new \DOMXPath($dom);
        $this->assertSame(1, $xp->query('//*[@id="title"]')->length);
        $this->assertSame(1, $xp->query('//*[@id="subtitle"]')->length);
        $this->assertSame('15', $xp->query('//select[@id="releasedate_day"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame('6', $xp->query('//select[@id="releasedate_month"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame('2005', $xp->query('//select[@id="releasedate_year"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertDatabaseHas('games', ['id' => $game['game'], 'title' => $model->title, 'subtitle' => $model->subtitle]);
    }
}
