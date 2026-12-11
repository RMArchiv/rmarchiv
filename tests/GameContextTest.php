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
            ->assertSee('data-history-entry="'.$first.'"',false)->assertSee('data-history-entry="'.$changed.'"',false)
            ->assertSee('data-history-entry="'.$other.'"',false)->assertSee(__('game_context.other_event'))
            ->assertSee(__('history_ui.fields.title'))->assertSee(__('history_ui.fields.website_url'))
            ->assertDontSee('PRIVATE_CONTEXT_EVENT')->assertDontSee('secret_field')
            ->assertDontSee('OLD_PRIVATE_CONTEXT')->assertDontSee('NEW_PRIVATE_CONTEXT')->assertDontSee('PRIVATE_CONTEXT_URL');
        $this->get('/games/'.$restricted['game'])->assertNotFound();
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/games/'.$restricted['game'])->assertOk()->assertViewHas('historyPreview',fn($entries)=>$entries->count()===1);
        $this->post('/user_settings/nsfw',['show_nsfw'=>0])->assertRedirect();
        $this->get('/games/'.$restricted['game'])->assertNotFound();
    }

    public function test_contribution_context_preserves_valid_entries_and_handles_broken_relations(): void
    {
        $owner=ArchiveFixtures::account('contribution-context-owner');
        $entry=ArchiveFixtures::game($owner);
        $game=$entry['game'];
        $page=DB::table('award_pages')->insertGetId([
            'title'=>'Valid award organizer','short'=>'fixture','website_url'=>'','user_id'=>$owner->id,
        ]);
        $cat=DB::table('award_cats')->insertGetId([
            'title'=>'Valid award category','award_page_id'=>$page,'year'=>2020,'month'=>1,'user_id'=>$owner->id,
        ]);
        $sub=DB::table('award_subcats')->insertGetId([
            'title'=>'Valid award subcategory','desc_html'=>'','desc_md'=>'','cat_id'=>$cat,'page_id'=>$page,
        ]);
        $base=['game_id'=>$game,'developer_id'=>0,'award_cat_id'=>$cat,'award_page_id'=>$page,
            'award_subcat_id'=>$sub,'user_id'=>$owner->id,'place'=>1,'description'=>''];
        $valid=DB::table('games_awards')->insertGetId($base);
        $missing=DB::table('games_awards')->insertGetId(array_replace($base,[
            'award_cat_id'=>999999,'award_page_id'=>999999,'award_subcat_id'=>999999,'place'=>2,
        ]));
        $withdrawn=DB::table('games_awards')->insertGetId(array_replace($base,['deleted_at'=>now()]));
        $badSub=DB::table('award_subcats')->insertGetId([
            'title'=>'Wrong unrelated subcategory','desc_html'=>'','desc_md'=>'','cat_id'=>999999,'page_id'=>$page,
        ]);
        $mismatch=DB::table('games_awards')->insertGetId(array_replace($base,['award_subcat_id'=>$badSub,'place'=>3]));
        $deletedPage=DB::table('award_pages')->insertGetId([
            'title'=>'Withdrawn organizer label','short'=>'deleted','website_url'=>'','user_id'=>$owner->id,'deleted_at'=>now(),
        ]);
        $deleted=DB::table('games_awards')->insertGetId(array_replace($base,['award_page_id'=>$deletedPage,'place'=>2]));
        $type=DB::table('user_credit_types')->insertGetId(['title'=>'Valid contribution role']);
        $credit=DB::table('user_credits')->insertGetId(['game_id'=>$game,'user_id'=>$owner->id,'credit_type_id'=>$type]);
        $orphan=DB::table('user_credits')->insertGetId(['game_id'=>$game,'user_id'=>999999,'credit_type_id'=>$type]);
        $unknown=DB::table('user_credits')->insertGetId(['game_id'=>$game,'user_id'=>$owner->id,'credit_type_id'=>999999]);
        $before=DB::table('games_awards')->where('game_id',$game)->orderBy('id')->get()->toJson();
        $credits=DB::table('user_credits')->where('game_id',$game)->orderBy('id')->get()->toJson();
        $response=$this->get('/games/'.$game)->assertOk()
            ->assertSee('Valid award organizer')->assertSee('Valid award category')->assertSee('Valid award subcategory')
            ->assertSee('Valid contribution role')->assertDontSee('Wrong unrelated subcategory')
            ->assertDontSee('Withdrawn organizer label')->assertSee(__('game_context.award_unavailable'))
            ->assertSee(__('game_context.contributor_unknown'))->assertSee(__('game_context.credit_type_unknown'));
        $dom=new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xp=new \DOMXPath($dom);
        $this->assertSame(1,$xp->query('//*[@data-context-award="'.$valid.'"]//a[@href="'.url('awards',$cat).'"]')->length);
        foreach ([$missing,$mismatch,$deleted] as $id) {
            $this->assertSame(1,$xp->query('//*[@data-context-award="'.$id.'"]')->length);
            $this->assertSame(0,$xp->query('//*[@data-context-award="'.$id.'"]//a')->length);
        }
        $this->assertSame(0,$xp->query('//*[@data-context-award="'.$withdrawn.'"]')->length);
        $this->assertSame(1,$xp->query('//*[@data-context-credit="'.$credit.'"]//a[@href="'.url('users',$owner->id).'"]')->length);
        $this->assertSame(0,$xp->query('//*[@data-context-credit="'.$orphan.'"]//a|//*[@data-context-credit="'.$orphan.'"]//img')->length);
        $this->assertSame(1,$xp->query('//*[@data-context-credit="'.$unknown.'"]//a')->length);
        $this->assertSame($before,DB::table('games_awards')->where('game_id',$game)->orderBy('id')->get()->toJson());
        $this->assertSame($credits,DB::table('user_credits')->where('game_id',$game)->orderBy('id')->get()->toJson());
    }

    public function test_orphaned_credits_render_both_localized_fallbacks_without_leaking_ids(): void
    {
        $owner = ArchiveFixtures::account('credit-fallback-owner');
        $entry = ArchiveFixtures::game($owner);
        DB::table('user_credits')->insert([
            ['game_id' => $entry['game'], 'user_id' => 2147483000, 'credit_type_id' => 1,
                'created_at' => now(), 'updated_at' => now()],
            ['game_id' => $entry['game'], 'user_id' => $owner->id, 'credit_type_id' => 2147483000,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $previousLanguage = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null;
        try {
            foreach (['de', 'en', 'es'] as $locale) {
                $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $locale;
                $response = $this->get('/games/'.$entry['game'])->assertOk()
                ->assertSee(__('game_context.contributor_unknown'))
                ->assertSee(__('game_context.credit_type_unknown'))
                ->assertDontSee('2147483000');
            $dom = new \DOMDocument();
            @$dom->loadHTML($response->getContent());
            $xpath = new \DOMXPath($dom);
            $this->assertSame(2, $xpath->query('//*[@data-context-credit]')->length);
            $this->assertSame(0, $xpath->query('//*[@data-context-credit][.//span[@data-context-credit-unknown]]//a|//*[@data-context-credit][.//span[@data-context-credit-unknown]]//img')->length);
            $this->assertSame(1, $xpath->query('//*[@data-context-credit][.//span[@data-context-credit-unknown]]')->length);
                $this->assertSame(1, $xpath->query('//*[@data-context-credit]//a')->length);
            }
        } finally {
            if ($previousLanguage === null) unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
            else $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $previousLanguage;
        }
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
