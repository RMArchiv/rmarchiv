<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class DeveloperInternalQaVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $owner = ArchiveFixtures::account('developer-qa-fixture-owner');
        $game = ArchiveFixtures::game($owner);
        $public = DB::table('developer')->insertGetId([
            'name' => 'Public QAVisibilityFixture', 'short' => '', 'website_url' => '',
            'user_id' => $owner->id, 'internal_qa' => 0,
        ]);
        $qa = DB::table('developer')->insertGetId([
            'name' => 'Private QAVisibilityNeedle', 'short' => '', 'website_url' => '',
            'user_id' => $owner->id, 'internal_qa' => 1,
        ]);
        foreach ([$public, $qa] as $developer) {
            DB::table('games_developer')->insert([
                'developer_id' => $developer, 'game_id' => $game['game'], 'user_id' => $owner->id,
            ]);
        }

        return [$owner, $public, $qa];
    }

    private function token($user): array
    {
        $token = 'developer-qa-token-'.$user->id;
        DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', $token)]);
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_developer_classification_defaults_public_and_cannot_be_mass_assigned_or_model_updated(): void
    {
        $owner = ArchiveFixtures::account('developer-qa-model-owner');
        $developer = \App\Models\Developer::create([
            'name' => 'Synthetic default-public developer', 'short' => '', 'website_url' => '',
            'user_id' => $owner->id, 'internal_qa' => true,
        ]);

        $this->assertFalse($developer->fresh()->internal_qa);
        DB::table('developer')->where('id', $developer->id)->update(['internal_qa' => 1]);
        $developer = \App\Models\Developer::findOrFail($developer->id);
        $this->expectException(\LogicException::class);
        $developer->internal_qa = false;
        $developer->save();
    }

    public function test_guest_member_and_owner_visibility_across_developer_entry_points(): void
    {
        [$fixtureOwner, $public, $qa] = $this->fixture();
        $member = ArchiveFixtures::account('developer-qa-fixture-member');
        $owner = ArchiveFixtures::account('developer-qa-fixture-qa-owner', 'owner');

        // Web profile and developer directory.
        $this->get('/developer/'.$qa)->assertNotFound();
        $this->get('/developer')->assertOk()->assertDontSee('Private QAVisibilityNeedle');
        $this->actingAs($member)->get('/developer/'.$qa)->assertNotFound();
        $this->actingAs($member)->get('/developer')->assertOk()->assertDontSee('Private QAVisibilityNeedle');
        $this->actingAs($owner)->get('/developer/'.$qa)->assertOk()->assertSee('Private QAVisibilityNeedle');
        $this->actingAs($owner)->get('/developer')->assertOk()->assertDontSee('Private QAVisibilityNeedle');
        $this->get('/staff/archive')->assertOk()->assertSee('Private QAVisibilityNeedle')->assertDontSee('Public QAVisibilityFixture');

        // Normal category search and typo-tolerant search both use the same SQL boundary.
        auth()->logout();
        $this->get('/search/relevance/asc/QAVisibilityNeedle?category=developers')->assertOk()->assertDontSee('Private QAVisibilityNeedle');
        $this->getJson('/ac_developer/QAVisibilityNeedle')->assertOk()->assertJsonMissing(['id' => $qa]);
        $this->get('/search/relevance/asc/QAVisibiltyNeedle?category=developers')->assertOk()->assertDontSee('Private QAVisibilityNeedle');
        $this->actingAs($member)->get('/search/relevance/asc/QAVisibilityNeedle?category=developers')->assertOk()->assertDontSee('Private QAVisibilityNeedle');
        $this->actingAs($member)->getJson('/ac_developer/QAVisibilityNeedle')->assertOk()->assertJsonMissing(['id' => $qa]);
        $this->actingAs($owner)->get('/search/relevance/asc/QAVisibilityNeedle?category=developers')->assertOk()->assertDontSee('Private QAVisibilityNeedle');
        $this->actingAs($owner)->getJson('/ac_developer/QAVisibilityNeedle')->assertOk()->assertJsonFragment(['id' => $qa, 'value' => 'Private QAVisibilityNeedle']);

        // Legacy v1 single-resource, v3 list/detail and client list API.
        auth()->logout();
        $this->getJson('/api/developer/'.$qa)->assertNotFound();
        $this->getJson('/api/v3/developers')->assertOk()->assertJsonMissing(['id' => $qa]);
        $this->getJson('/api/v3/developers/'.$qa)->assertNotFound();
        $this->getJson('/api/client/developers')->assertOk()->assertJsonMissing(['id' => $qa]);
        $this->getJson('/api/developer/'.$public)->assertOk();
        $this->actingAs($member)->getJson('/api/developer/'.$qa)->assertNotFound();
        $this->actingAs($member)->getJson('/api/v3/developers')->assertOk()->assertJsonMissing(['id' => $qa]);
        $this->actingAs($member)->getJson('/api/v3/developers/'.$qa)->assertNotFound();
        $this->actingAs($member)->getJson('/api/client/developers')->assertOk()->assertJsonMissing(['id' => $qa]);
        $this->actingAs($owner)->getJson('/api/developer/'.$qa)->assertNotFound();
        $this->actingAs($owner)->getJson('/api/v3/developers')->assertOk()->assertJsonMissing(['id' => $qa]);
        $this->actingAs($owner)->getJson('/api/v3/developers/'.$qa)->assertNotFound();
        $this->actingAs($owner)->getJson('/api/client/developers')->assertOk()->assertJsonMissing(['id' => $qa]);

        $this->assertDatabaseHas('developer', ['id' => $public, 'internal_qa' => 0]);
        $this->assertDatabaseHas('developer', ['id' => $qa, 'internal_qa' => 1]);
    }
}
