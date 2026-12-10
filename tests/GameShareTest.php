<?php

declare(strict_types=1);

namespace Tests;

use App\Support\HistoricalGameLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class GameShareTest extends TestCase
{
    use RefreshDatabase;

    private function xpath($response): \DOMXPath
    {
        $dom=new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        return new \DOMXPath($dom);
    }

    public function test_historical_url_shape_and_legacy_www(): void
    {
        foreach (['https://example.invalid/path?a=1&b=2#old','http://example.invalid:8080/old','https://xn--bcher-kva.example/'] as $url) {
            $this->assertSame($url,HistoricalGameLinks::httpUrl($url));
        }
        $this->assertSame('http://www.example.invalid/old',HistoricalGameLinks::httpUrl(' www.example.invalid/old '));
        foreach (['javascript:alert(1)','data:text/html,test','file:///tmp/fixture','//example.invalid','https://user@example.invalid/',
            'https://user:pass@example.invalid/','https://example.invalid\\@other.invalid','https://example.invalid/'.chr(10),
            'http://127.0.0.1/','http://192.168.1.1/','http://localhost/','http://0x7f000001/','http://foo.local/',
            'https://example.invalid:99999/','https://example.invalid/a b','https://example.invalid%2fother.invalid/'] as $url) {
            $this->assertNull(HistoricalGameLinks::httpUrl($url),$url);
        }
    }

    public function test_share_uses_configured_origin_canonical_id_and_public_metadata_only(): void
    {
        config(['app.url'=>'https://dev.rmarchiv.de']);
        $owner=ArchiveFixtures::account('share-owner');
        $entry=ArchiveFixtures::game($owner);
        $id=$entry['game'];
        DB::table('games')->where('id',$id)->update([
            'title'=>'Synthetic & "Share"','subtitle'=>'Fixture subtitle',
            'desc_md'=>'PRIVATE_SHARE_MARKDOWN','website_url'=>'www.example.invalid/old',
            'makerpendium_article'=>'javascript:PRIVATE_HISTORICAL_FIXTURE','atelier_id'=>123,
        ]);
        $path='screenshots/share-fixture.png';
        $file=UploadedFile::fake()->image('fixture.png',320,240);
        Storage::disk('local')->put($path,file_get_contents($file->getRealPath()));
        DB::table('screenshots')->insert(['game_id'=>$id,'user_id'=>$owner->id,'screenshot_id'=>1,'filename'=>$path,'created_at'=>now(),'updated_at'=>now()]);
        $response=$this->get('https://dev.rmarchiv.de/games/'.$id.'?tracking=PRIVATE_SHARE_QUERY')->assertOk()
            ->assertHeader('X-Robots-Tag','noindex, nofollow');
        $xp=$this->xpath($response);
        $canonical='https://dev.rmarchiv.de/games/'.$id;
        foreach(['//link[@rel="canonical"]/@href','//meta[@property="og:url"]/@content','//*[@data-share-url]/@value'] as $q){
            $this->assertSame(1,$xp->query($q)->length);
            $this->assertSame($canonical,$xp->query($q)->item(0)->nodeValue);
        }
        $this->assertSame('Synthetic & "Share"',$xp->query('//meta[@property="og:title"]/@content')->item(0)->nodeValue);
        foreach (['//meta[@property="og:description"]','//meta[@name="twitter:description"]','//meta[@name="description"]'] as $q){
            $this->assertSame(1,$xp->query($q)->length);
            $this->assertStringContainsString('Fixture subtitle',$xp->query($q)->item(0)->getAttribute('content'));
            $this->assertStringNotContainsString('PRIVATE_',$xp->query($q)->item(0)->getAttribute('content'));
        }
        $image=$canonical.'/screenshot/preview/1/480';
        foreach (['//meta[@property="og:image"]','//meta[@name="twitter:image"]'] as $q){
            $this->assertSame(1,$xp->query($q)->length);
            $this->assertSame($image,$xp->query($q)->item(0)->getAttribute('content'));
        }
        $this->get($image)->assertOk()->assertHeader('Content-Type','image/jpeg');
        $this->assertSame(2,$xp->query('//*[@data-historical-link]')->length);
        $this->assertSame('http://www.example.invalid/old',$xp->query('//*[@data-historical-kind="website"]//a')->item(0)->getAttribute('href'));
        $this->assertSame('http://www.rpg-atelier.net/index.php?site=showgame&gid=123',$xp->query('//*[@data-historical-kind="atelier"]//a')->item(0)->getAttribute('href'));
        $this->assertSame(1,$xp->query('//*[@data-historical-invalid]')->length);
        foreach ($xp->query('//*[@data-historical-link]') as $link){
            $this->assertSame('noopener noreferrer',$link->getAttribute('rel'));
            $this->assertSame('no-referrer',$link->getAttribute('referrerpolicy'));
        }
        $response->assertDontSee('PRIVATE_HISTORICAL_FIXTURE');
        $this->assertDatabaseHas('games',['id'=>$id,'website_url'=>'www.example.invalid/old','makerpendium_article'=>'javascript:PRIVATE_HISTORICAL_FIXTURE']);
        $original = Storage::disk('local')->get($path);
        foreach (['Not a raster', substr($original, 0, 33)] as $invalid) {
            Storage::disk('local')->put($path,$invalid);
            $fallback=$this->xpath($this->get($canonical)->assertOk());
            $this->assertSame('https://dev.rmarchiv.de/assets/no_image.png',$fallback->query('//meta[@property="og:image"]/@content')->item(0)->nodeValue);
            $this->assertSame('https://dev.rmarchiv.de/assets/no_image.png',$fallback->query('//meta[@name="twitter:image"]/@content')->item(0)->nodeValue);
            $this->get($image)->assertNotFound();
            $this->assertSame($invalid,Storage::disk('local')->get($path));
        }
        foreach ([[4097,1],[2001,2000]] as [$width,$height]) {
            $oversize=UploadedFile::fake()->image('oversize.png',$width,$height);
            Storage::disk('local')->put($path,file_get_contents($oversize->getRealPath()));
            $fallback=$this->xpath($this->get($canonical)->assertOk());
            $this->assertSame('https://dev.rmarchiv.de/assets/no_image.png',$fallback->query('//meta[@property="og:image"]/@content')->item(0)->nodeValue);
            $this->get($image)->assertNotFound();
        }
        Storage::disk('local')->put($path,$original);
        $handle=fopen(Storage::disk('local')->path($path),'r+b');
        try { $this->assertTrue(ftruncate($handle,20*1024*1024+1)); }
        finally { fclose($handle); }
        $fallback=$this->xpath($this->get($canonical)->assertOk());
        $this->assertSame('https://dev.rmarchiv.de/assets/no_image.png',$fallback->query('//meta[@property="og:image"]/@content')->item(0)->nodeValue);
        $this->get($image)->assertNotFound();
        Storage::disk('local')->delete($path);
        $fallback=$this->xpath($this->get($canonical)->assertOk());
        $this->assertSame('https://dev.rmarchiv.de/assets/no_image.png',$fallback->query('//meta[@property="og:image"]/@content')->item(0)->nodeValue);
        DB::table('screenshots')->where('game_id',$id)->update(['filename'=>'screenshots/../fixture.png']);
        $fallback=$this->xpath($this->get($canonical)->assertOk());
        $this->assertSame('https://dev.rmarchiv.de/assets/no_image.png',$fallback->query('//meta[@property="og:image"]/@content')->item(0)->nodeValue);
    }

    public function test_internal_qa_detail_has_no_share_url_or_public_preview_metadata(): void
    {
        config(['app.url'=>'https://dev.rmarchiv.de']);
        $owner=ArchiveFixtures::account('share-internal-owner','owner');
        $id=ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id',$id)->update(['internal_qa'=>1,'title'=>'Private synthetic share fixture']);
        $this->get('/games/'.$id)->assertNotFound();
        $response=$this->actingAs($owner)->get('/games/'.$id)->assertOk()
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Cache-Control','no-store, private')->assertSee('data-share-restricted',false);
        $xp=$this->xpath($response);
        foreach (['//link[@rel="canonical"]','//meta[@property="og:url"]','//meta[@property="og:image"]','//meta[@name="twitter:image"]','//*[@data-game-share]'] as $q) {
            $this->assertSame(0,$xp->query($q)->length);
        }
        $this->assertStringNotContainsString('Private synthetic share fixture',$xp->query('//meta[@property="og:title"]')->item(0)->getAttribute('content'));
    }

    public function test_restricted_share_is_generic_and_not_indexable_even_for_opted_in_user(): void
    {
        config(['app.url'=>'https://dev.rmarchiv.de']);
        $owner=ArchiveFixtures::account('share-restricted-owner');
        $id=ArchiveFixtures::game($owner,true)['game'];
        $path='/games/'.$id;
        $this->get($path)->assertNotFound()->assertDontSee('Synthetic Restricted Game');
        $this->actingAs($owner)->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $response=$this->get($path)->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Cache-Control','no-store, private')->assertSee('data-share-restricted',false)->assertDontSee('data-share-url',false);
        $xp=$this->xpath($response);
        foreach (['//meta[@property="og:title"]','//meta[@name="twitter:title"]','//meta[@property="og:description"]'] as $q){
            $this->assertStringNotContainsString('Synthetic Restricted Game',$xp->query($q)->item(0)->getAttribute('content'));
        }
        $this->assertSame('https://dev.rmarchiv.de/assets/no_image.png',$xp->query('//meta[@property="og:image"]/@content')->item(0)->nodeValue);
        $this->post('/user_settings/nsfw',['show_nsfw'=>0])->assertRedirect();
        $this->get($path)->assertNotFound();
        $id=ArchiveFixtures::game($owner)['game'];
        $this->get('/games/'.$id)->assertOk()->assertSee('data-historical-empty',false);
        DB::table('games')->where('id',$id)->update(['is_banned'=>1]);
        $this->get('/games/'.$id)->assertNotFound();
    }
}
