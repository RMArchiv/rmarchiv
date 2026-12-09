<?php

declare(strict_types=1);

namespace Tests;

use App\Models\News;
use App\Services\HistoricalMediaBindings;
use App\Services\HistoricalMediaReview;
use Cmgmyr\Messenger\Models\Message;
use Cmgmyr\Messenger\Models\Participant;
use Cmgmyr\Messenger\Models\Thread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class HistoricalMediaBindingsTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX='/storage/attachments/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.historical_media_policy.root'=>Storage::disk('local')->path('policy-fixture')]);
    }

    private function path(): string
    {
        return config('filesystems.disks.historical_media_policy.root').'/bindings.json';
    }

    private function image(string $name): string
    {
        $image=UploadedFile::fake()->image('fixture.png',16,16);
        $bytes=file_get_contents($image->getPathname());
        Storage::disk('local')->put('attachments/'.$name,$bytes);
        return hash('sha256',$bytes);
    }

    private function message($sender,$recipient,string $body): Message
    {
        $thread=Thread::create(['subject'=>'RMArchiv-QA synthetic historical context']);
        foreach ([$sender,$recipient] as $user) {
            Participant::create(['thread_id'=>$thread->id,'user_id'=>$user->id,'last_read'=>now()]);
        }
        return Message::create(['thread_id'=>$thread->id,'user_id'=>$sender->id,'body'=>$body]);
    }

    private function review(): array
    {
        $this->assertSame(0,Artisan::call('security:bind-historical-media'));
        return json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
    }

    public function test_confirmed_legacy_media_stays_bound_to_current_context_without_file_changes(): void
    {
        $sender=ArchiveFixtures::account('historical-media-sender');
        $recipient=ArchiveFixtures::account('historical-media-recipient');
        $other=ArchiveFixtures::account('historical-media-outsider','admin');
        $banned=ArchiveFixtures::account('historical-media-banned','member',true);
        $game=ArchiveFixtures::game($sender);
        $names=['private.png','draft.png','mixed.png','unknown.png','foreign.png','conflicting.png','deleted.png'];
        $hashes=[];
        foreach ($names as $name) $hashes[$name]=$this->image($name);
        $message=$this->message($sender,$recipient,'![image](https://rmarchiv.de'.self::PREFIX.'private.png) '.self::PREFIX.'mixed.png');
        $news=News::create(['title'=>'Synthetic unpublished news','news_md'=>self::PREFIX.'draft.png',
            'news_html'=>'<img src="'.self::PREFIX.'draft.png">','news_category'=>'General','user_id'=>$sender->id,'approved'=>0]);
        $this->message($sender,$recipient,'https://foreign.example.invalid'.self::PREFIX.'foreign.png');
        $conflict=$this->message($sender,$recipient,self::PREFIX.'conflicting.png');
        $deleted=$this->message($sender,$recipient,self::PREFIX.'deleted.png');
        $deleted->delete();
        DB::table('games')->where('id',$game['game'])->update(['desc_md'=>self::PREFIX.'mixed.png']);
        DB::table('revisions')->insert([
            'revisionable_type'=>News::class,'revisionable_id'=>$news->id,'user_id'=>$sender->id,
            'key'=>'news_md','old_value'=>self::PREFIX.'draft.png','new_value'=>'Synthetic text',
        ]);
        DB::table('revisions')->insert([
            'revisionable_type'=>News::class,'revisionable_id'=>$news->id,'user_id'=>$sender->id,
            'key'=>'news_md','old_value'=>self::PREFIX.'conflicting.png','new_value'=>'Synthetic text',
        ]);
        $review=$this->review();
        $this->assertTrue($review['complete']);
        $this->assertSame(5,$review['restricted']);
        $this->assertSame(2,$review['confirmed']);
        $this->assertSame(1,$review['messages']);
        $this->assertSame(1,$review['news']);
        $this->assertSame(1,$review['mixed']);
        $this->assertSame(3,$review['unclear']);
        $this->assertSame(1,$review['reasons']['ambiguous-reference']);
        $this->assertSame(1,$review['reasons']['conflicting-revision-context']);
        $this->assertSame(1,$review['reasons']['inactive-context']);
        foreach ($names as $name) $this->assertStringNotContainsString($name,Artisan::output());
        $this->assertFileDoesNotExist($this->path());
        $this->assertSame(1,Artisan::call('security:bind-historical-media',['--apply'=>true,'--review-sha256'=>str_repeat('0',64)]));
        $this->assertFileDoesNotExist($this->path());
        $this->assertSame(1,Artisan::call('security:bind-historical-media',['--apply'=>true,'--limit'=>'1','--review-sha256'=>$review['review_sha256']]));
        $this->assertFileDoesNotExist($this->path());
        $this->assertSame(0,Artisan::call('security:bind-historical-media',['--apply'=>true,'--review-sha256'=>$review['review_sha256']]));
        $result=json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertTrue($result['created']);
        $this->assertSame(2,$result['registered']);
        $this->assertFileExists($this->path());
        $this->assertSame(0600,fileperms($this->path())&0777);
        $this->assertSame(0700,fileperms(dirname($this->path()))&0777);
        $registry=file_get_contents($this->path());
        foreach ($names as $name) $this->assertStringNotContainsString($name,$registry);
        $this->assertSame(0,Artisan::call('security:bind-historical-media',['--apply'=>true,'--review-sha256'=>$review['review_sha256']]));
        $this->assertFalse(json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR)['created']);
        $this->assertSame(0,Artisan::call('security:bind-historical-media',['--status'=>true]));
        $this->assertSame(['registered'=>2,'by_kind'=>['message'=>1,'news'=>1]],json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR));

        $private=self::PREFIX.'private.png';
        $draft=self::PREFIX.'draft.png';
        $this->assertSame(0,Artisan::call('security:bind-historical-media',['--verify-guest-policy'=>true]));
        $this->assertSame(['registered'=>2,'matched'=>2,'denied'=>2,'now_public'=>0,'failed'=>0,'complete'=>true,'mode'=>'local-policy'],
            json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR));
        Http::fakeSequence('https://dev.rmarchiv.de/storage/attachments/*')
            ->push('',404,['Cache-Control'=>'private, no-store'])
            ->push('',404,['Cache-Control'=>'private, no-store'])
            ->push('',200,['Cache-Control'=>'public'])
            ->push('',200,['Cache-Control'=>'public']);
        $check=app(\App\Services\HistoricalMediaGuestCheck::class)->check(app(HistoricalMediaBindings::class));
        $this->assertSame(['registered'=>2,'matched'=>2,'denied'=>2,'now_public'=>0,'failed'=>0,'complete'=>true],$check);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request)=>$request->method()==='HEAD'
            && $request->url()==='https://dev.rmarchiv.de'.$private && !$request->hasHeader('Authorization'));
        Http::assertSent(fn ($request)=>$request->method()==='HEAD' && $request->url()==='https://dev.rmarchiv.de'.$draft);
        // An apparent public response or a missing no-store header is not a pass.
        $failed=app(\App\Services\HistoricalMediaGuestCheck::class)->check(app(HistoricalMediaBindings::class));
        $this->assertFalse($failed['complete']);
        $this->assertSame(2,$failed['failed']);
        $this->assertSame(1,Artisan::call('security:bind-historical-media',['--verify-guest-http'=>true]));
        $headers=['If-None-Match'=>'*','If-Modified-Since'=>'Wed, 09 Dec 2026 23:59:59 GMT','Range'=>'bytes=0-9'];
        foreach ([$private,$draft] as $url) {
            $this->get($url)->assertNotFound()->assertHeader('Cache-Control','no-store, private');
            $this->head($url,$headers)->assertNotFound()->assertHeaderMissing('ETag')->assertHeaderMissing('Last-Modified');
        }
        foreach (['mixed.png','unknown.png','foreign.png','conflicting.png','deleted.png'] as $name) {
            $this->get(self::PREFIX.$name)->assertOk()->assertHeader('Content-Type','image/png');
        }
        $this->actingAs($sender)->get($private)->assertOk()->assertHeader('Cache-Control','no-store, private');
        $this->get($draft)->assertOk();
        $this->actingAs($recipient)->get($private)->assertOk();
        $this->get($draft)->assertNotFound();
        $this->actingAs($other)->get($private)->assertNotFound();
        $this->get($draft)->assertOk(); // Existing NewsPolicy grants staff review.
        // Global suspended-account middleware rejects before media routing.
        $this->actingAs($banned)->get($private)->assertForbidden();
        $this->get($draft)->assertForbidden();
        $this->assertFalse(app(HistoricalMediaBindings::class)->readable('private.png',$banned));
        $this->assertFalse(app(HistoricalMediaBindings::class)->readable('draft.png',$banned));
        $this->actingAs($recipient);
        Participant::where('thread_id',$message->thread_id)->where('user_id',$recipient->id)->delete();
        $this->get($private,$headers)->assertNotFound();
        $this->actingAs($sender)->get($private)->assertOk();
        DB::table($message->getTable())->where('id',$message->id)->update(['body'=>'Reference removed']);
        $this->get($private)->assertNotFound();
        Auth::logout();
        $this->get($private)->assertNotFound();
        // Copying the same URL into a new public context must not remove binding.
        DB::table('games')->where('id',$game['game'])->update(['desc_md'=>$private.' '.self::PREFIX.'mixed.png']);
        $this->get($private)->assertNotFound();
        DB::table($message->getTable())->where('id',$message->id)->update(['body'=>$private]);
        $this->actingAs($sender)->get($private)->assertOk();
        $message->delete();
        $this->get($private)->assertNotFound();
        $news->approved=1;
        $news->save();
        Auth::logout();
        $this->get($draft)->assertOk();
        $news->approved=0;
        $news->save();
        $this->get($draft)->assertNotFound();
        $this->actingAs($sender)->get($draft)->assertOk();
        $news->delete();
        $this->get($draft)->assertNotFound();
        $this->actingAs($other)->head($draft,$headers)->assertNotFound();
        $this->assertSame($registry,file_get_contents($this->path()));
        foreach ($hashes as $name=>$hash) {
            $this->assertSame($hash,hash('sha256',Storage::disk('local')->get('attachments/'.$name)));
        }
        // A later review cannot replace the original immutable policy.
        $this->message($sender,$recipient,self::PREFIX.'unknown.png');
        $later=$this->review();
        $this->assertSame(1,Artisan::call('security:bind-historical-media',['--apply'=>true,'--review-sha256'=>$later['review_sha256']]));
        $this->assertSame($registry,file_get_contents($this->path()));
    }

    public function test_missing_invalid_or_linked_registry_fails_closed_outside_empty_fixture_baseline(): void
    {
        $this->image('ordinary.png');
        $url=self::PREFIX.'ordinary.png';
        config(['historical_media.require_registry'=>true]);
        $this->get($url)->assertStatus(503)->assertHeader('Cache-Control','no-store, private');
        $registry=app(HistoricalMediaBindings::class);
        $this->assertTrue($registry->publish([]));
        $this->get($url)->assertOk();
        $original=file_get_contents($this->path());
        file_put_contents($this->path(),'{invalid');
        $this->get($url)->assertStatus(503);
        file_put_contents($this->path(),$original);
        $this->get($url)->assertOk();
        $this->assertTrue(link($this->path(),dirname($this->path()).'/linked.json'));
        $this->get($url)->assertStatus(503);
        unlink(dirname($this->path()).'/linked.json');
        unlink($this->path());
        $this->assertTrue(symlink(Storage::disk('local')->path('attachments/ordinary.png'),$this->path()));
        $this->get($url)->assertStatus(503);
        unlink($this->path());
        $this->get($url)->assertStatus(503);
    }

    public function test_exact_local_reference_rejects_foreign_or_nested_urls(): void
    {
        $this->assertTrue(HistoricalMediaReview::localReference('a.png',['![a](/storage/attachments/a.png)']));
        $this->assertTrue(HistoricalMediaReview::localReference('a.png',['<img src="http://www.rmarchiv.de/storage/attachments/a.png">']));
        $this->assertTrue(HistoricalMediaReview::localReference('a.png',['&#47;storage%2Fattachments%2Fa.png']));
        foreach (['https://evil.invalid/storage/attachments/a.png','//evil.invalid/storage/attachments/a.png',
            'https://rmarchiv.de.evil.invalid/storage/attachments/a.png','/other/storage/attachments/a.png',
            '/storage/attachments/a.png.exe','https://evil.invalid/?next=/storage/attachments/a.png',
            '/storage/attachments/a.png https://evil.invalid/storage/attachments/a.png'] as $text) {
            $this->assertFalse(HistoricalMediaReview::localReference('a.png',[$text]));
        }
    }
}
