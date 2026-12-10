<?php
declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_and_grid_share_order_totals_and_scoped_pagination(): void
    {
        $owner=ArchiveFixtures::account('resource-list-owner');
        $ids=[];
        foreach(range(1,28) as $i) {
            $ids[]=DB::table('resources')->insertGetId([
                'type'=>'gfx','cat'=>'tiles','user_id'=>$owner->id,'title'=>'Same fixture title',
                'desc_md'=>'Not a listing field','desc_html'=>'<p>Not a listing field</p>',
                'content_type'=>'image','content_path'=>'private-fixture-path.png',
                'created_at'=>'2020-01-01 10:00:00','updated_at'=>'2020-01-01 10:00:00',
            ]);
        }
        foreach(['sfx','scripts','tools'] as $type)DB::table('resources')->insert([
            'type'=>$type,'cat'=>'fixture','user_id'=>$owner->id,'title'=>'Other '.$type,
            'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
            'created_at'=>'2020-01-01 10:00:00','updated_at'=>'2020-01-01 10:00:00',
        ]);
        DB::table('comments')->insert([
            'content_type'=>'resource','content_id'=>$ids[0],'user_id'=>$owner->id,
            'comment_md'=>'fixture','comment_html'=>'fixture','vote_up'=>1,'vote_down'=>0,
            'deleted'=>0,'delete_reason'=>'','created_at'=>now(),'updated_at'=>now(),
        ]);
        foreach(['/resources','/resources/gfx','/resources/gfx/tiles','/resources/sfx','/resources/sfx/fixture','/resources/scripts','/resources/scripts/fixture','/resources/tools','/resources/tools/fixture'] as $path) {
            foreach(['title','created_at','upvotes','rating','comments'] as $sort) {
                $url=$path.'?sort='.$sort.'&direction=asc';
                $list=$this->get($url)->assertOk()->assertSee('data-resource-layout="list"',false);
                $grid=$this->get($url.'&view=grid')->assertOk()->assertSee('data-resource-layout="grid"',false)
                    ->assertDontSee('private-fixture-path.png')->assertDontSee('https://example.invalid/fixture')
                    ->assertDontSee('Not a listing field');
                $a=$list->viewData('resources');$b=$grid->viewData('resources');
                $this->assertSame($a->total(),$b->total());
                $this->assertSame($a->pluck('resid')->all(),$b->pluck('resid')->all());
                $this->assertSame($a->pluck('voteup')->all(),$b->pluck('voteup')->all());
            }
        }
        foreach(array_keys(\App\Http\Controllers\ResourceController::LIST_SORTS) as $sort) {
            foreach(['asc','desc'] as $direction) {
                $url='/resources?sort='.$sort.'&direction='.$direction;
                $list=$this->get($url)->assertOk()->viewData('resources');
                $grid=$this->get($url.'&view=grid')->assertOk()->viewData('resources');
                $this->assertSame($list->pluck('resid')->all(),$grid->pluck('resid')->all());
                $this->assertSame($list->total(),$grid->total());
            }
        }
        $first=$this->get('/resources/gfx/tiles?sort=title&direction=asc')->assertOk()->viewData('resources');
        $second=$this->get('/resources/gfx/tiles?sort=title&direction=asc&page=2&view=grid')->assertOk()->viewData('resources');
        $this->assertSame(array_slice($ids,0,25),$first->pluck('resid')->all());
        $this->assertSame(array_slice($ids,25),$second->pluck('resid')->all());
        $this->assertSame(28,$second->total());
        $this->get('/resources/gfx/absent?view=grid')->assertOk()->assertSee('data-state="empty"',false);
        $this->get('/resources?sort[]=bad&direction[]=bad&view[]=grid')->assertOk()->assertSee('data-resource-layout="list"',false);
        $this->get('/resources?sort=title&direction=ASC')->assertOk()->assertSee('aria-sort="ascending"',false);
        $this->assertDatabaseCount('resources',31);
        $this->assertDatabaseCount('comments',1);
    }
}
