<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Maker;
use App\Models\Resource;
use App\Models\Screenshot;
use App\Support\PublicCatalogStatistics;
use Illuminate\Support\Facades\Storage;

class StatisticsController extends Controller
{
    public function show()
    {
        $releases = PublicCatalogStatistics::files()
            ->whereBetween('release_year', [1, 9999]);
        $years = (clone $releases)->selectRaw('release_year as year, COUNT(*) as count')
            ->groupBy('release_year')->orderBy('release_year')->get();

        $kelven = (clone $releases)->whereExists(function ($query) {
            $query->selectRaw('1')->from('games_developer')
                ->join('developer', 'developer.id', '=', 'games_developer.developer_id')
                ->whereColumn('games_developer.game_id', 'games_files.game_id')
                ->where('games_developer.developer_id', 6)
                ->whereNull('games_developer.deleted_at')->whereNull('developer.deleted_at')->where('developer.internal_qa', 0);
        })->selectRaw('release_year as year, COUNT(*) as count')
            ->groupBy('release_year')->orderBy('release_year')->get();

        $makers = Maker::whereNull('deleted_at')->withCount(['games' => fn ($query) => $query->catalogVisible()])
            ->orderBy('id')->get();
        $byMaker = (clone $releases)->join('games', 'games.id', '=', 'games_files.game_id')
            ->selectRaw('games.maker_id, games_files.release_year as year, COUNT(*) as count')
            ->groupBy('games.maker_id', 'games_files.release_year')->get();
        // Keep the historical maker series, including merged Steam variants.
        $series = ['1995' => [1], '2000' => [2, 11], '2003' => [3, 9], 'xp' => [4],
            'vx' => [5], 'mv' => [6], 'vxace' => [7], 'mz' => [15]];
        $timeline = [];
        $labels = $years->pluck('year')->map(fn ($year) => (int) $year)->all();
        foreach ($series as $name => $ids) {
            $maker = $makers->firstWhere('id', $ids[0]);
            if (!$maker) {
                continue;
            }
            $counts = $byMaker->whereIn('maker_id', $ids)->groupBy('year');
            $timeline[$name] = collect($labels)->map(fn ($year) => (object) [
                'year' => $year, 'title' => $maker->title,
                'count' => (int) ($counts->get($year)?->sum('count') ?? 0),
            ]);
        }

        // Count only registered public game/resource files and existing bytes.
        // Old intentionally public attachment/logo folders retain their physical totals.
        $files = [
            'games' => $this->fileTotals('games', PublicCatalogStatistics::files()->pluck('filename')->all()),
            'screens' => $this->fileTotals('screenshots', Screenshot::whereIn('game_id', Game::catalogVisible()->select('id'))->pluck('filename')->all()),
            'resources' => $this->fileTotals('resources', Resource::where('content_type', '!=', 'url')->pluck('content_path')->all()),
            'attach' => $this->fileTotals('attachments'),
            'logos' => $this->fileTotals('logos'),
        ];
        $files['sum'] = ['size' => array_sum(array_column($files, 'size')), 'count' => array_sum(array_column($files, 'count'))];

        return view('statistics.index', [
            'releasesYear' => [[trans('app.date'), trans('app.releases_per_year')], $years->map(fn ($row) => [$row->year, $row->count])->all()],
            'releasesYearKelven' => $kelven->all(),
            'kelvenDeveloper' => \App\Models\Developer::visibleTo(null)->find(6),
            'makerReleases' => [$makers->pluck('title')->all(), $makers->pluck('games_count')->all()],
            'makerPerYear' => $timeline,
            'files' => $files,
        ]);
    }

    private function fileTotals(string $folder, ?array $registered = null): array
    {
        $disk = Storage::disk('local');
        $paths = $disk->files($folder);
        if ($registered !== null) {
            $paths = array_intersect($paths, $registered);
        }
        $size = 0;
        $count = 0;
        foreach ($paths as $path) {
            // The archive resolver rejects symlinks, non-files and escaped paths.
            try {
                $file = app(\App\Services\ArchiveDownload::class)->path($path, $folder);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                if ($exception->getStatusCode() !== 404) {
                    throw $exception;
                }
                continue;
            }
            $bytes = filesize($file);
            if ($bytes !== false) {
                $size += $bytes;
                $count++;
            }
        }
        return ['size' => $size, 'count' => $count];
    }
}
