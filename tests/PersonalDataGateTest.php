<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

/** P04-06: synthetic HTTP journey, never on a deployed database. */
final class PersonalDataGateTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\EasyRpgTrackingHeaders;

    protected function setUp(): void
    {
        if (getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('This gate journey runs only in the disposable GitHub CI environment.');
        }
        parent::setUp();
    }

    private function exportRows(string $path, string $filename): array
    {
        $response = $this->get($path)->assertOk()->assertDownload($filename)
            ->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertHeader('Referrer-Policy','no-referrer');
        return json_decode($response->streamedContent(),true,512,JSON_THROW_ON_ERROR);
    }

    public function test_two_accounts_keep_personal_data_separate_through_export_and_explicit_deletion(): void
    {
        config([
            'library.enabled'=>true,'playtime.enabled'=>true,'playtime.sessions_http_enabled'=>true,'playtime.easyrpg_tracking_enabled'=>true,
            'playtime.maintenance_enabled'=>false,'playtime.community_consent_enabled'=>false,
            'playtime.community_aggregation_enabled'=>false,
        ]);
        $a = ArchiveFixtures::account('gate-625-member');
        $b = ArchiveFixtures::account('gate-625-admin','admin');
        $game = ArchiveFixtures::game($a);
        $hidden = ArchiveFixtures::game($a);
        $g = $game['game'];
        $h = $hidden['game'];
        $path = '/library/games/'.$g;
        $time = '/playtime/data/games/'.$g;
        $api = '/api/v3/users/me/lists';
        $notes = ['GATE625-A-private-note 🎮','GATE625-B-private-note 🐉'];
        $titles = ['GATE625-A-private-list 🎮','GATE625-B-private-list 🐉'];
        $descriptions = ['GATE625-A-description 日本語 🎮','GATE625-B-description 日本語 🐉'];
        $keys = ['00000000-0000-4000-8000-000000000625','00000000-0000-4000-8000-000000000626'];
        $legacy = DB::table('user_lists')->insertGetId([
            'user_id'=>$a->id,'title'=>'GATE625 legacy public list','desc_md'=>'Synthetic legacy',
            'desc_html'=>'Synthetic legacy','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('user_list_items')->insert([
            'list_id'=>$legacy,'user_id'=>$a->id,'content_id'=>$g,'content_type'=>'game',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $legacySnapshot = fn () => [
            DB::table('user_lists')->where('id',$legacy)->first(),
            DB::table('user_list_items')->where('list_id',$legacy)->orderBy('id')->get()->all(),
        ];
        $legacyBefore = $legacySnapshot();

        foreach (['/library/export','/library/privacy','/lists/export','/playtime/data/export'] as $url) {
            $this->getJson($url)->assertUnauthorized()->assertHeader('Cache-Control','no-store, private');
        }

        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        });
        $this->withSession(['_token'=>'gate625-csrf'])->withHeader('X-CSRF-TOKEN','gate625-csrf');
        $ids = [];
        $items = [];
        $this->freezeSecond();
        foreach ([$a,$b] as $i=>$account) {
            $status = $i===0 ? 'playing' : 'completed';
            $favorite = $i===0 ? '1' : '0';
            $this->actingAs($account);
            $this->post($path,['status'=>$status,'favorite'=>$favorite,'note'=>$notes[$i]])->assertRedirect($path);
            $this->get($path)->assertOk()->assertSee($notes[$i])->assertDontSee($notes[1-$i]);
            $this->postJson($time.'/manual',['seconds'=>123+333*$i,'revision'=>0,'generation'=>0])->assertOk();
            $start = ['game_id'=>$g,'gamefile_id'=>$game['file'],'session_key'=>$keys[$i],'generation'=>0];
            $launch=$this->trackingHeaders($game);
            $this->postJson('/playtime/data/sessions/start',$start,$launch)->assertOk();
            $this->travel(15+10*$i)->seconds();
            $this->postJson('/playtime/data/sessions/event',['session_key'=>$keys[$i],'sequence'=>1,'event'=>'end','generation'=>0],$launch)
                ->assertOk()->assertJsonPath('data.seconds',15+10*$i);
            DB::table('users')->where('id',$account->id)->update(['api_token'=>hash('sha256','gate625-token-'.$i)]);
            $headers = ['Authorization'=>'Bearer gate625-token-'.$i];
            if ($i===0) {
                $this->post('/lists/create',['title'=>$titles[$i],'desc'=>$descriptions[$i],'visibility'=>'private'])->assertRedirect();
                $id = (int)DB::table('user_lists')->where('user_id',$account->id)->where('is_public',0)->value('id');
                $this->post('/lists/'.$id.'/add_game/'.$g)->assertRedirect();
            } else {
                $id = (int)$this->postJson($api,['title'=>$titles[$i],'desc'=>$descriptions[$i],'visibility'=>'private'],$headers)
                    ->assertCreated()->assertJsonPath('data.title',$titles[$i])->json('data.id');
                $this->postJson($api.'/'.$id.'/items',['game_id'=>$g],$headers)->assertOk();
            }
            $ids[$i] = $id;
            $items[$i] = (int)DB::table('user_list_items')->where('list_id',$id)->value('id');
            $this->assertGreaterThan(0,$id);
            $this->assertGreaterThan(0,$items[$i]);
        }
        // A second entry becomes invisible after creation. Its owner still has
        // access to the private state via export and explicit removal.
        $this->actingAs($a)->post('/library/games/'.$h,['status'=>'planned','favorite'=>'0','note'=>'GATE625-hidden-A'])->assertRedirect();
        $this->post('/lists/'.$ids[0].'/add_game/'.$h)->assertRedirect();
        DB::table('games')->where('id',$h)->update(['nsfw'=>1]);
        $this->get('/library/games/'.$h)->assertNotFound();

        $otherSnapshot = function () use ($b,$ids) {
            return [
                DB::table('user_game_states')->where('user_id',$b->id)->selectRaw('id,game_id,status,favorite,HEX(note) AS note_bytes,created_at,updated_at')->orderBy('id')->get()->all(),
                DB::table('user_manual_playtimes')->where('user_id',$b->id)->orderBy('id')->get()->all(),
                DB::table('play_sessions')->where('user_id',$b->id)->orderBy('id')->get()->all(),
                DB::table('user_lists')->where('id',$ids[1])->selectRaw('id,user_id,is_public,HEX(title) AS title_bytes,HEX(desc_md) AS description_bytes,created_at,updated_at')->first(),
                DB::table('user_list_items')->where('list_id',$ids[1])->orderBy('id')->get()->all(),
            ];
        };
        $beforeB = $otherSnapshot();
        foreach ([$a,$b] as $i=>$account) {
            $other = $i===0 ? $b : $a;
            $this->actingAs($account);
            $this->get('/library')->assertOk()->assertSee($notes[$i])->assertDontSee($notes[1-$i]);
            $this->get($path)->assertOk()->assertSee($notes[$i])->assertDontSee($notes[1-$i]);
            $this->get($time)->assertOk()->assertJsonPath('data.manual.seconds',123+333*$i)
                ->assertJsonPath('data.automatic_seconds',15+10*$i)
                ->assertJsonPath('data.files.'.$game['file'],15+10*$i);
            $this->postJson('/playtime/data/sessions/event',['session_key'=>$keys[1-$i],'sequence'=>2,'event'=>'end','generation'=>0],$this->trackingHeaders($game))->assertNotFound();
            $this->get('/lists/'.$account->id.'/show/'.$ids[$i])->assertOk()->assertSee($titles[$i])->assertDontSee($titles[1-$i]);
            $this->get('/lists/'.$other->id.'/show/'.$ids[1-$i])->assertNotFound();
            $this->get('/lists/'.$other->id)->assertOk()->assertDontSee($titles[1-$i])->assertDontSee('data-collections-export',false);
            $this->get('/users/'.$other->id)->assertOk()->assertDontSee($titles[1-$i])->assertDontSee($notes[1-$i]);
            $this->get('/games/'.$g)->assertOk()->assertDontSee($notes[0])->assertDontSee($notes[1])->assertDontSee($titles[1-$i]);
            $this->postJson('/lists/delete/'.$ids[1-$i])->assertNotFound();
            $this->postJson($path,['status'=>'planned','favorite'=>true,'note'=>'Rejected fixture','user_id'=>$other->id])->assertUnprocessable();
            $this->postJson($time.'/manual',['seconds'=>999,'revision'=>1,'generation'=>0,'user_id'=>$other->id])->assertUnprocessable();

            $headers = ['Authorization'=>'Bearer gate625-token-'.$i];
            $this->getJson('/api/v3/lists/'.$ids[$i],$headers)->assertNotFound();
            $this->getJson('/api/v3/lists/'.$ids[1-$i],$headers)->assertNotFound();
            $this->getJson('/api/v3/users/'.$other->id.'/lists',$headers)->assertOk()->assertDontSee('GATE625-'.($i===0?'B':'A').'-private-list');
            $this->getJson('/api/v3/games/'.$g,$headers)->assertOk()->assertDontSee('GATE625-A-private-note')->assertDontSee('GATE625-B-private-note')
                ->assertJsonMissingPath('data.playtime')->assertJsonMissingPath('data.library');
            // A real bearer token must not inherit the session actor or target a foreign private list.
            $this->actingAs($other)->putJson($api.'/'.$ids[1-$i],['title'=>'Rejected fixture'],$headers)->assertNotFound();
            $this->postJson($api.'/'.$ids[1-$i].'/items',['game_id'=>$g],$headers)->assertNotFound();
            $this->deleteJson($api.'/'.$ids[1-$i].'/items/'.$items[1-$i],[],$headers)->assertNotFound();
            $this->deleteJson($api.'/'.$ids[1-$i],[],$headers)->assertNotFound();
            $this->deleteJson($api.'/'.$ids[$i].'/items/'.$items[1-$i],[],$headers)->assertNotFound();

            $this->actingAs($account);
            foreach (['/library/export','/lists/export','/playtime/data/export'] as $url) {
                $this->getJson($url.'?user_id='.$other->id)->assertUnprocessable();
            }
            $library = $this->exportRows('/library/export','rmarchiv-library.json');
            $this->assertCount($i===0?2:1,$library);
            $own = collect($library)->firstWhere('game_id',$g);
            $this->assertSame($notes[$i],$own['note']);
            $this->assertSame($i===0?'playing':'completed',$own['status']);
            $this->assertSame($i===0,$own['favorite']);
            $this->assertArrayNotHasKey('user_id',$own);
            if ($i===0) {
                $this->assertSame('GATE625-hidden-A',collect($library)->firstWhere('game_id',$h)['note']);
            }
            $collections = $this->exportRows('/lists/export','rmarchiv-collections.json');
            $this->assertCount($i===0?2:1,$collections);
            $own = collect($collections)->firstWhere('id',$ids[$i]);
            $this->assertSame($titles[$i],$own['title']);
            $this->assertSame($descriptions[$i],$own['description']);
            $this->assertFalse($own['is_public']);
            $this->assertSame($i===0?[$g,$h]:[$g],array_map('intval',array_column($own['items'],'content_id')));
            $this->assertArrayNotHasKey('user_id',$own);
            foreach ($own['items'] as $item) $this->assertArrayNotHasKey('user_id',$item);
            $times = $this->exportRows('/playtime/data/export','rmarchiv-playtime.json');
            $this->assertSame(['manual','automatic'],array_column($times,'kind'));
            $this->assertSame([123+333*$i,15+10*$i],array_column($times,'seconds'));
            foreach ($times as $row) {
                $this->assertArrayNotHasKey('user_id',$row);
                $this->assertArrayNotHasKey('session_key',$row);
            }
        }
        $this->assertEquals($beforeB,$otherSnapshot());
        $this->assertEquals($legacyBefore,$legacySnapshot());

        // Disable collection, not privacy rights. Remove only A's records.
        config(['library.enabled'=>false,'playtime.enabled'=>false,'playtime.sessions_http_enabled'=>false]);
        $this->actingAs($a)->get('/library')->assertNotFound();
        $this->get('/library/privacy')->assertOk()->assertSee('data-library-privacy-game="'.$h.'"',false)
            ->assertDontSee($notes[1])->assertHeader('Cache-Control','no-store, private');
        $this->assertCount(2,$this->exportRows('/library/export','rmarchiv-library.json'));
        $this->assertCount(2,$this->exportRows('/playtime/data/export','rmarchiv-playtime.json'));
        $this->postJson($path.'/remove',['confirm'=>'1'],['X-CSRF-TOKEN'=>'wrong'])->assertStatus(419);
        $this->postJson($path.'/remove',['confirm'=>'1','user_id'=>$b->id])->assertUnprocessable();
        $this->post($path.'/remove',[])->assertUnprocessable();
        $this->post($path.'/remove',['confirm'=>'1'])->assertRedirect('/library/privacy');
        $this->post('/library/games/'.$h.'/remove',['confirm'=>'1'])->assertRedirect('/library/privacy');
        $this->post($path.'/remove',['confirm'=>'1'])->assertRedirect('/library/privacy');
        $this->assertSame([],$this->exportRows('/library/export','rmarchiv-library.json'));
        $this->get('/library/privacy')->assertOk()->assertSee('data-library-privacy-empty',false);
        // Library removal does not erase unrelated personal data.
        $this->assertCount(2,$this->exportRows('/playtime/data/export','rmarchiv-playtime.json'));
        $this->assertCount(2,$this->exportRows('/lists/export','rmarchiv-collections.json'));

        $this->postJson('/playtime/data/privacy/erase',['confirm'=>true,'generation'=>0,'user_id'=>$b->id])->assertUnprocessable();
        $this->postJson('/playtime/data/privacy/erase',['confirm'=>true,'generation'=>0])->assertOk()->assertJsonPath('data.generation',1);
        $this->assertSame([],$this->exportRows('/playtime/data/export','rmarchiv-playtime.json'));
        $this->assertDatabaseMissing('play_sessions',['user_id'=>$a->id]);
        $this->assertDatabaseMissing('user_manual_playtimes',['user_id'=>$a->id]);
        $this->assertCount(2,$this->exportRows('/lists/export','rmarchiv-collections.json'));

        $this->post('/lists/delete/'.$ids[0])->assertRedirect();
        $this->assertDatabaseMissing('user_lists',['id'=>$ids[0]]);
        $this->assertDatabaseMissing('user_list_items',['list_id'=>$ids[0]]);
        $remaining = $this->exportRows('/lists/export','rmarchiv-collections.json');
        $this->assertSame([$legacy],array_map('intval',array_column($remaining,'id')));
        $this->assertEquals($beforeB,$otherSnapshot());
        $this->assertEquals($legacyBefore,$legacySnapshot());
        $this->assertDatabaseHas('games',['id'=>$g]);
        $this->assertDatabaseHas('games',['id'=>$h]);
        $this->assertDatabaseHas('games_files',['id'=>$game['file']]);

        $this->actingAs($b);
        $this->assertCount(1,$this->exportRows('/library/export','rmarchiv-library.json'));
        $this->assertSame([456,25],array_column($this->exportRows('/playtime/data/export','rmarchiv-playtime.json'),'seconds'));
        $this->assertCount(1,$this->exportRows('/lists/export','rmarchiv-collections.json'));
        $this->get('/library/privacy')->assertOk()->assertDontSee('data-library-privacy-game="'.$h.'"',false);

        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.sessions_http_enabled'=>true]);
        $this->actingAs($a)->postJson($time.'/manual',['seconds'=>123,'revision'=>0,'generation'=>0])->assertConflict();
        $this->postJson('/playtime/data/sessions/start',['game_id'=>$g,'gamefile_id'=>$game['file'],'session_key'=>$keys[0],'generation'=>0],$this->trackingHeaders($game))->assertConflict();
        $this->assertDatabaseMissing('user_manual_playtimes',['user_id'=>$a->id]);
        $this->assertDatabaseMissing('play_sessions',['user_id'=>$a->id]);
        // Positive bearer deletion of B's private collection. The public legacy list survives.
        $this->actingAs($a)->deleteJson($api.'/'.$ids[1],[],['Authorization'=>'Bearer gate625-token-1'])->assertOk();
        $this->assertDatabaseMissing('user_lists',['id'=>$ids[1]]);
        $this->assertDatabaseMissing('user_list_items',['list_id'=>$ids[1]]);
        $this->assertEquals($legacyBefore,$legacySnapshot());
        $this->actingAs($b);
        $this->assertSame([],$this->exportRows('/lists/export','rmarchiv-collections.json'));
        $this->assertSame($notes[1],$this->exportRows('/library/export','rmarchiv-library.json')[0]['note']);
        $this->assertSame([456,25],array_column($this->exportRows('/playtime/data/export','rmarchiv-playtime.json'),'seconds'));
        $this->assertDatabaseCount('playtime_community_consents',0);
        // RefreshDatabase rolls back the complete synthetic transaction on teardown,
        // including both accounts, legacy list, times and remaining data.
    }
}
