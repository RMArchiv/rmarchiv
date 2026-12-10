<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;
use Illuminate\Support\Collection;

final class GameShareMetadata
{
    public static function forVisibleGame(Game $game, Collection $screenshots): array
    {
        $originUrl = static fn(string $path) => SiteEnvironment::canonical(\Illuminate\Http\Request::create($path));
        if ($game->internal_qa) {
            return ['url'=>null,'title'=>__('game_share.restricted_title'),
                'description'=>__('game_share.restricted_description'),'image'=>null,'restricted'=>true];
        }
        $canonical = $originUrl('/games/'.$game->id);
        $restricted = (int)$game->nsfw !== 0;
        $title = $restricted ? __('game_share.restricted_title') : self::plain($game->title,160);
        if ($title === '') $title = __('game_share.fallback_title');
        // Use existing public metadata, never markdown, attachments, historical values or user data.
        $description = $restricted ? __('game_share.restricted_description') : implode(' · ',array_filter([
            self::plain($game->subtitle,100),
            self::plain($game->maker?->title,80),
            __('game_share.fallback_description'),
        ]));
        $path = '/assets/no_image.png';
        $screen = $screenshots->first(fn ($s) => (int)$s->screenshot_id === 1);
        if (!$restricted && $screen) {
            try {
                // Check at most one public title raster, using the same limits and decoder
                // as the preview route. Never emit a known broken share image URL.
                $resolved = app(\App\Services\ArchiveDownload::class)->pathOrMissing($screen->filename,'screenshots');
                if ($resolved !== null) {
                    app(\App\Services\ScreenshotRaster::class)->read($resolved);
                    $path = '/games/'.$game->id.'/screenshot/preview/1/480';
                }
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                // Never expose the stored path in share metadata.
            }
        }
        return [
            'url'=>$canonical,
            'title'=>$title,
            'description'=>self::plain($description,200),
            'image'=>$originUrl($path),
            'restricted'=>$restricted,
        ];
    }

    private static function plain(?string $value, int $max): string
    {
        $value = html_entity_decode(strip_tags($value ?? ''), ENT_QUOTES | ENT_HTML5,'UTF-8');
        $value = strip_tags($value);
        return mb_substr(trim(preg_replace('/[\p{C}\s]+/u',' ',$value) ?? ''),0,$max);
    }
}
