<?php
declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceRightsMetadataTest extends TestCase
{
    use RefreshDatabase;

    public function test_unrecorded_rights_are_explicit_and_never_inferred_from_legacy_fields(): void
    {
        $owner=ArchiveFixtures::account('fixture-asset-contributor');
        $ids=[];
        foreach(['gfx','sfx','scripts','tools'] as $type){
            $ids[$type]=DB::table('resources')->insertGetId([
                'type'=>$type,'cat'=>'fixture','user_id'=>$owner->id,
                'title'=>'MIT RPG Maker synthetic fixture',
                'desc_md'=>'Unverified description: public domain by example author.',
                'desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        foreach(['/resources','/resources/gfx','/resources/gfx/fixture','/resources/sfx','/resources/sfx/fixture','/resources/scripts','/resources/scripts/fixture','/resources/tools','/resources/tools/fixture'] as $path){
            foreach(['list','grid'] as $mode){
                $r=$this->get($path.'?view='.$mode)->assertOk();
                $dom=new \DOMDocument();
                @$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());
                $xp=new \DOMXPath($dom);
                $this->assertSame($r->viewData('resources')->count(),$xp->query('//*[@data-resource-id]//*[@data-resource-license="unknown"]')->length);
                $this->assertSame(0,$xp->query('//*[@data-resource-license and @data-resource-license!="unknown"]')->length);
            }
        }
        foreach($ids as $type=>$id){
            $r=$this->get('/resources/'.$type.'/fixture/'.$id)->assertOk()
                ->assertSee('data-resource-maker="unknown"',false)
                ->assertSee('data-resource-creator="unknown"',false)
                ->assertSee('data-resource-license="unknown"',false)
                ->assertSee('data-resource-rights-hint',false)
                ->assertSee($owner->name)
                ->assertSee('https://example.invalid/fixture');
            $dom=new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());
            $xp=new \DOMXPath($dom);
            foreach(['maker','creator','license'] as $field){
                $node=$xp->query('//*[@data-resource-'.$field.'="unknown"]')->item(0);
                $this->assertNotNull($node);
                $this->assertStringNotContainsString($owner->name,$node->textContent);
                $this->assertStringNotContainsString('MIT',$node->textContent);
                $this->assertStringNotContainsString('public domain',$node->textContent);
            }
        }
        $this->assertDatabaseCount('resources',4);
        $this->assertDatabaseHas('resources',['id'=>$ids['gfx'],'user_id'=>$owner->id,'title'=>'MIT RPG Maker synthetic fixture']);
    }
}
