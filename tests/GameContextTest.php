<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class GameContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_sections_preserve_history_and_do_not_infer_compatibility(): void
    {
        $owner = ArchiveFixtures::account('context-owner');
        $game = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner,true);
        $base = ['subject_type'=>Game::class,'subject_id'=>$game['game'],'description'=>'created',
            'created_at'=>'2020-01-01 10:00:00','updated_at'=>'2020-01-01 10:00:00'];
        $first = DB::table('activity_log')->insertGetId($base);
        $second = DB::table('activity_log')->insertGetId($base);
        $changed = DB::table('activity_log')->insertGetId(array_replace($base,[
            'description'=>'updated','causer_type'=>\App\Models\User::class,'causer_id'=>$owner->id,
            'properties'=>json_encode(['old'=>['title'=>'OLD_PRIVATE_CONTEXT','subtitle'=>'unchanged','secret_field'=>'a'],
                'attributes'=>['title'=>'NEW_PRIVATE_CONTEXT','subtitle'=>'unchanged','secret_field'=>'b','website_url'=>'PRIVATE_CONTEXT_URL']]),
        ]));
        $other = DB::table('activity_log')->insertGetId(array_replace($base,['description'=>'PRIVATE_CONTEXT_EVENT']));
        DB::table('activity_log')->insert(array_replace($base,['subject_id'=>$restricted['game'],'description'=>'restored']));
        DB::table('activity_log')->insert(array_replace($base,['subject_type'=>\App\Models\Developer::class,'description'=>'restored']));
        $page=$this->get('/games/'.$game['game'])->assertOk()
            ->assertViewHas('historyPreview',fn($entries)=>$entries->pluck('id')->all()===[$other,$changed,$second])
            ->assertSee('data-history-preview="'.$other.'"',false)
            ->assertSee('data-history-preview="'.$changed.'"',false)
            ->assertDontSee('data-history-preview="'.$first.'"',false)
            ->assertSee(__('game_context.other_event'))->assertSee(__('history_ui.fields.title'))
            ->assertSee(__('history_ui.fields.website_url'))->assertDontSee('secret_field')
            ->assertDontSee('OLD_PRIVATE_CONTEXT')->assertDontSee('NEW_PRIVATE_CONTEXT')
            ->assertDontSee('PRIVATE_CONTEXT_EVENT')->assertDontSee('PRIVATE_CONTEXT_URL')
            ->assertSee(route('history.game.index',$game['game']),false);
        $dom=new \DOMDocument();
        @$dom->loadHTML($page->getContent());
        $xp=new \DOMXPath($dom);
        foreach (['overview','downloads','description','contributions','compatibility','related','history','comments'] as $name){
            $id='game-'.$name;
            $this->assertSame(1,$xp->query('//*[@id="'.$id.'"]')->length);
            $this->assertSame(1,$xp->query('//nav[contains(@class,"rm-game-section-nav")]//a[@href="#'.$id.'"]')->length);
            $this->assertSame('-1',$xp->query('//*[@id="'.$id.'"]')->item(0)->getAttribute('tabindex'));
        }
        $this->assertSame(3,$xp->query('//*[@data-compatibility-status="unknown"]')->length);
        $this->assertSame(0,$xp->query('//*[@id="game-compatibility"]//a')->length);
        $this->get(route('history.game.index',$game['game']))->assertOk()
            ->assertSee('data-history-entry="'.$first.'"',false)->assertSee('data-history-entry="'.$changed.'"',false);
        $this->get('/games/'.$restricted['game'])->assertNotFound();
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/games/'.$restricted['game'])->assertOk()->assertViewHas('historyPreview',fn($entries)=>$entries->count()===1);
        $this->post('/user_settings/nsfw',['show_nsfw'=>0])->assertRedirect();
        $this->get('/games/'.$restricted['game'])->assertNotFound();
    }

    public function test_empty_and_legacy_history_have_safe_fallbacks(): void
    {
        $owner=ArchiveFixtures::account('context-empty-owner');
        $game=ArchiveFixtures::game($owner);
        $this->get('/games/'.$game['game'])->assertOk()->assertSee('data-history-empty',false)
            ->assertSee('data-full-history',false);
        DB::table('activity_log')->insert([
            'subject_type'=>Game::class,'subject_id'=>$game['game'],'description'=>'updated',
            'properties'=>json_encode(['old'=>null,'attributes'=>['title'=>'LEGACY_CONTEXT_PRIVATE']]),
            'created_at'=>now(),'updated_at'=>now()
        ]);
        $this->get('/games/'.$game['game'])->assertOk()->assertSee(__('history_ui.fields_unavailable'))
            ->assertDontSee('LEGACY_CONTEXT_PRIVATE');
    }
}
