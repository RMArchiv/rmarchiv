<?php
declare(strict_types=1);
namespace Tests;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class InternalQaVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_classification_respects_roles_and_public_api(): void
    {
        $member=ArchiveFixtures::account('qa-member');
        $admin=ArchiveFixtures::account('qa-admin','admin');
        $owner=ArchiveFixtures::account('qa-owner','owner');
        $qa=ArchiveFixtures::game($owner);
        $public=ArchiveFixtures::game($owner);
        $title='QAInternalUniqueFixture';
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1,'title'=>$title]);
        $this->assertFalse(Game::findOrFail($public['game'])->internal_qa);
        $model=Game::findOrFail($qa['game']);
        $model->fill(['internal_qa'=>false]);
        $this->assertTrue($model->internal_qa);
        $detail='/games/'.$qa['game'];
        $search='/search/title/asc/'.$title;
        foreach ([null,$member,$admin,$owner] as $actor) {
            if ($actor) $this->actingAs($actor);
            $staff=$actor && $actor->hasRole(['admin','owner']);
            foreach (['/games',$search,'/ac_games/'.$title] as $path) {
                $response=$this->get($path)->assertOk();
                // Search forms echo the search term, so use the result count/model
                // for search and the title for catalog and autocomplete.
                if ($path===$search) {
                    $this->assertSame(0, $response->viewData('games')->total());
                } else {
                    $response->assertDontSee($title);
                }
            }
            $archive=$this->get('/staff/archive?q='.$title);
            if ($staff) $archive->assertOk()->assertSee('data-staff-game="'.$qa['game'].'"',false)->assertHeader('Cache-Control','no-store, private');
            else $archive->assertNotFound();
            $this->getJson('/ac_search_new/'.$title.'?category=games')->assertOk()->assertExactJson([]);
            $this->getJson('/api/staff/archive')->assertNotFound();
            $this->getJson('/api/v3/staff/archive')->assertNotFound();
            $response=$this->get($detail);
            if ($staff) $response->assertOk()->assertSee($title)->assertHeader('Cache-Control','no-store, private');
            else $response->assertNotFound();
            foreach (['/api/games','/api/v2/games','/api/v3/games','/api/client/games/0'] as $path) {
                $this->getJson($path)->assertOk()->assertDontSee($title);
            }
            foreach (['/api/games/','/api/v3/games/'] as $path) {
                $this->getJson($path.$qa['game'])->assertNotFound();
            }
        }
        foreach ([['is_banned'=>1],['is_banned'=>0,'deleted_at'=>now()],['deleted_at'=>null,'nsfw'=>1]] as $change) {
            DB::table('games')->where('id',$qa['game'])->update($change);
            foreach ([$admin,$owner] as $actor) {
                $this->actingAs($actor)->get($detail)->assertNotFound();
            }
        }
    }
}
