<?php

namespace App\Services;

use App\Models\News;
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

    public function upload(User $owner, UploadedFile $file, string $context): string
    {
        abort_unless(in_array($context, ['news', 'report'], true), 404);
        abort_unless(Gate::forUser($owner)->allows('create', $context === 'news' ? News::class : UserReport::class), 403);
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
                    ->whereNull('news_id')->whereNull('report_id')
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
    public function bind(News|UserReport $content, User $actor): void
    {
        $isNews = $content instanceof News;
        $context = $isNews ? 'news' : 'report';
        $column = $isNews ? 'news_id' : 'report_id';
        $otherColumn = $isNews ? 'report_id' : 'news_id';
        $names = self::names($isNews ? $content->news_md : $content->reason);
        abort_if(count($names) > self::MAX_DRAFTS, 422);
        sort($names);
        foreach ($names as $name) {
            $attachment = DB::table('content_attachments')->where('filename', $name)->lockForUpdate()->first();
            abort_unless($attachment && $attachment->context === $context && $attachment->{$otherColumn} === null, 404);
            if ($attachment->{$column} !== null) {
                abort_unless((int) $attachment->{$column} === (int) $content->id, 404);
                continue;
            }
            abort_unless((int) $attachment->user_id === (int) $actor->id && $this->draftValid($attachment), 404);
            DB::table('content_attachments')->where('filename', $name)->update([
                $column => $content->id, 'updated_at' => now(),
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
        if ($attachment->news_id === null && $attachment->report_id === null) {
            return $viewer && (int) $attachment->user_id === (int) $viewer->id && $this->draftValid($attachment);
        }

        if ($attachment->context === 'news' && $attachment->news_id !== null && $attachment->report_id === null) {
            $news = News::find($attachment->news_id);
            return $news !== null && in_array($filename, self::names($news->news_md), true)
                && Gate::forUser($viewer)->allows('view', $news);
        }
        if ($attachment->context === 'report' && $attachment->report_id !== null && $attachment->news_id === null) {
            $report = UserReport::find($attachment->report_id);
            return $viewer && $report && in_array($filename, self::names($report->reason), true)
                && Gate::forUser($viewer)->allows('view', $report);
        }
        return false;
    }

    private function draftValid(object $attachment): bool
    {
        return Carbon::parse($attachment->created_at)->gte(now()->subHours(self::DRAFT_HOURS));
    }
}
