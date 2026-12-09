<?php

declare(strict_types=1);

namespace Tests;

use Cmgmyr\Messenger\Models\Message;
use Cmgmyr\Messenger\Models\Participant;
use Cmgmyr\Messenger\Models\Thread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ArchiveFixtures;

final class MessageAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private function upload(): string
    {
        return $this->postJson('/attachment/message', [
            'upload' => UploadedFile::fake()->image('fixture.png', 16, 16),
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('url');
    }

    public function test_private_message_image_is_owner_only_until_sent_then_participant_only(): void
    {
        $sender = ArchiveFixtures::account('media-sender');
        $recipient = ArchiveFixtures::account('media-recipient');
        $outsider = ArchiveFixtures::account('media-outsider', 'admin');
        $this->postJson('/attachment/message')->assertUnauthorized();
        $this->actingAs($sender)->get('/messages/create')->assertOk()
            ->assertSee('data-upload-url="/attachment/message"', false);
        $this->from('/messages/create')->post('/messages', [
            'subject' => 'Retained fixture subject', 'msg' => '', 'recipients' => [$recipient->id],
        ])->assertRedirect('/messages/create')->assertSessionHasErrors('msg');
        $this->get('/messages/create')->assertOk()->assertSee('value="Retained fixture subject"', false)
            ->assertSee('name="recipients[]" value="'.$recipient->id.'"', false);
        $this->assertDatabaseCount((new Thread())->getTable(), 0);
        $url = $this->upload();
        $name = basename($url);
        $this->assertStringStartsWith('/storage/message-attachments/', $url);
        $this->assertDatabaseHas('message_attachments', ['filename' => $name, 'user_id' => $sender->id, 'message_id' => null]);
        Storage::disk('message_attachments')->assertExists('images/'.$name);
        Storage::disk('local')->assertMissing('attachments/'.$name);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->head($url)->assertOk();
        Auth::logout();
        $this->get($url)->assertNotFound();
        $this->actingAs($recipient)->get($url)->assertNotFound();
        $this->actingAs($outsider)->get($url)->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        $body = '![fixture]('.$url.')';
        $this->postJson('/messages', ['subject' => 'Foreign draft', 'msg' => $body, 'recipients' => [$recipient->id]])
            ->assertNotFound();
        $this->assertDatabaseCount((new Thread())->getTable(), 0);

        $this->actingAs($sender)->post('/messages', [
            'subject' => 'Private fixture', 'msg' => $body, 'recipients' => [$recipient->id],
        ])->assertRedirect('/messages');
        $message = Message::where('body', $body)->firstOrFail();
        $this->assertDatabaseHas('message_attachments', ['filename' => $name, 'message_id' => $message->id]);
        $this->get('/messages')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('rm-pm-thread', false)->assertSee('Private fixture');
        $this->get('/messages/'.$message->thread_id.'?page=1')->assertOk()->assertSee($url, false)
            ->assertHeader('Cache-Control', 'no-store, private')->assertSee('rm-pm-own', false)
            ->assertSee('data-upload-url="/attachment/message"', false);
        $this->get($url)->assertOk();
        $this->actingAs($recipient)->get($url)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag')
            ->assertHeaderMissing('Last-Modified');
        // A retained registry row is not a grant once the original reference
        // has been removed. Conditional and partial requests must reauthorize.
        DB::table($message->getTable())->where('id',$message->id)->update(['body'=>'Reference removed']);
        $headers=['If-None-Match'=>'*','If-Modified-Since'=>'Wed, 09 Dec 2026 23:59:59 GMT','Range'=>'bytes=0-9'];
        $this->get($url,$headers)->assertNotFound()->assertHeader('Cache-Control','no-store, private');
        $this->head($url,$headers)->assertNotFound()->assertHeaderMissing('Last-Modified');
        $this->actingAs($sender)->get($url)->assertNotFound();
        $this->putJson('/messages/'.$message->thread_id,['msg'=>'Reuse '.$body])->assertNotFound();
        DB::table($message->getTable())->where('id',$message->id)->update(['body'=>$body]);
        $this->actingAs($recipient)->get($url)->assertOk();
        $this->actingAs($outsider)->get($url)->assertNotFound();
        $this->get('/storage/attachments/'.$name)->assertNotFound();
        $this->get('/storage/images/'.$name)->assertNotFound();

        $this->actingAs($sender)->postJson('/messages', [
            'subject' => 'Cross-thread reuse', 'msg' => $body, 'recipients' => [$outsider->id],
        ])->assertNotFound();
        $this->assertDatabaseCount((new Thread())->getTable(), 1);
        $this->actingAs($recipient)->put('/messages/'.$message->thread_id, [
            'msg' => 'Reply '.$body,
        ])->assertRedirect();
        Participant::where('thread_id', $message->thread_id)->where('user_id', $recipient->id)->delete();
        $this->get($url)->assertNotFound();
        $this->actingAs($sender)->get($url)->assertOk();
        $message->delete();
        $this->get($url)->assertNotFound();
        Storage::disk('message_attachments')->assertExists('images/'.$name);
    }

    public function test_private_upload_validation_expiration_and_draft_budget(): void
    {
        $sender = ArchiveFixtures::account('media-draft');
        $recipient = ArchiveFixtures::account('media-draft-recipient');
        $banned = ArchiveFixtures::account('media-draft-banned', 'member', true);
        $this->actingAs($banned)->postJson('/attachment/message', [
            'upload' => UploadedFile::fake()->image('fixture.png'),
        ])->assertForbidden();
        $this->actingAs($sender)->postJson('/attachment/message', [
            'upload' => UploadedFile::fake()->createWithContent('fake.png', '<html>fixture</html>'),
        ])->assertUnprocessable();
        $url = $this->upload();
        DB::table('message_attachments')->where('filename', basename($url))->update(['created_at' => now()->subHours(25)]);
        $this->get($url)->assertNotFound();
        $this->postJson('/messages', ['subject' => 'Expired', 'msg' => '![fixture]('.$url.')', 'recipients' => [$recipient->id]])
            ->assertNotFound();
        $this->assertDatabaseCount((new Thread())->getTable(), 0);
        for ($i = 0; $i < 32; $i++) {
            DB::table('message_attachments')->insert([
                'filename' => Str::uuid()->toString().'.png', 'user_id' => $sender->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->postJson('/attachment/message', [
            'upload' => UploadedFile::fake()->image('fixture.png', 16, 16),
        ])->assertStatus(429);
        $this->assertDatabaseCount('message_attachments', 33);
    }
}
