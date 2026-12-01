<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class IntegrationAccessPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function grant(string $role, string ...$permissions): void
    {
        $roleId = DB::table('user_roles')->where('name', $role)->value('id');
        foreach ($permissions as $permission) {
            $id = DB::table('user_permissions')->where('name', $permission)->value('id')
                ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
            DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
        }
    }

    private function token($user): array
    {
        $token = 'integration-fixture-'.$user->id;
        DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', $token)]);
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_events_access_registration_and_api(): void
    {
        $admin = ArchiveFixtures::account('events-admin', 'admin');
        $second = ArchiveFixtures::account('events-second', 'admin');
        $member = ArchiveFixtures::account('events-member');
        $this->grant('admin', 'admin-user');
        $data = ['title' => 'Fixture event', 'desc' => 'Fixture description', 'start' => now()->addDays(2)->toDateTimeString(),
            'end' => now()->addDays(3)->toDateTimeString(), 'slots' => 1, 'price' => 0,
            'reg_allowed' => 'on', 'reg_start' => now()->subDay()->toDateString(), 'reg_end' => now()->addDay()->toDateString()];
        $this->actingAs($member)->postJson('/events', $data)->assertForbidden();
        $this->actingAs($admin)->postJson('/events', [...$data, 'end' => now()->subDay()->toDateTimeString()])->assertUnprocessable();
        $this->post('/events', $data)->assertRedirect();
        $id = DB::table('events')->where('title', $data['title'])->value('id');
        $this->post('/events/register/'.$id)->assertRedirect();
        $this->post('/events/register/'.$id)->assertRedirect();
        $this->assertSame(1, DB::table('event_user_registered')->where('event_id', $id)->count());
        $this->actingAs($second)->postJson('/events/register/'.$id)->assertConflict();
        $this->put('/events/'.$id, [...$data, 'slots' => 0])->assertRedirect();
        $this->post('/events/register/'.$id)->assertRedirect();
        $this->assertSame(2, DB::table('event_user_registered')->where('event_id', $id)->count());
        $this->getJson('/api/v3/events/'.$id, $this->token($member))->assertForbidden();
        $this->getJson('/api/v3/events/'.$id, $this->token($admin))->assertOk()->assertJsonPath('data.slots', 0);
    }

    public function test_webhook_fails_closed_and_debug_mutations_require_permission(): void
    {
        config(['services.telegram.webhook_secret' => null]);
        $this->postJson('/tlg/webhook', [])->assertForbidden();
        config(['services.telegram.webhook_secret' => 'synthetic-webhook-secret']);
        $this->postJson('/tlg/webhook', [], ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertForbidden();
        $this->postJson('/tlg/webhook', [], ['X-Telegram-Bot-Api-Secret-Token' => 'synthetic-webhook-secret'])->assertNoContent();
        $this->getJson('/data/on')->assertStatus(405);
        $this->getJson('/data/off')->assertStatus(405);
        $this->postJson('/data/on')->assertForbidden();
        $this->postJson('/data/off')->assertForbidden();
        $this->getJson('/data/onoff')->assertForbidden();
    }

    public function test_api_forum_and_ratings_use_web_permissions(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $writer = ArchiveFixtures::account('api-writer', 'writer');
        $other = ArchiveFixtures::account('api-no-rights');
        $this->grant('writer', 'create-threads', 'create-posts', 'create-game-comments');
        $cat = DB::table('board_cats')->insertGetId(['order' => 1, 'title' => 'Fixture category', 'desc' => 'Fixture',
            'last_user_id' => $writer->id, 'last_created_at' => now(), 'created_at' => now()]);
        $a = $this->token($writer);
        $b = $this->token($other);
        $data = ['cat_id' => $cat, 'title' => 'Fixture thread', 'message' => 'Fixture body'];
        $this->postJson('/api/v3/forum/threads', $data, $b)->assertForbidden();
        $id = $this->postJson('/api/v3/forum/threads', $data, $a)->assertCreated()->json('data.thread_id');
        $this->postJson('/api/v3/forum/threads/'.$id.'/posts', ['message' => 'Reply'], $b)->assertForbidden();
        $this->postJson('/api/v3/forum/threads/'.$id.'/posts', ['message' => 'Reply'], $a)->assertCreated();
        DB::table('board_threads')->where('id', $id)->update(['closed' => 1]);
        $this->postJson('/api/v3/forum/threads/'.$id.'/posts', ['message' => 'Closed'], $a)->assertConflict();
        $game = ArchiveFixtures::game($writer);
        $url = '/api/v3/games/'.$game['game'].'/ratings';
        $this->postJson($url, ['rating' => 'up'], $b)->assertForbidden();
        $this->postJson($url, ['rating' => 'up'], $a)->assertCreated();
        $this->postJson($url, ['rating' => 'down'], $a)->assertConflict();
    }

    public function test_api_messages_hide_inactive_participants_and_deleted_messages(): void
    {
        $owner = ArchiveFixtures::account('api-message-owner');
        $other = ArchiveFixtures::account('api-message-other');
        $thread = \Cmgmyr\Messenger\Models\Thread::create(['subject' => 'Fixture secret']);
        $thread->addParticipant([$owner->id, $other->id]);
        $message = \Cmgmyr\Messenger\Models\Message::create(['thread_id' => $thread->id, 'user_id' => $owner->id, 'body' => 'Visible']);
        $deleted = \Cmgmyr\Messenger\Models\Message::create(['thread_id' => $thread->id, 'user_id' => $owner->id, 'body' => 'Deleted']);
        $deleted->delete();
        DB::table('messenger_participants')->where('thread_id', $thread->id)->where('user_id', $other->id)->update(['deleted_at' => now()]);
        $url = '/api/v3/messages/threads';
        $headers = $this->token($other);
        $this->getJson($url, $headers)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'/'.$thread->id, $headers)->assertNotFound();
        $this->getJson($url.'/'.$thread->id.'/messages', $headers)->assertNotFound();
        $this->getJson($url.'/'.$thread->id.'/messages', $this->token($owner))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'Visible');
    }

    public function test_legacy_api_missing_and_invalid_ids(): void
    {
        $this->getJson('/api/games/999999999')->assertNotFound();
        $this->getJson('/api/developer/999999999')->assertNotFound();
        $this->getJson('/api/client/games/invalid')->assertUnprocessable();
        $this->getJson('/api/client/screenshots/999999999')->assertNotFound();
        $this->getJson('/api/client/developers')->assertOk();
        $this->getJson('/api/easyrpg/unknown')->assertNotFound();
        $this->postJson('/api/v2/auth/login', [])->assertStatus(501);
        $this->postJson('/api/v3/auth/login', ['email' => ['bad'], 'password' => 'fixture'])->assertUnprocessable();
    }
}
