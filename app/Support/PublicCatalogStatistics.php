<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\Comment;
use App\Models\News;
use App\Models\Resource;

final class PublicCatalogStatistics
{
    /** Global public statistics never depend on the requesting account. */
    public static function files()
    {
        return GamesFile::query()->where('games_files.forbidden', 0)
            ->whereIn('games_files.game_id', Game::catalogVisible()->select('games.id'));
    }

    public static function comments()
    {
        return Comment::where('deleted', 0)->where(function ($query) {
            $query->where(fn ($q) => $q->where('content_type', 'game')
                ->whereIn('content_id', Game::catalogVisible()->select('games.id')))
                ->orWhere(fn ($q) => $q->where('content_type', 'news')
                    ->whereIn('content_id', News::where('approved', 1)->whereNull('deleted_at')->select('id')))
                ->orWhere(fn ($q) => $q->where('content_type', 'resource')
                    ->whereIn('content_id', Resource::query()->select('id')));
        });
    }

    public static function totals(): array
    {
        $totals = self::files()->selectRaw('COUNT(*) AS filecount, COALESCE(SUM(filesize),0) AS totalsize, COALESCE(SUM(downloadcount),0) AS downloads, COALESCE(SUM(filesize * downloadcount),0) AS traffic')->first();
        return [
            'stats_gamecount' => Game::catalogVisible()->count(),
            'stats_commentcount' => self::comments()->count(),
            'stats_filecount' => (int) $totals->filecount,
            'stats_totalsize' => (int) $totals->totalsize,
            'stats_downloadcount' => (int) $totals->downloads,
            'size' => \App\Helpers\MiscHelper::getReadableBytes((int) $totals->traffic),
        ];
    }
}
