<?php

namespace App\Services;

use App\Models\User;
use Cmgmyr\Messenger\Models\Message;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class MessageAttachments
{
    public const DISK = 'message_attachments';
    public const FOLDER = 'images';
    public const URL_PREFIX = '/storage/message-attachments/';
    private const NAME = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:jpg|jpeg|png|gif|webp)';
    private const DRAFT_HOURS = 24;
    private const MAX_DRAFTS = 32;

    public function upload(User $owner, UploadedFile $file): string
    {
        abort_if($owner->isBanned(), 403);
        $extension = strtolower($file->getClientOriginalExtension());
        abort_unless(UploadContent::image($file->getRealPath(), $extension), 422);
        $filename = Str::uuid()->toString().'.'.$extension;
        $relative = self::FOLDER.'/'.$filename;
        $disk = Storage::disk(self::DISK);
        $written = false;
        try {
            DB::transaction(function () use ($owner, $file, $filename, $disk, &$written) {
                User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
                $recent = DB::table('message_attachments')->where('user_id', $owner->id)
                    ->whereNull('message_id')->where('created_at', '>=', now()->subHours(self::DRAFT_HOURS))->count();
                abort_if($recent >= self::MAX_DRAFTS, 429);
                abort_if($disk->exists(self::FOLDER.'/'.$filename), 503);
                $written = $disk->putFileAs(self::FOLDER, $file, $filename) === self::FOLDER.'/'.$filename;
                abort_unless($written, 503);
                DB::table('message_attachments')->insert([
                    'filename' => $filename, 'user_id' => $owner->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            // No publication without a registry row. Do not remove bytes if the
            // transaction outcome cannot be established.
            try {
                if ($written && !DB::table('message_attachments')->where('filename', $filename)->exists()) {
                    $disk->delete($relative);
                }
            } catch (\Throwable) {
                report(new \RuntimeException('Private attachment upload outcome requires review.'));
            }
            throw $exception;
        }

        return self::URL_PREFIX.$filename;
    }

    public static function names(?string $body): array
    {
        preg_match_all('~'.preg_quote(self::URL_PREFIX, '~').'('.self::NAME.')(?![a-zA-Z0-9._-])~', $body ?? '', $matches);
        return array_values(array_unique($matches[1]));
    }

    /** Called inside the same transaction that persists the message. */
    public function bind(Message $message, User $sender): void
    {
        $names = self::names($message->body);
        abort_if(count($names) > self::MAX_DRAFTS, 422);
        sort($names);
        foreach ($names as $name) {
            $attachment = DB::table('message_attachments')->where('filename', $name)->lockForUpdate()->first();
            abort_unless($attachment, 404);
            if ($attachment->message_id !== null) {
                $existing = Message::find($attachment->message_id);
                abort_unless($existing && (int) $existing->thread_id === (int) $message->thread_id
                    && in_array($name, self::names($existing->body), true), 404);
                continue;
            }
            abort_unless((int) $attachment->user_id === (int) $sender->id
                && $this->draftValid($attachment), 404);
            DB::table('message_attachments')->where('filename', $name)->update([
                'message_id' => $message->id, 'updated_at' => now(),
            ]);
        }
    }

    public function readable(string $filename, ?User $viewer): bool
    {
        if (!$viewer || $viewer->isBanned() || !preg_match('~\A'.self::NAME.'\z~', $filename)) {
            return false;
        }
        $attachment = DB::table('message_attachments')->where('filename', $filename)->first();
        if (!$attachment) {
            return false;
        }
        if ($attachment->message_id === null) {
            return (int) $attachment->user_id === (int) $viewer->id && $this->draftValid($attachment);
        }

        $message = Message::find($attachment->message_id);
        $thread = $message?->thread;
        return $thread !== null && in_array($filename, self::names($message->body), true)
            && Gate::forUser($viewer)->allows('view', $thread);
    }

    private function draftValid(object $attachment): bool
    {
        return \Illuminate\Support\Carbon::parse($attachment->created_at)->gte(now()->subHours(self::DRAFT_HOURS));
    }
}
