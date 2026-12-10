<?php
declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_filters_match_only_recorded_public_names_and_content_types(): void
    {
        $a=ArchiveFixtures::account('asset-contributor-%_A');
        $b=ArchiveFixtures::account('asset-contributor-XYA');
        $private=ArchiveFixtures::account('unlisted-account');
        $create=fn($user,$type,$cat,$kind)=>DB::table('resources')->insertGetId([
            'type'=>$type,'cat'=>$cat,'user_id'=>$user,'title'=>'Fixture resource',
            'desc_md'=>'','desc_html'=>'','content_type'=>$kind,'content_path'=>'fixture-private-path',
            'created_at'=>'2020-01-01 10:00:00','updated_at'=>'2020-01-01 10:00:00',
        ]);
        $ids=[];
        for($i=0;$i<28;$i++)$ids[]=$create($a->id,'gfx','tiles','image');
        $other=$create($b->id,'gfx','tiles','image');
        $otherCat=$create($a->id,'gfx','charset','image');
        $otherType=$create($a->id,'tools','fixture','image');
        $audio=$create($a->id,'gfx','tiles','audio');
        $missing=$create(999999,'gfx','tiles','image');
        $q=http_build_query(['content_type'=>'image','contributor'=>'%_A','sort'=>'title','direction'=>'asc']);
        $path='/resources/gfx/tiles?'.$q;
        $list=$this->get($path)->assertOk()->assertSee('value="%_A"',false)->assertDontSee('fixture-private-path');
        $grid=$this->get($path.'&view=grid')->assertOk()->assertDontSee('fixture-private-path');
        foreach([$list,$grid] as $response){
            $rows=$response->viewData('resources');
            $this->assertSame(28,$rows->total());
            $this->assertSame(array_slice($ids,0,25),$rows->pluck('resid')->all());
            parse_str(parse_url($rows->nextPageUrl(),PHP_URL_QUERY),$next);
            $this->assertSame('%_A',$next['contributor']);
            $this->assertSame('image',$next['content_type']);
            $this->assertSame('title',$next['sort']);
        }
        $this->assertSame(array_slice($ids,25),$this->get($path.'&view=grid&page=2')->assertOk()->viewData('resources')->pluck('resid')->all());
        $this->assertSame(30,$this->get('/resources?'.$q)->assertOk()->viewData('resources')->total());
        $this->assertSame(29,$this->get('/resources/gfx?'.$q)->assertOk()->viewData('resources')->total());
        $this->assertSame([$audio],$this->get('/resources/gfx/tiles?content_type=audio')->assertOk()->viewData('resources')->pluck('resid')->all());
        $this->assertSame(31,$this->get('/resources/gfx/tiles')->assertOk()->viewData('resources')->total());
        $this->assertSame(0,$this->get('/resources?contributor='.rawurlencode($a->email))->assertOk()->viewData('resources')->total());
        $this->assertSame(0,$this->get('/resources?contributor=unlisted-account')->assertOk()->viewData('resources')->total());
        $this->assertSame(0,$this->get('/resources?contributor='.rawurlencode("' OR 1=1 --"))->assertOk()->viewData('resources')->total());
        $this->get('/resources?content_type=video&view=grid')->assertOk()->assertSee('data-state="empty"',false);
        foreach(['content_type[]=image','content_type=unknown','contributor[]=x','contributor=%00','contributor=%FF','contributor='.str_repeat('x',256)] as $invalid){
            $this->get('/resources?'.$invalid)->assertStatus(422);
        }
        foreach(['url','video','archive'] as $kind) {
            $id=$create($b->id,'tools','fixture',$kind);
            $this->assertSame([$id],$this->get('/resources?content_type='.$kind.'&view=grid')->assertOk()->viewData('resources')->pluck('resid')->all());
        }
        $this->assertDatabaseCount('resources',36);
    }
}
