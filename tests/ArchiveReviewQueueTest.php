<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ArchiveFixtures;

final class ArchiveReviewQueueTest extends TestCase
{
    use RefreshDatabase;

    private function receipt(int $file, string $state): void
    {
        DB::table('archive_file_checks')->insert([
            'gamefile_id' => $file, 'request_key' => (string) Str::uuid(),
            'status' => $state, 'checked_at' => now(),
            'sha256' => str_repeat('a',64), 'snapshot' => str_repeat('b',64),
        ]);
    }

    private function source(int $game, string $status, bool $withdrawn = false): void
    {
        DB::table('archive_sources')->insert([
            'game_id' => $game, 'kind' => 'website', 'status' => $status,
            'visibility' => 'private', 'source_label' => 'PRIVATE SOURCE CANARY',
            'evidence' => 'PRIVATE EVIDENCE CANARY', 'withdrawn_at' => $withdrawn ? now() : null,
        ]);
    }

    private function ids(string $filter): array
    {
        $r = $this->get('/preservation/review-queue?filter='.$filter)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee('PRIVATE SOURCE CANARY')->assertDontSee('PRIVATE EVIDENCE CANARY')
            ->assertDontSee(str_repeat('a',64))->assertDontSee(str_repeat('b',64))
            ->assertDontSee('rel="canonical"', false);
        return $r->viewData('games')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_private_filters_latest_receipt_and_visibility(): void
    {
        $admin = ArchiveFixtures::account('queue-admin','admin');
        $member = ArchiveFixtures::account('queue-member');
        $bannedActor = ArchiveFixtures::account('queue-banned','admin',true);
        $a = ArchiveFixtures::game($admin);
        $b = ArchiveFixtures::game($admin);
        $c = ArchiveFixtures::game($admin);
        $d = ArchiveFixtures::game($admin);
        $e = ArchiveFixtures::game($admin, false, true);
        $f = ArchiveFixtures::game($admin);
        $hidden = ArchiveFixtures::game($admin,true);
        $internal = ArchiveFixtures::game($admin);
        $deleted = ArchiveFixtures::game($admin);
        $banned = ArchiveFixtures::game($admin);
        DB::table('games')->where('id',$internal['game'])->update(['internal_qa'=>1]);
        DB::table('games')->where('id',$deleted['game'])->update(['deleted_at'=>now()]);
        DB::table('games')->where('id',$banned['game'])->update(['is_banned'=>1]);
        DB::table('games_files')->where('id',$f['file'])->update(['deleted_at'=>now()]);
        $this->source($a['game'],'approved');
        $this->source($b['game'],'approved',true);
        $this->source($c['game'],'pending');
        $this->source($d['game'],'rejected');
        $this->receipt($b['file'],'mismatch');
        $this->receipt($b['file'],'matched');
        $this->receipt($c['file'],'matched');
        $this->receipt($c['file'],'mismatch');
        $this->receipt($d['file'],'reference');
        $this->receipt($e['file'],'mismatch');
        $this->receipt($f['file'],'mismatch');

        $path = '/preservation/review-queue';
        $this->get($path)->assertRedirect(route('login'));
        $this->get('/missing')->assertOk()->assertDontSee(route('preservation.queue'));
        $this->actingAs($member)->get($path)->assertForbidden()->assertHeader('Cache-Control','no-store, private');
        $this->get('/missing')->assertOk()->assertDontSee(route('preservation.queue'));
        $this->actingAs($bannedActor)->get($path)->assertForbidden();
        $this->actingAs($admin);
        $this->assertSame([$b['game'],$c['game'],$d['game'],$e['game'],$f['game']],$this->ids('sources'));
        $this->assertSame([$a['game']],$this->ids('unchecked'));
        $this->assertSame([$c['game'],$d['game']],$this->ids('not_matched'));
        $this->get('/missing')->assertOk()->assertSee(route('preservation.queue'))->assertDontSee('PRIVATE EVIDENCE CANARY');
        foreach (['?filter[]=sources','?filter=unknown','?page=0','?page[]=1','?q=private'] as $query) {
            $this->get($path.$query)->assertUnprocessable()->assertHeader('Cache-Control','no-store, private');
        }
        $this->post($path)->assertStatus(405);
        $this->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->assertContains($hidden['game'],$this->ids('unchecked'));
        $this->assertDatabaseCount('archive_sources',4);
        $this->assertDatabaseCount('archive_file_checks',7);
    }

    public function test_pagination_is_bounded_and_preserves_filter(): void
    {
        $owner = ArchiveFixtures::account('queue-owner','owner');
        for ($i=0;$i<26;$i++) ArchiveFixtures::game($owner);
        $this->actingAs($owner);
        $r=$this->get('/preservation/review-queue?filter=unchecked')->assertOk();
        $this->assertSame(26,$r->viewData('games')->total());
        $this->assertCount(25,$r->viewData('games'));
        $r->assertSee('filter=unchecked',false);
        $second=$this->get('/preservation/review-queue?filter=unchecked&page=2')->assertOk();
        $this->assertCount(1,$second->viewData('games'));
        $this->assertEmpty(array_intersect($r->viewData('games')->pluck('id')->all(),$second->viewData('games')->pluck('id')->all()));
    }
}
