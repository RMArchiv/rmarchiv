<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\User;
use App\Policies\GamesFilePolicy;
use App\Services\ArchiveLifecycle;
use App\Services\EasyRpgRuntimePath;
use App\Services\PlayerArchive;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Presentation only: callers must obtain the game via visibleTo($viewer). */
final class GameReleaseOverview
{
    public function __construct(
        private ArchiveLifecycle $archive,
        private GamesFilePolicy $policy,
    ) {}

    public function forVisibleGame(Game $game, ?User $viewer): array
    {
        $rows = collect();
        $checksums = app(\App\Services\PublicArchiveChecksum::class)->forFiles($game->gamefiles, $viewer);
        foreach ($game->gamefiles as $file) {
            if ($file->trashed() || (int) $file->game_id !== (int) $game->id) continue;
            $state = match (true) {
                (int) $file->forbidden !== 0 => 'forbidden',
                !$this->policy->allowsVisibleFile($viewer, $file) => 'restricted',
                !$this->archive->available($file) => 'missing',
                default => 'available',
            };
            $rows->push([
                'file' => $file,
                'state' => $state,
                'date' => self::date($file),
                'checksum' => $state === 'available' ? ($checksums[$file->id] ?? null) : null,
            ]);
        }
        // Match the game's recorded language before date, never guess from version strings.
        $recommended = $rows->filter(fn ($row) => $row['state'] === 'available'
            && $row['file']->gamefiletype?->short === 'full')
            ->sortByDesc(fn ($row) => [
                (int) ($row['file']->language_id !== null && (int) $row['file']->language_id === (int) $game->lang_id),
                $row['date'] ?? '',
                (int) $row['file']->id,
            ])->first();
        $rows = $rows->sortByDesc(fn ($row) => [
            (int) ($recommended && $row['file']->id === $recommended['file']->id),
            (int) ($row['state'] === 'available'),
            $row['date'] ?? '',
            (int) $row['file']->id,
        ])->values();

        // Never expand the pre-existing legacy player entry to another maker/file.
        // Presence of a file and index is NOT a compatibility test.
        $legacy = $game->gamefiles->first();
        $legacyCandidate = (int) $game->maker_id === 2 && $legacy
            && $rows->contains(fn ($row) => $row['file']->id === $legacy->id && $row['state'] === 'available')
            ? $legacy : null;
        $legacyPlayer = $legacyCandidate && $this->hasLegacyRootMetadata($legacyCandidate)
            ? $legacyCandidate : null;

        return ['rows'=>$rows, 'recommended'=>$recommended, 'legacyPlayer'=>$legacyPlayer,
            'legacyPlayerUnavailable'=>$legacyCandidate !== null && $legacyPlayer === null,
            'hasAvailable'=>$rows->contains('state','available')];
    }

    /** Cheap metadata prerequisite only. Never read or execute archive members on a detail page. */
    private function hasLegacyRootMetadata(GamesFile $file): bool
    {
        if (strtolower((string) $file->extension) !== 'zip') return false;
        $keys = ['.\\/rpg_rt.ldb', '.\\/rpg_rt.lmt'];
        $roots = DB::table('player_indexjson')->where('gamefile_id', $file->id)
            ->whereIn('key', $keys)->orderBy('key')->limit(3)->get(['key','filename']);
        if ($roots->pluck('key')->all() !== $keys) return false;

        foreach ($roots as $root) {
            if (!is_string($root->filename) || EasyRpgRuntimePath::forMember($root->key, $root->filename) === null) return false;
            try {
                app(PlayerArchive::class)->validateMember($root->filename);
            } catch (NotFoundHttpException) {
                return false;
            }
        }
        return dirname($roots[0]->filename) === dirname($roots[1]->filename);
    }

    private static function date(GamesFile $file): ?string
    {
        $year = (int) $file->release_year;
        $month = (int) $file->release_month;
        $day = (int) $file->release_day;
        return $year >= 1900 && $year <= 2100 && checkdate($month, $day, $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
