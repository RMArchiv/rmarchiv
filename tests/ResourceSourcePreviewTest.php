<?php
declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ResourceSourcePreviewTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $owner,string $path,string $type='scripts',string $kind='archive'): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>$type,'cat'=>'fixture','user_id'=>$owner,'title'=>'Synthetic source',
            'desc_md'=>'','desc_html'=>'','content_type'=>$kind,'content_path'=>$path,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function test_explicit_preview_is_inert_and_preserves_original(): void
    {
        $owner=ArchiveFixtures::account('source-preview-owner');
        $disk=Storage::disk('local');
        $source="const x = '<script id=\"fixture-execution\">alert(1)</script>';\r\n// &lt; & \" quoted\r\nreturn x;\n";
        $disk->put('resources/fixture.js',$source);
        $id=$this->resource($owner->id,'resources/fixture.js');
        $url='/resources/scripts/fixture/'.$id;
        $this->get($url)->assertOk()->assertSee('data-resource-source-enable',false)->assertDontSee('fixture-execution');
        $this->get($url.'?source_preview[]=1')->assertOk()->assertDontSee('fixture-execution');
        $r=$this->get($url.'?source_preview=1')->assertOk()->assertSee('data-resource-source',false)
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
            ->assertHeader('X-Content-Type-Options','nosniff')->assertSee('<strong class="text-primary">const</strong>',false)
            ->assertDontSee('<script id="fixture-execution">',false)
            ->assertSee('/storage/resources/fixture.js');
        $dom=new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());
        $xp=new \DOMXPath($dom);
        $nodes=$xp->query('//code[@data-resource-source]');
        $this->assertSame(1,$nodes->length);
        $this->assertSame(str_replace("\r\n","\n",$source),$nodes->item(0)->textContent);
        $this->assertSame(0,$xp->query('//code[@data-resource-source]//script')->length);
        $this->get('/storage/resources/fixture.js')->assertOk()->assertDownload('fixture.js');
        $this->assertSame($source,$disk->get('resources/fixture.js'));
        DB::table('resources')->where('id',$id)->update(['content_type'=>'url']);
        $this->get($url.'?source_preview=1')->assertOk()->assertSee('data-resource-source-unavailable',false)->assertDontSee('fixture-execution');
        DB::table('resources')->where('id',$id)->delete();
        $this->get($url.'?source_preview=1')->assertNotFound();
    }

    public function test_only_bounded_utf8_text_in_canonical_script_records_is_previewed(): void
    {
        $owner=ArchiveFixtures::account('source-preview-bounds');
        $disk=Storage::disk('local');
        foreach(['txt'=>"Grüße\nplain", 'rb'=>"def hello\nend", 'lua'=>"local x = true"] as $ext=>$body){
            $path='resources/source.'.$ext;
            $disk->put($path,"\xEF\xBB\xBF".$body);
            $id=$this->resource($owner->id,$path);
            $r=$this->get('/resources/scripts/fixture/'.$id.'?source_preview=1')->assertOk()->assertSee('data-resource-source',false);
            $tokens=$r->viewData('sourcePreview')['tokens'];
            $this->assertSame($body,implode('',array_column($tokens,'text')));
            $this->assertSame($ext!=='txt',in_array(true,array_column($tokens,'keyword'),true));
        }
        foreach(['binary.txt'=>"a\0b",'invalid.txt'=>"\xff",'bidi.js'=>"const \u{202e} x",
            'control.txt'=>"a\x1bb",'big.txt'=>str_repeat('a',65537),'lines.txt'=>str_repeat("a\n",1000),
            'empty.txt'=>'','zip.zip'=>'not a preview','html.html'=>'<script>test</script>'] as $name=>$body){
            $path='resources/'.$name;$disk->put($path,$body);
            $id=$this->resource($owner->id,$path);
            $this->get('/resources/scripts/fixture/'.$id.'?source_preview=1')->assertOk()
                ->assertSee('data-resource-source-unavailable',false)->assertDontSee('<code data-resource-source>',false);
        }
        $disk->put('games/private.txt','PRIVATE_FIXTURE_MARKER');
        symlink($disk->path('games/private.txt'),$disk->path('resources/link.txt'));
        foreach(['resources/link.txt','resources/missing.txt','games/private.txt','resources/../games/private.txt',
            'resources/%2e%2e.txt','https://example.invalid/fixture.txt'] as $path){
            $id=$this->resource($owner->id,$path);
            $this->get('/resources/scripts/fixture/'.$id.'?source_preview=1')->assertOk()->assertSee('data-resource-source-unavailable',false)
                ->assertDontSee('PRIVATE_FIXTURE_MARKER');
        }
        $disk->put('resources/dense.js',str_repeat('const ',5000));
        $id=$this->resource($owner->id,'resources/dense.js');
        $r=$this->get('/resources/scripts/fixture/'.$id.'?source_preview=1')->assertOk();
        $this->assertCount(1,$r->viewData('sourcePreview')['tokens']);
        $this->assertSame(str_repeat('const ',5000),$r->viewData('sourcePreview')['tokens'][0]['text']);
        $id=$this->resource($owner->id,'resources/source.txt','tools');
        $this->get('/resources/tools/fixture/'.$id.'?source_preview=1')->assertOk()->assertDontSee('<code data-resource-source>',false);
    }
}
