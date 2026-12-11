<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ResourceAudioPreviewTest extends TestCase
{
    use RefreshDatabase;

    private function resource(int $owner, string $path, string $kind='audio'): int
    {
        return DB::table('resources')->insertGetId([
            'type'=>'sfx','cat'=>'music','user_id'=>$owner,'title'=>'Synthetic audio',
            'desc_md'=>'','desc_html'=>'','content_type'=>$kind,'content_path'=>$path,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private static function chunk(string $type,string $bytes): string
    {
        return $type.pack('V',strlen($bytes)).$bytes.str_repeat("\0",strlen($bytes)%2);
    }

    private static function riff(string $chunks): string
    {
        return 'RIFF'.pack('V',4+strlen($chunks)).'WAVE'.$chunks;
    }

    private static function format(int $rate=8000,int $channels=1,int $bits=8,int $encoding=1): string
    {
        $align=$channels*intdiv($bits,8);
        return self::chunk('fmt ',pack('vvVVvv',$encoding,$channels,$rate,$rate*$align,$align,$bits));
    }

    public function test_explicit_audio_preview_preserves_original_and_only_delivers_bounded_samples(): void
    {
        $owner=ArchiveFixtures::account('audio-preview-owner');
        $disk=Storage::disk('local');
        $samples=str_repeat("\x80",8000*31);
        $source=self::riff(self::format().self::chunk('LIST','SYNTHETIC_METADATA').self::chunk('data',$samples).self::chunk('JUNK','TRAILER'));
        $disk->put('resources/audio.wav',$source);
        $id=$this->resource($owner->id,'resources/audio.wav');
        $url='/storage/resource-audio/'.$id;
        $detail='/resources/sfx/music/'.$id;
        $this->get($detail)->assertOk()->assertSee('data-resource-audio-enable',false)->assertDontSee('<audio ',false)->assertDontSee($url);
        $this->get($detail.'?audio_preview[]=1')->assertOk()->assertDontSee('<audio ',false);
        $this->get($detail.'?audio_preview=1')->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Content-Type-Options','nosniff')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified')->assertSee('data-resource-audio controls preload="none"',false)
            ->assertSee($url)->assertDontSee('autoplay=',false)->assertSee('/storage/resources/audio.wav');
        $r=$this->get($url)->assertOk()->assertHeader('Content-Type','audio/wav')
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('X-Content-Type-Options','nosniff')
            ->assertHeader('Referrer-Policy','no-referrer')->assertHeader('Accept-Ranges','none')
            ->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified');
        $expected=self::riff(self::format().self::chunk('data',substr($samples,0,8000*30)));
        $this->assertSame($expected,$r->getContent());
        $this->assertSame((string)strlen($expected),$r->headers->get('Content-Length'));
        $this->get($url,['Range'=>'bytes=0-100'])->assertOk()->assertHeader('Accept-Ranges','none')->assertHeaderMissing('Content-Range');
        $this->head($url)->assertOk()->assertHeader('Content-Type','audio/wav')->assertHeader('Content-Length',(string)strlen($expected));
        $this->get('/storage/resources/audio.wav')->assertOk()->assertDownload('audio.wav')->assertHeader('Content-Type','application/octet-stream');
        $this->assertSame($source,$disk->get('resources/audio.wav'));
        $this->assertCount(1,$disk->files('resources'));
        DB::table('resources')->where('id',$id)->update(['content_type'=>'archive']);
        $this->get($url)->assertNotFound();
        $this->get($detail.'?audio_preview=1')->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertDontSee('<audio ',false);
        DB::table('resources')->where('id',$id)->delete();
        $this->get($url,['If-None-Match'=>'*'])->assertNotFound()->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag');
    }

    public function test_short_odd_mono_and_stereo_preserve_sample_frames(): void
    {
        $owner=ArchiveFixtures::account('audio-preview-formats');
        $disk=Storage::disk('local');
        foreach([[8000,1,8,3],[48000,2,16,48000*4*31]] as [$rate,$channels,$bits,$len]){
            $data=str_repeat("\0",$len);
            $path='resources/format-'.$bits.'.WAV';
            $disk->put($path,self::riff(self::format($rate,$channels,$bits).self::chunk('data',$data)));
            $id=$this->resource($owner->id,$path);
            $r=$this->get('/storage/resource-audio/'.$id)->assertOk();
            $length=min($len,$rate*$channels*intdiv($bits,8)*30);
            $this->assertSame(self::riff(self::format($rate,$channels,$bits).self::chunk('data',substr($data,0,$length))),$r->getContent());
        }
        $this->assertContains('throttle:30,1,resource-audio',app('router')->getRoutes()->getByName('storage.resource.audio')->gatherMiddleware());
    }

    public function test_invalid_wav_paths_and_unsupported_formats_fail_closed(): void
    {
        $owner=ArchiveFixtures::account('audio-preview-invalid');
        $disk=Storage::disk('local');
        $fmt=self::format();
        $data=self::chunk('data',"\x80\x80");
        $valid=self::riff($fmt.$data);
        $disk->put('resources/valid.wav',$valid);
        $disk->put('games/private.wav',$valid);
        symlink($disk->path('games/private.wav'),$disk->path('resources/link.wav'));
        $invalid=[
            'fake.wav'=>'<html>not audio</html>',
            'truncated.wav'=>substr($valid,0,-1),
            'trailing.wav'=>$valid.'extra',
            'wrong-riff.wav'=>'RIFX'.substr($valid,4),
            'float.wav'=>self::riff(self::format(8000,1,16,3).$data),
            'rate.wav'=>self::riff(self::format(96000).$data),
            'channels.wav'=>self::riff(self::format(8000,3).self::chunk('data','abc')),
            'bits.wav'=>self::riff(self::format(8000,1,24).self::chunk('data','abc')),
            'align.wav'=>self::riff(self::chunk('fmt ',pack('vvVVvv',1,2,8000,8000,1,16)).$data),
            'partial-frame.wav'=>self::riff(self::format(8000,2,16).$data),
            'duplicate.wav'=>self::riff($fmt.$data.$data),
            'duplicate-format.wav'=>self::riff($fmt.$fmt.$data),
            'data-first.wav'=>self::riff($data.$fmt),
            'empty.wav'=>self::riff($fmt.self::chunk('data','')),
            'chunk-overflow.wav'=>self::riff($fmt.'data'.pack('V',0xffffffff).'ab'),
            'too-many.wav'=>self::riff(str_repeat(self::chunk('JUNK',''),128).$fmt.$data),
        ];
        foreach($invalid as $name=>$bytes){
            $path='resources/'.$name;$disk->put($path,$bytes);
            $id=$this->resource($owner->id,$path);
            $this->get('/storage/resource-audio/'.$id)->assertNotFound()->assertHeader('Cache-Control','no-store, private');
            $this->get('/resources/sfx/music/'.$id.'?audio_preview=1')->assertOk()->assertSee('data-resource-audio-unavailable',false)->assertDontSee('<audio ',false);
        }
        $disk->put('resources/oversize.wav',$valid);
        $handle=fopen($disk->path('resources/oversize.wav'),'r+b');
        ftruncate($handle,64*1024*1024+1);fclose($handle);
        foreach(['resources/oversize.wav','resources/link.wav','resources/missing.wav','games/private.wav',
            'resources/../games/private.wav','resources/%2e%2e.wav','https://example.invalid/audio.wav','resources/track.mp3'] as $path){
            $id=$this->resource($owner->id,$path);
            $this->get('/storage/resource-audio/'.$id)->assertNotFound();
        }
        foreach(['archive','video','image','url'] as $kind){
            $id=$this->resource($owner->id,'resources/valid.wav',$kind);
            $this->get('/storage/resource-audio/'.$id)->assertNotFound();
        }
        $id=$this->resource($owner->id,'resources/track.mp3');
        $this->get('/resources/sfx/music/'.$id.'?audio_preview=1')->assertOk()->assertSee('data-resource-audio-unavailable',false)
            ->assertSee('/storage/resources/track.mp3')->assertDontSee('<audio ',false);
        $this->assertSame($valid,$disk->get('games/private.wav'));
    }
}
