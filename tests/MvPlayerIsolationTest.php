<?php

declare(strict_types=1);

namespace Tests;

use App\Models\GamesFile;
use App\Services\MvPlayerSession;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;
use ZipArchive;

final class MvPlayerIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = ArchiveFixtures::account('mv-isolation-owner');
        $other = ArchiveFixtures::account('mv-isolation-other');
        $game = ArchiveFixtures::game($user);
        $foreign = ArchiveFixtures::game($other);
        $disk = Storage::disk('local');
        $disk->makeDirectory('games');
        $path = 'games/mv-isolation.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($disk->path($path), ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('www/index.html', '<p id="untrusted-fixture">Synthetic MV frame</p>');
        $zip->addFromString('www/js/fixture.js', '/* fixture script */');
        $zip->addFromString('www/data/fixture.json', '{"fixture":true}');
        $zip->addFromString('www/img/system/Window.png', 'synthetic image response bytes');
        $zip->addFromString('www/other.html', '<p>Non-entry HTML fixture</p>');
        $this->assertTrue($zip->close());
        DB::table('games_files')->where('id', $game['file'])->update(['filename' => $path]);
        DB::table('player_indexjson')->insert(['gamefile_id' => $game['file'], 'key' => 'mv', 'value' => 'www/', 'filename' => null]);
        return [$user, $other, $game, $foreign];
    }

    private function sessionFor($user, string $id): void
    {
        DB::table('sessions')->updateOrInsert(['id' => $id], [
            'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp,
        ]);
    }

    public function test_resource_and_save_budgets_are_separate_but_save_read_and_write_share_the_same_limit(): void
    {
        [$user, , $game] = $this->fixture();
        config(['player.mv_runtime_enabled'=>true,'player.mv_runtime_ingress_verified'=>true,'session.driver'=>'database']);
        $this->actingAs($user)->withSession(['_token'=>'fixture-csrf-token']);
        $launch=$this->get('/playermv/'.$game['file'].'/play')->assertOk();
        $this->withCookie(config('session.cookie'),$launch->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $headers=['X-MV-Ticket'=>$launch->viewData('ticket'),'X-MV-Bridge'=>$launch->viewData('bridge')];
        $resource='/mv-player/'.$game['file'].'/resource';
        $saves='/mv-player/'.$game['file'].'/saves';
        // Exercise the real route middleware at the boundary, rather than send
        // hundreds of redundant ZIP reads. No middleware is disabled.
        $limiter=app(\Illuminate\Cache\RateLimiter::class);
        $signature=sha1((string)$user->getAuthIdentifier());
        for($i=0;$i<599;$i++) $limiter->hit('mv-resource'.$signature,60);
        $this->postJson($resource,['member'=>'index.html'],$headers)->assertOk()
            ->assertHeader('X-RateLimit-Limit','600')->assertHeader('X-RateLimit-Remaining','0');
        $this->postJson($resource,['member'=>'index.html'],$headers)->assertStatus(429);
        $this->postJson($saves,[],$headers)->assertOk()
            ->assertHeader('X-RateLimit-Limit','60')->assertHeader('X-RateLimit-Remaining','59');
        for($i=0;$i<58;$i++) $limiter->hit('mv-save'.$signature,60);
        $this->postJson($saves.'/1',['global'=>'{}','save'=>'fixture'],$headers)->assertOk()
            ->assertHeader('X-RateLimit-Limit','60')->assertHeader('X-RateLimit-Remaining','0');
        $this->postJson($saves,[],$headers)->assertStatus(429);
        $this->postJson($saves.'/1',['global'=>'{}','save'=>'another'],$headers)->assertStatus(429);
        $limiter->clear('mv-resource'.$signature);
        $this->postJson($resource,['member'=>'index.html'],$headers)->assertOk()
            ->assertHeader('X-RateLimit-Remaining','599');
        $this->postJson($saves,[],$headers)->assertStatus(429);
    }

    public function test_launch_cannot_follow_a_changed_archive_root_or_replaced_index_id(): void
    {
        [$user, , $game] = $this->fixture();
        config(['player.mv_runtime_enabled'=>true,'player.mv_runtime_ingress_verified'=>true,'session.driver'=>'database']);
        $this->actingAs($user)->withSession(['_token'=>'fixture-csrf-token']);
        $path='/playermv/'.$game['file'].'/play';
        $base='/mv-player/'.$game['file'];
        $launch=$this->get($path)->assertOk();
        $this->withCookie(config('session.cookie'),$launch->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $headers=['X-MV-Ticket'=>$launch->viewData('ticket'),'X-MV-Bridge'=>$launch->viewData('bridge')];
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertOk()->assertSee('Synthetic MV frame');
        $this->postJson($base.'/saves',[],$headers)->assertOk();
        $index=DB::table('player_indexjson')->where('gamefile_id',$game['file']);
        $id=$index->value('id');
        $index->update(['value'=>'alternate/']);
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertNotFound();
        $this->postJson($base.'/saves',[],$headers)->assertNotFound();
        $this->postJson($base.'/saves/1',['global'=>'{}','save'=>'fixture'],$headers)->assertNotFound();
        $index->where('id',$id)->delete();
        DB::table('player_indexjson')->insert(['gamefile_id'=>$game['file'],'key'=>'mv','value'=>'www/','filename'=>null]);
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertNotFound();
        $this->postJson($base.'/saves',[],$headers)->assertNotFound();
        $this->assertDatabaseCount('games_savegames',0);
        $fresh=$this->get($path)->assertOk();
        $this->withCookie(config('session.cookie'),$fresh->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $new=['X-MV-Ticket'=>$fresh->viewData('ticket'),'X-MV-Bridge'=>$fresh->viewData('bridge')];
        $this->postJson($base.'/resource',['member'=>'index.html'],$new)->assertOk()->assertSee('Synthetic MV frame');
        $this->postJson($base.'/saves',[],$new)->assertOk();
    }

    public function test_launch_cannot_follow_replaced_or_changed_archive_at_same_path(): void
    {
        [$user, , $game] = $this->fixture();
        config(['player.mv_runtime_enabled'=>true,'player.mv_runtime_ingress_verified'=>true,'session.driver'=>'database',
            'library.enabled'=>true,'playtime.enabled'=>true,'playtime.sessions_http_enabled'=>true,'playtime.mv_tracking_enabled'=>true]);
        $path='/playermv/'.$game['file'].'/play';
        $base='/mv-player/'.$game['file'];
        $launch=$this->actingAs($user)->withSession(['_token'=>'fixture-csrf-token'])->get($path)->assertOk();
        $this->withCookie(config('session.cookie'),$launch->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $ticket=$launch->viewData('ticket');
        $headers=['X-MV-Ticket'=>$ticket,'X-MV-Bridge'=>$launch->viewData('bridge')];
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertOk()->assertSee('Synthetic MV frame');
        $this->postJson($base.'/saves',[],$headers)->assertOk();
        $disk=Storage::disk('local');
        $archive='games/mv-isolation.zip';
        // Retain the original inode, then install a different regular ZIP at
        // exactly the same canonical filename. No real archive is touched.
        $this->assertTrue($disk->move($archive,'games/mv-isolation-old.zip'));
        $zip=new ZipArchive();
        $this->assertTrue($zip->open($disk->path($archive),ZipArchive::CREATE|ZipArchive::OVERWRITE));
        $this->assertTrue($zip->addFromString('www/index.html','<p>Replacement synthetic archive</p>'));
        $this->assertTrue($zip->close());
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertNotFound();
        $this->postJson($base.'/saves',[],$headers)->assertNotFound();
        $this->postJson($base.'/saves/1',['global'=>'{}','save'=>'fixture'],$headers)->assertNotFound();
        $this->postJson('/playtime/data/mv/'.$game['file'].'/start',[
            'game_id'=>$game['game'],'gamefile_id'=>$game['file'],
            'session_key'=>'00000000-0000-4000-8000-000000000001','generation'=>0,
        ],$headers)->assertNotFound();
        $this->assertDatabaseCount('games_savegames',0);
        $this->assertDatabaseCount('play_sessions',0);
        $fresh=$this->get($path)->assertOk();
        $this->withCookie(config('session.cookie'),$fresh->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $new=['X-MV-Ticket'=>$fresh->viewData('ticket'),'X-MV-Bridge'=>$fresh->viewData('bridge')];
        $this->postJson($base.'/resource',['member'=>'index.html'],$new)->assertOk()->assertSee('Replacement synthetic archive');
        $this->postJson($base.'/saves',[],$new)->assertOk();
        // Changes to the observed metadata on the same inode also revoke
        // the launch, independently of the unchanged DB filename/index.
        clearstatcache(true,$disk->path($archive));
        $this->assertTrue(touch($disk->path($archive),filemtime($disk->path($archive))+60));
        $this->postJson($base.'/resource',['member'=>'index.html'],$new)->assertNotFound();
        $this->postJson($base.'/saves',[],$new)->assertNotFound();
        $latest=$this->get($path)->assertOk();
        $this->withCookie(config('session.cookie'),$latest->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $latestHeaders=['X-MV-Ticket'=>$latest->viewData('ticket'),'X-MV-Bridge'=>$latest->viewData('bridge')];
        $this->postJson($base.'/resource',['member'=>'index.html'],$latestHeaders)->assertOk();
        $key='mv-player:'.hash('sha256',$latest->viewData('ticket'));
        $record=\Illuminate\Support\Facades\Cache::get($key);
        unset($record['archive_snapshot']);
        \Illuminate\Support\Facades\Cache::put($key,$record,now()->addHour());
        $this->postJson($base.'/resource',['member'=>'index.html'],$latestHeaders)->assertNotFound();
        $this->assertTrue($disk->delete($archive));
        $this->getJson($path)->assertNotFound();
        $this->assertDatabaseCount('games_savegames',0);
        $this->assertDatabaseCount('play_sessions',0);
    }

    public function test_retained_cache_record_cannot_extend_launch_deadline(): void
    {
        [$user, , $game] = $this->fixture();
        config(['player.mv_runtime_enabled'=>true,'player.mv_runtime_ingress_verified'=>true,'session.driver'=>'database']);
        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.sessions_http_enabled'=>true,'playtime.mv_tracking_enabled'=>true]);
        $this->travelTo(now()->startOfSecond());
        $path='/playermv/'.$game['file'].'/play';
        $base='/mv-player/'.$game['file'];
        $launch=$this->actingAs($user)->withSession(['_token'=>'fixture-csrf-token'])->get($path)->assertOk();
        $session=$launch->getCookie(config('session.cookie'))->getValue();
        $this->withCookie(config('session.cookie'),$session)->withCredentials();
        $ticket=$launch->viewData('ticket');
        $headers=['X-MV-Ticket'=>$ticket,'X-MV-Bridge'=>$launch->viewData('bridge')];
        $key='mv-player:'.hash('sha256',$ticket);
        $record=\Illuminate\Support\Facades\Cache::get($key);
        $this->assertIsArray($record);
        $this->assertSame(now()->timestamp+7200,$record['expires_at']);
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertOk();
        // Keep the original record beyond its permitted lifetime deliberately,
        // as a synthetic cache retention or restoration regression.
        \Illuminate\Support\Facades\Cache::put($key,$record,now()->addHours(4));
        $this->travelTo(now()->setTimestamp($record['expires_at']-1));
        $this->sessionFor($user,$session);
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertOk();
        $this->postJson($base.'/saves',[],$headers)->assertOk();
        $this->travel(1)->seconds();
        $this->sessionFor($user,$session);
        $this->assertTrue(\Illuminate\Support\Facades\Cache::has($key));
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertNotFound();
        $this->postJson($base.'/saves',[],$headers)->assertNotFound();
        $this->postJson($base.'/saves/1',['global'=>'{}','save'=>'fixture'],$headers)->assertNotFound();
        $this->postJson('/playtime/data/mv/'.$game['file'].'/start',[
            'game_id'=>$game['game'],'gamefile_id'=>$game['file'],
            'session_key'=>'00000000-0000-4000-8000-000000000001','generation'=>0,
        ],$headers)->assertNotFound();
        $this->assertDatabaseCount('games_savegames',0);
        $this->assertDatabaseCount('play_sessions',0);
        // Even a still-live cache entry from before this deployment cannot
        // supply an implicit deadline.
        unset($record['expires_at']);
        \Illuminate\Support\Facades\Cache::put($key,$record,now()->addHours(2));
        $this->postJson($base.'/resource',['member'=>'index.html'],$headers)->assertNotFound();
        $fresh=$this->get($path)->assertOk();
        $this->withCookie(config('session.cookie'),$fresh->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $new=['X-MV-Ticket'=>$fresh->viewData('ticket'),'X-MV-Bridge'=>$fresh->viewData('bridge')];
        $this->postJson($base.'/resource',['member'=>'index.html'],$new)->assertOk();
        $this->postJson($base.'/saves',[],$new)->assertOk();
        $this->travelBack();
    }

    public function test_runtime_is_disabled_by_default_and_legacy_download_is_inert(): void
    {
        [$user, , $game] = $this->fixture();
        $this->actingAs($user)->get('/playermv/'.$game['file'].'/play')
            ->assertStatus(503)->assertDontSee('untrusted-fixture')->assertDontSee('mv-frame')
            ->assertSee(__('app.player_mv_unavailable'))->assertSee(__('error_ui.back_game'));
        $this->get('/playermv/'.$game['file'].'/index.html')->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('Content-Disposition', 'attachment');
        $this->getJson('/mv-runtime/'.$game['file'].'/'.str_repeat('a',64).'/index.html')->assertNotFound();
    }

    public function test_runtime_flag_alone_never_issues_capabilities_without_ingress_attestation(): void
    {
        [$user, , $game] = $this->fixture();
        config(['player.mv_runtime_enabled'=>true,'player.mv_runtime_ingress_verified'=>false,'session.driver'=>'database']);
        $path='/playermv/'.$game['file'].'/play';
        $disabled = $this->actingAs($user)->withSession(['_token'=>'fixture-csrf-token'])
            ->get($path)->assertStatus(503)
            ->assertDontSee('mv-frame')->assertDontSee('data-mv-ticket');
        // Laravel feature requests do not automatically retain browser cookies.
        // Keep one real database-session ID across the disabled and enabled GETs.
        $session = $disabled->getCookie(config('session.cookie'))->getValue();
        $this->withCookie(config('session.cookie'), $session)->withCredentials();
        $this->assertDatabaseHas('sessions', ['id'=>$session, 'user_id'=>$user->id]);
        $this->get('/mv-runtime/'.$game['file'].'/'.str_repeat('a',64).'/index.html')->assertNotFound();
        $this->sessionFor($user,str_repeat('s',40));
        try {
            app(MvPlayerSession::class)->create($user,GamesFile::findOrFail($game['file']),str_repeat('s',40));
            $this->fail('A runtime capability must not be issued without ingress attestation.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(503,$e->getStatusCode());
        }
        config(['player.mv_runtime_ingress_verified'=>true]);
        $launch=$this->get($path)->assertOk()->assertSee('mv-frame');
        $this->withCookie(config('session.cookie'),$launch->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $headers=['X-MV-Ticket'=>$launch->viewData('ticket'),'X-MV-Bridge'=>$launch->viewData('bridge')];
        $runtime='/mv-player/'.$game['file'].'/resource';
        $this->postJson($runtime,['member'=>'index.html'],$headers)->assertOk();
        // Removing the attestation blocks existing header-bound launches as well.
        config(['player.mv_runtime_ingress_verified'=>false]);
        $this->postJson($runtime,['member'=>'index.html'],$headers)->assertNotFound();
        $this->get($path)->assertStatus(503)->assertDontSee('mv-frame');
        config(['player.mv_runtime_ingress_verified'=>true,'session.driver'=>'array']);
        $this->postJson($runtime,['member'=>'index.html'],$headers)->assertNotFound();
        $this->get($path)->assertStatus(503);
    }

    public function test_dev_qa_probe_is_bounded_read_only_and_cannot_promote_its_capability(): void
    {
        [$user, , $normal] = $this->fixture();
        $qa=ArchiveFixtures::account(\App\Support\DevMvQaProbe::OWNER,'owner');
        $entry=ArchiveFixtures::game($qa);
        $disk=Storage::disk('local');
        $disk->copy('games/mv-isolation.zip',\App\Support\DevMvQaProbe::ARCHIVE);
        DB::table('games')->where('id',$entry['game'])->update([
            'title'=>\App\Support\DevMvQaProbe::TITLE,'internal_qa'=>1]);
        DB::table('games_files')->where('id',$entry['file'])->update([
            'filename'=>\App\Support\DevMvQaProbe::ARCHIVE,'release_version'=>\App\Support\DevMvQaProbe::VERSION]);
        DB::table('player_indexjson')->insert(['gamefile_id'=>$entry['file'],'key'=>'mv','value'=>'www/','filename'=>null]);
        $origin='https://dev.rmarchiv.de';
        $path='/playermv/'.$entry['file'].'/play';
        $resource=$origin.'/mv-player/'.$entry['file'].'/resource';
        $saves=$origin.'/mv-player/'.$entry['file'].'/saves';
        config(['app.url'=>$origin,'player.mv_runtime_enabled'=>false,'player.mv_runtime_ingress_verified'=>false,
            'session.driver'=>'database','player.mv_dev_qa_probe_file'=>$entry['file'],
            'player.mv_dev_qa_probe_until'=>now()->timestamp+3600]);
        $this->actingAs($qa)->withSession(['_token'=>'fixture-csrf-token']);
        $first=$this->get($origin.$path)->assertStatus(503);
        $this->withCookie(config('session.cookie'),$first->getCookie(config('session.cookie'))->getValue())->withCredentials();
        config(['player.mv_dev_qa_probe_until'=>now()->timestamp+1200]);
        $this->get('https://rmarchiv.de'.$path)->assertStatus(503);
        $this->get($origin.'/playermv/'.$normal['file'].'/play')->assertStatus(503);
        $launch=$this->get($origin.$path)->assertOk()->assertSee('mv-frame')->assertDontSee('data-mv-playtime',false);
        $record=\Illuminate\Support\Facades\Cache::get('mv-player:'.hash('sha256',$launch->viewData('ticket')));
        $this->assertSame((int)config('player.mv_dev_qa_probe_until'),$record['expires_at']);
        $this->withCookie(config('session.cookie'),$launch->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $headers=['X-MV-Ticket'=>$launch->viewData('ticket'),'X-MV-Bridge'=>$launch->viewData('bridge')];
        $this->postJson($resource,['member'=>'index.html'],$headers)->assertOk();
        $this->postJson($saves,[],$headers)->assertOk()->assertExactJson([]);
        $this->postJson($saves.'/1',['global'=>'{}','save'=>'fixture'],$headers)->assertNotFound();
        $this->assertDatabaseCount('games_savegames',0);
        $this->postJson($resource,['member'=>'missing.js'],$headers)->assertNotFound();
        $this->postJson($resource,['member'=>'index.html'],array_replace($headers,['X-MV-Bridge'=>'wrong']))->assertForbidden();
        $this->postJson($origin.'/mv-player/'.$normal['file'].'/resource',['member'=>'index.html'],$headers)->assertNotFound();
        config(['player.mv_runtime_enabled'=>true,'player.mv_runtime_ingress_verified'=>true]);
        $this->postJson($resource,['member'=>'index.html'],$headers)->assertNotFound();
        $this->postJson($saves,[],$headers)->assertNotFound();
        config(['player.mv_runtime_enabled'=>false,'player.mv_runtime_ingress_verified'=>false,
            'player.mv_dev_qa_probe_until'=>now()->timestamp+1000]);
        $this->postJson($resource,['member'=>'index.html'],$headers)->assertNotFound();
        config(['player.mv_dev_qa_probe_until'=>now()->timestamp-1]);
        $this->get($origin.$path)->assertStatus(503);
        $this->actingAs($user)->get($origin.$path)->assertNotFound();
    }

    public function test_runtime_capability_is_read_only_scoped_expiring_and_revocable(): void
    {
        [$user, $other, $game, $foreign] = $this->fixture();
        config(['player.mv_runtime_enabled' => true, 'player.mv_runtime_ingress_verified' => true, 'session.driver' => 'database']);
        $this->actingAs($user)->withSession(['_token'=>'fixture-csrf-token']);
        $launch=$this->get('/playermv/'.$game['file'].'/play')->assertOk();
        $this->withCookie(config('session.cookie'),$launch->getCookie(config('session.cookie'))->getValue())->withCredentials();
        $ticket=$launch->viewData('ticket');
        $bridge=$launch->viewData('bridge');
        $frame=$launch->viewData('frameHtml');
        $this->assertStringNotContainsString($ticket,$frame);
        $this->assertStringNotContainsString($bridge,$frame);
        $this->assertStringNotContainsString('allow-same-origin',$frame);
        $this->assertStringContainsString("default-src 'none'",$frame);
        $this->assertStringContainsString('connect-src blob: data:;',$frame);
        $this->assertStringNotContainsString('/mv-runtime/',$launch->getContent());
        $this->assertNotSame($bridge,$launch->viewData('frameChannel'));
        $headers=['X-MV-Ticket'=>$ticket,'X-MV-Bridge'=>$bridge];
        $base='/mv-player/'.$game['file'].'/resource';
        $sessionId=DB::table('sessions')->where('user_id',$user->id)->value('id');
        $this->assertNotNull($sessionId);
        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->postJson($base,['member'=>'index.html'],$headers)->assertStatus(419);
        $headers['X-CSRF-TOKEN']='fixture-csrf-token';
        $res=$this->postJson($base,['member'=>'index.html'],$headers)->assertOk()->assertSee('Synthetic MV frame')
            ->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Content-Type','application/octet-stream')
            ->assertHeader('X-MV-Resource-Type','text/html')
            ->assertHeader('Content-Disposition','attachment')
            ->assertHeaderMissing('Access-Control-Allow-Origin')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
        $this->assertSame("sandbox; default-src 'none'",$res->headers->get('Content-Security-Policy'));
        $this->postJson($base,['member'=>'js/fixture.js'],$headers)->assertOk()->assertHeader('X-MV-Resource-Type','application/javascript');
        $this->postJson($base,['member'=>'data/fixture.json'],$headers)->assertOk()->assertHeader('X-MV-Resource-Type','application/json')
            ->assertContent('{"fixture":true}');
        $image=$this->postJson($base,['member'=>'img/system/Window.png'],$headers)->assertOk()
            ->assertHeader('X-MV-Resource-Type','image/png')->assertHeader('Content-Type','application/octet-stream')
            ->assertHeaderMissing('Access-Control-Allow-Origin')->assertHeader('Cache-Control','no-store, private');
        $this->assertSame('synthetic image response bytes',$image->getContent());
        $this->postJson('/mv-player/'.$foreign['file'].'/resource',['member'=>'index.html'],$headers)->assertNotFound();
        $this->postJson($base,['member'=>'index.html'],array_replace($headers,['X-MV-Bridge'=>'wrong']))->assertForbidden();
        $this->postJson($base,['member'=>'index.html'],['X-CSRF-TOKEN'=>'fixture-csrf-token'])->assertNotFound();
        foreach (['other.html','missing.js','../index.html','/index.html','js/../index.html','js//fixture.js'] as $member) {
            $this->postJson($base,['member'=>$member],$headers)->assertNotFound();
        }
        $this->postJson($base.'?unexpected=1',['member'=>'index.html'],$headers)->assertNotFound();
        $this->postJson($base,['member'=>'index.html','other'=>true],$headers)->assertNotFound();
        $this->getJson($base)->assertStatus(405);
        $this->getJson('/mv-runtime/'.$game['file'].'/'.str_repeat('a',64).'/index.html')->assertNotFound();
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>'games/replacement.zip']);
        $this->postJson($base,['member'=>'index.html'],$headers)->assertNotFound();
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>'games/mv-isolation.zip']);
        DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>1]);
        $this->postJson($base,['member'=>'index.html'],$headers)->assertForbidden();
        DB::table('games_files')->where('id',$game['file'])->update(['forbidden'=>0]);
        DB::table('sessions')->where('id',$sessionId)->delete();
        try {
            app(MvPlayerSession::class)->resolve($ticket,(string)$game['file']);
            $this->fail('Deleted database session must revoke the resource capability.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404,$e->getStatusCode());
        }
        $this->travel(121)->minutes();
        $this->sessionFor($user,$sessionId);
        $this->postJson($base,['member'=>'index.html'],$headers)->assertNotFound();
        $this->travelBack();
    }

    public function test_playtime_bridge_is_disabled_by_default_and_scoped_to_current_runtime(): void
    {
        // PlaySessions credits whole server epoch seconds. Start and subsequent
        // relative travels must share a frozen clock, even across a slow request.
        $this->travelTo(now()->startOfSecond());
        [$user, $other, $game, $foreign] = $this->fixture();
        config(['player.mv_runtime_enabled'=>true,'player.mv_runtime_ingress_verified'=>true,'session.driver'=>'database',
            'library.enabled'=>true,'playtime.enabled'=>true,'playtime.sessions_http_enabled'=>true]);
        $this->actingAs($user)->withSession(['_token'=>'fixture-csrf-token']);
        $path='/playermv/'.$game['file'].'/play';
        $base='/playtime/data/mv/'.$game['file'];
        $key='00000000-0000-4000-8000-000000000001';
        $start=['game_id'=>$game['game'],'gamefile_id'=>$game['file'],'session_key'=>$key,'generation'=>0];
        $launch=$this->get($path)->assertOk()->assertDontSee('data-mv-playtime',false);
        $cookie=$launch->getCookie(config('session.cookie'));
        $this->withCookie(config('session.cookie'),$cookie->getValue())->withCredentials();
        $headers=['X-MV-Ticket'=>$launch->viewData('ticket'),'X-MV-Bridge'=>$launch->viewData('bridge')];
        $this->postJson($base.'/start',$start,$headers)->assertNotFound();
        config(['playtime.mv_tracking_enabled'=>true]);
        $launch=$this->get($path)->assertOk()->assertSee('data-mv-playtime',false)
            ->assertDontSee('allow-same-origin')->assertDontSee('stats.rmarchiv.de');
        $cookie=$launch->getCookie(config('session.cookie'));
        $this->withCookie(config('session.cookie'),$cookie->getValue())->withCredentials();
        $ticket=$launch->viewData('ticket');
        $headers=['X-MV-Ticket'=>$ticket,'X-MV-Bridge'=>$launch->viewData('bridge')];
        $frameHtml=$launch->viewData('frameHtml');
        $this->assertStringContainsString('playtime-pulse',$frameHtml);
        foreach (['X-CSRF-TOKEN','playtime/data/mv',$ticket,$launch->viewData('bridge'),'allow-same-origin'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden,$frameHtml);
        }
        $this->postJson('/mv-player/'.$game['file'].'/resource',['member'=>'index.html'],$headers)->assertOk();
        $this->assertDatabaseCount('play_sessions',0);
        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() {return false;}
        });
        $this->postJson($base.'/start',$start,$headers)->assertStatus(419);
        $headers['X-CSRF-TOKEN']='fixture-csrf-token';
        $this->postJson($base.'/start',$start,['X-CSRF-TOKEN'=>'fixture-csrf-token'])->assertNotFound();
        $this->postJson($base.'/start',array_replace($start,['game_id'=>$foreign['game'],'gamefile_id'=>$foreign['file']]),$headers)->assertNotFound();
        $this->postJson($base.'/start',$start,$headers)->assertOk()->assertJsonPath('data.state','active');
        $this->travel(15)->seconds();
        $heartbeat=['session_key'=>$key,'sequence'=>1,'event'=>'heartbeat','generation'=>0];
        $this->postJson($base.'/event',$heartbeat,$headers)->assertOk()->assertJsonPath('data.seconds',15)
            ->assertHeader('Cache-Control','no-store, private');
        $this->postJson($base.'/event',$heartbeat,$headers)->assertOk()->assertJsonPath('data.seconds',15);
        $foreignKey='00000000-0000-4000-8000-000000000002';
        app(\App\Services\PlaySessions::class)->start($user,$foreign['game'],$foreign['file'],$foreignKey);
        $event=['session_key'=>$foreignKey,'sequence'=>1,'event'=>'heartbeat','generation'=>0];
        $this->postJson($base.'/event',$event,$headers)->assertNotFound();
        $this->postJson($base.'/event',array_replace($event,['session_key'=>$key,'sequence'=>2]),$headers)->assertConflict();
        $this->postJson($base.'/start',$start,array_replace($headers,['X-MV-Bridge'=>'wrong']))->assertForbidden();
        // Native unload is terminal and does not credit the unconfirmed tail.
        $this->postJson($base.'/close',['session_key'=>$foreignKey,'generation'=>0],$headers)->assertNotFound();
        $newKey='00000000-0000-4000-8000-000000000003';
        $this->postJson($base.'/start',array_replace($start,['session_key'=>$newKey]),$headers)->assertOk();
        $this->travel(15)->seconds();
        $this->postJson($base.'/event',['session_key'=>$newKey,'sequence'=>1,'event'=>'heartbeat','generation'=>0],$headers)
            ->assertOk()->assertJsonPath('data.seconds',15);
        $this->travel(7)->seconds();
        $close=['session_key'=>$newKey,'generation'=>0,'_token'=>'fixture-csrf-token','ticket'=>$ticket,'bridge'=>$launch->viewData('bridge')];
        $this->postJson($base.'/close',array_replace($close,['_token'=>'wrong']))->assertStatus(419);
        $this->postJson($base.'/close',array_replace($close,['bridge'=>'wrong']))->assertForbidden();
        $this->postJson($base.'/close',$close)->assertOk()->assertJsonPath('data.state','ended')->assertJsonPath('data.seconds',15);
        $this->postJson($base.'/close',$close)->assertOk()->assertJsonPath('data.seconds',15);
        config(['playtime.mv_tracking_enabled'=>false]);
        $this->postJson($base.'/event',$event,$headers)->assertNotFound();
        config(['playtime.mv_tracking_enabled'=>true]);
        $this->travel(121)->minutes();
        $this->postJson($base.'/event',$event,$headers)->assertNotFound();
        $this->assertDatabaseCount('play_sessions',3);
    }

    public function test_save_bridge_requires_current_account_session_csrf_and_file(): void
    {
        [$user, $other, $game, $foreign] = $this->fixture();
        config(['player.mv_runtime_enabled' => true, 'player.mv_runtime_ingress_verified' => true, 'session.driver' => 'database']);
        $this->actingAs($user)->withSession(['_token'=>'fixture-csrf-token']);
        // StartSession persists the authenticated session after the launch page.
        $launch = $this->get('/playermv/'.$game['file'].'/play')->assertOk()
            ->assertDontSee('untrusted-fixture')->assertSee('sandbox="allow-scripts"',false);
        $cookie = $launch->getCookie(config('session.cookie'));
        $this->assertNotNull($cookie);
        $this->withCookie(config('session.cookie'), $cookie->getValue())->withCredentials();
        $ticket = $launch->viewData('ticket');
        $bridge = $launch->viewData('bridge');
        $url = '/mv-player/'.$game['file'].'/saves';
        $headers = ['X-MV-Ticket'=>$ticket,'X-MV-Bridge'=>$bridge];
        $this->app->instance(VerifyCsrfToken::class, new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        });
        $this->postJson($url, [], $headers)->assertStatus(419);
        $headers['X-CSRF-TOKEN'] = 'fixture-csrf-token';
        $this->postJson($url, [], $headers)->assertOk()->assertExactJson([]);
        $payload = ['global'=>'{}','save'=>'fixture-save'];
        $this->postJson($url.'/1',$payload,$headers)->assertOk();
        $this->postJson($url, [], $headers)->assertOk()->assertJsonPath('1',json_encode($payload));
        $this->assertDatabaseHas('games_savegames',['user_id'=>$user->id,'gamefile_id'=>$game['file'],'slot_id'=>1]);
        $this->postJson($url.'/0',$payload,$headers)->assertUnprocessable();
        $this->postJson($url.'/2',['save'=>['invalid']],$headers)->assertUnprocessable();
        $this->assertDatabaseMissing('games_savegames',['user_id'=>$user->id,'gamefile_id'=>$game['file'],'slot_id'=>2]);
        $this->postJson('/mv-player/'.$foreign['file'].'/saves/1',$payload,$headers)->assertNotFound();
        $this->postJson($url.'/1',$payload,array_replace($headers,['X-MV-Bridge'=>'wrong']))->assertForbidden();
        $resource='/mv-player/'.$game['file'].'/resource';
        $this->postJson($resource,['member'=>'index.html'],$headers)->assertOk();
        // Full P04 erasure revokes the already issued bridge, even with a new body generation.
        app(\App\Services\P04Privacy::class)->erase($user,0);
        $this->postJson($url.'/1',$payload,$headers)->assertConflict();
        $this->postJson($url,[],$headers)->assertConflict();
        $this->postJson($resource,['member'=>'index.html'],$headers)->assertConflict();
        $this->assertDatabaseMissing('games_savegames',['user_id'=>$user->id,'gamefile_id'=>$game['file']]);
        $fresh=$this->get('/playermv/'.$game['file'].'/play')->assertOk();
        $ownerSession=$fresh->getCookie(config('session.cookie'))->getValue();
        $this->withCookie(config('session.cookie'),$ownerSession)->withCredentials();
        $freshHeaders=array_replace($headers,['X-MV-Ticket'=>$fresh->viewData('ticket'),'X-MV-Bridge'=>$fresh->viewData('bridge')]);
        $this->postJson($url,[],$freshHeaders)->assertOk()->assertExactJson([]);
        $this->postJson($resource,['member'=>'index.html'],$freshHeaders)->assertOk();
        // actingAs alone changes the account on the same persisted session.
        // Model a second browser with its own session, preserving the owner's
        // live session so these assertions specifically exercise account binding.
        $otherSession=str_repeat('o',40);
        $this->assertNotSame($ownerSession,$otherSession);
        $this->sessionFor($other,$otherSession);
        $this->actingAs($other)->withCookie(config('session.cookie'),$otherSession)->withCredentials()
            ->withSession(['_token'=>'fixture-csrf-token']);
        $this->postJson($url,[],$headers)->assertForbidden();
        $this->postJson($resource,['member'=>'index.html'],$freshHeaders)->assertForbidden();
        $this->assertDatabaseHas('sessions',['id'=>$ownerSession,'user_id'=>$user->id]);
        $this->assertDatabaseHas('sessions',['id'=>$otherSession,'user_id'=>$other->id]);
        $this->assertDatabaseMissing('games_savegames',['user_id'=>$other->id,'gamefile_id'=>$game['file']]);
    }
}
