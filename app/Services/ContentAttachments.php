<?php

namespace App\Services;

use App\Models\News;
use App\Models\Game;
use App\Models\Event;
use App\Models\Comment;
use App\Models\UserList;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

final class ContentAttachments
{
    public const DISK = 'content_attachments';
    public const FOLDER = 'images';
    public const URL_PREFIX = '/storage/content-attachments/';
    private const NAME = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:jpg|jpeg|png|gif|webp)';
    private const MAX_DRAFTS = 32;
    private const DRAFT_HOURS = 24;
    private const CONTEXTS = [
        'news' => [News::class, 'news_id', 'news_md'],
        'report' => [UserReport::class, 'report_id', 'reason'],
        'game' => [Game::class, 'game_id', 'desc_md'],
        'event' => [Event::class, 'event_id', 'description'],
        'comment' => [Comment::class, 'comment_id', 'comment_md'],
        'list' => [UserList::class, 'list_id', 'desc_md'],
    ];

    public function upload(User $owner, UploadedFile $file, string $context): string
    {
        abort_unless(isset(self::CONTEXTS[$context]), 404);
        // CommentPolicy uses the same create permission for all four target types.
        $allowed = $context === 'comment'
            ? Gate::forUser($owner)->allows('create', [Comment::class, 'game'])
            : Gate::forUser($owner)->allows('create', self::CONTEXTS[$context][0]);
        abort_unless(!$owner->isBanned() && $allowed, 403);
        $extension = strtolower($file->getClientOriginalExtension());
        abort_unless(UploadContent::image($file->getRealPath(), $extension), 422);
        $filename = Str::uuid()->toString().'.'.$extension;
        $relative = self::FOLDER.'/'.$filename;
        $disk = Storage::disk(self::DISK);
        $written = false;
        try {
            DB::transaction(function () use ($owner, $context, $file, $filename, $disk, &$written) {
                User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
                $recent = DB::table('content_attachments')->where('user_id', $owner->id)
                    ->whereNull('news_id')->whereNull('report_id')->whereNull('game_id')->whereNull('event_id')->whereNull('comment_id')->whereNull('list_id')->whereNull('bound_at')
                    ->where('created_at', '>=', now()->subHours(self::DRAFT_HOURS))->count();
                abort_if($recent >= self::MAX_DRAFTS, 429);
                abort_if($disk->exists(self::FOLDER.'/'.$filename), 503);
                $written = $disk->putFileAs(self::FOLDER, $file, $filename) === self::FOLDER.'/'.$filename;
                abort_unless($written, 503);
                DB::table('content_attachments')->insert([
                    'filename' => $filename, 'user_id' => $owner->id, 'context' => $context,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            try {
                if ($written && !DB::table('content_attachments')->where('filename', $filename)->exists()) {
                    $disk->delete($relative);
                }
            } catch (\Throwable) {
                report(new \RuntimeException('Context attachment upload outcome requires review.'));
            }
            throw $exception;
        }

        return self::URL_PREFIX.$filename;
    }

    /** Extract only server-generated attachment names, never client filesystem paths. */
    public static function names(?string $text): array
    {
        preg_match_all('~'.preg_quote(self::URL_PREFIX, '~').'('.self::NAME.')(?![a-zA-Z0-9._-])~', $text ?? '', $matches);
        return array_values(array_unique($matches[1]));
    }

    /** Call within the transaction that creates or updates the owning record. */
    public function bind(News|UserReport|Game|Event|Comment|UserList $content, User $actor): void
    {
        $context = match (true) {
            $content instanceof News => 'news',
            $content instanceof UserReport => 'report',
            $content instanceof Game => 'game',
            $content instanceof Event => 'event',
            $content instanceof Comment => 'comment',
            $content instanceof UserList => 'list',
        };
        [, $column, $field] = self::CONTEXTS[$context];
        $names = self::names($content->{$field});
        abort_if(count($names) > self::MAX_DRAFTS, 422);
        sort($names);
        foreach ($names as $name) {
            $attachment = DB::table('content_attachments')->where('filename', $name)->lockForUpdate()->first();
            abort_unless($attachment && $attachment->context === $context
                && $this->validBinding($attachment, $column), 404);
            if ($attachment->{$column} !== null) {
                abort_unless((int) $attachment->{$column} === (int) $content->id, 404);
                continue;
            }
            abort_unless($attachment->bound_at === null && (int) $attachment->user_id === (int) $actor->id && $this->draftValid($attachment), 404);
            DB::table('content_attachments')->where('filename', $name)->update([
                $column => $content->id, 'bound_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function readable(string $filename, ?User $viewer): bool
    {
        if (!preg_match('~\A'.self::NAME.'\z~', $filename) || $viewer?->isBanned()) {
            return false;
        }
        $attachment = DB::table('content_attachments')->where('filename', $filename)->first();
        if (!$attachment) {
            return false;
        }
        $definition = self::CONTEXTS[$attachment->context] ?? null;
        if (!$definition) {
            return false;
        }
        [$model, $column, $field] = $definition;
        if (!$this->validBinding($attachment, $column)) {
            return false;
        }
        if ($attachment->{$column} === null) {
            return $attachment->bound_at === null && $viewer && (int) $attachment->user_id === (int) $viewer->id && $this->draftValid($attachment);
        }
        $content = $model::find($attachment->{$column});
        if (!$content || !in_array($filename, self::names($content->{$field}), true)) {
            return false;
        }
        if ($content instanceof Game) {
            if ($content->deleted_at !== null || ($content->internal_qa && !\App\Support\GameVisibility::allowsInternalQa($viewer))) {
                return false;
            }
            return Game::visibleTo($viewer)->whereKey($content->id)->exists()
                || ($viewer && Gate::forUser($viewer)->allows('update', $content));
        }
        if ($content instanceof Comment) {
            return (int) $content->deleted === 0
                && CommentTarget::findForViewer($content->content_type, $content->content_id, $viewer) !== null;
        }
        return Gate::forUser($viewer)->allows('view', $content);
    }

    private function validBinding(object $attachment, string $column): bool
    {
        foreach (self::CONTEXTS as [, $target]) {
            if ($target !== $column && $attachment->{$target} !== null) {
                return false;
            }
        }
        return true;
    }

    private function draftValid(object $attachment): bool
    {
        return Carbon::parse($attachment->created_at)->gte(now()->subHours(self::DRAFT_HOURS));
    }
}
