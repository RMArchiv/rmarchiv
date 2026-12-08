<?php

namespace App\Console\Commands;

use App\Models\GamesFile;
use App\Services\ArchiveDownload;
use App\Services\PlayerZipBudget;
use App\Services\PlayerOversizedReferences;
use App\Services\PlayerArchiveAvailability;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PlayerAssessZipBudget extends Command
{
    protected $signature = 'player:assess-zip-budget {--after=0 : Exclusive gamefile ID cursor} {--limit=1 : At most 100 indexed ZIP versions} {--count : Count eligible versions without opening archives} {--references : Classify oversized member references without reading payloads} {--availability : Check canonical paths and provenance clues without opening ZIPs}';
    protected $description = 'Read-only bounded ZIP metadata budget assessment, aggregate output only';

    public function handle(ArchiveDownload $archive, PlayerZipBudget $budget, PlayerOversizedReferences $references, PlayerArchiveAvailability $availability): int
    {
        $after = (string) $this->option('after');
        $limit = (string) $this->option('limit');
        if (!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $after) || (int) $after > 4294967295
            || !preg_match('/\A(?:[1-9]|[1-9][0-9]|100)\z/', $limit)) {
            $this->error('Specify a valid cursor and page size of 1–100.');
            return self::FAILURE;
        }
        $eligible = GamesFile::where('extension', 'zip')->where('forbidden', 0)
            ->whereHas('game', fn ($query) => $query->whereIn('maker_id', [2,3,6,9,11])
                ->where('is_banned', 0)->where('nsfw', 0)->where('internal_qa', 0))
            ->whereHas('playerIndex');
        if ($this->option('count')) {
            $this->line(json_encode(['total'=>(clone $eligible)->count(),
                'remaining'=>(clone $eligible)->where('id', '>', (int) $after)->count()], JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        }
        if ($this->option('availability') && $this->option('references')) {
            $this->error('Availability and member reference modes are separate.');
            return self::FAILURE;
        }
        $files = $eligible->where('id', '>', (int) $after)->orderBy('id')->limit((int) $limit + 1)->get(['id','game_id','filename','filesize']);
        if ($this->option('availability')) {
            $receipt = ['selected'=>min($files->count(), (int) $limit), 'checked'=>0,
                'next_after'=>(int) $after, 'has_more'=>$files->count() > (int) $limit,
                'availability'=>array_fill_keys(PlayerArchiveAvailability::COUNTERS,0)];
            foreach ($files->take((int) $limit) as $file) {
                try {
                    foreach ($availability->inspect($file) as $key=>$value) {
                        $receipt['availability'][$key] += $value;
                    }
                } catch (\Throwable) {
                    $this->error('Archive availability assessment failed unexpectedly.');
                    return self::FAILURE;
                }
                $receipt['checked']++;
                $receipt['next_after'] = (int) $file->id;
            }
            $this->line(json_encode($receipt, JSON_THROW_ON_ERROR));
            return $receipt['checked'] > 0 && $receipt['availability']['available'] === $receipt['selected']
                ? self::SUCCESS : self::FAILURE;
        }
        $receipt = ['selected'=>min($files->count(), (int) $limit), 'checked'=>0,
            'within_budget'=>0, 'complete_metadata'=>0, 'unavailable'=>0,
            'archive_limit'=>0, 'runtime_entry_limit'=>0, 'index_entry_limit'=>0,
            'expanded_limit'=>0, 'invalid_metadata'=>0, 'archives_with_oversized_members'=>0,
            'oversized_members'=>0, 'max_archive_bytes'=>0, 'max_entries'=>0,
            'max_member_bytes'=>0, 'max_expanded_bytes_capped'=>0,
            'next_after'=>(int) $after, 'has_more'=>$files->count() > (int) $limit];
        if ($this->option('references')) {
            $receipt['references'] = array_fill_keys(PlayerOversizedReferences::COUNTERS, 0);
        }
        foreach ($files->take((int) $limit) as $file) {
            try {
                $members = [];
                $collect = $this->option('references') ? function (string $name) use (&$members) { $members[] = $name; } : null;
                $result = $budget->inspect($archive->path($file->filename, 'games'), $collect);
                if ($collect !== null) {
                    foreach ($references->inspect($file, $members) as $key => $count) {
                        $receipt['references'][$key] += $count;
                    }
                }
                $bad = !$result['complete'] || $result['oversized_members'] > 0;
                foreach (['archive_limit','runtime_entry_limit','index_entry_limit','expanded_limit','invalid_metadata'] as $key) {
                    $receipt[$key] += (int) $result[$key];
                    $bad = $bad || $result[$key];
                }
                $receipt['complete_metadata'] += (int) $result['complete'];
                $receipt['within_budget'] += (int) !$bad;
                $receipt['archives_with_oversized_members'] += (int) ($result['oversized_members'] > 0);
                $receipt['oversized_members'] += $result['oversized_members'];
                foreach (['archive_bytes','entries','member_bytes','expanded_bytes_capped'] as $key) {
                    $observed = $key === 'member_bytes' ? 'max_member_bytes' : $key;
                    $receipt['max_'.$key] = max($receipt['max_'.$key], $result[$observed]);
                }
            } catch (HttpExceptionInterface) {
                $receipt['unavailable']++;
            } catch (\Throwable) {
                $this->error('ZIP budget assessment failed unexpectedly.');
                return self::FAILURE;
            }
            $receipt['checked']++;
            $receipt['next_after'] = (int) $file->id;
        }
        $this->line(json_encode($receipt, JSON_THROW_ON_ERROR));
        return $receipt['checked'] > 0 && $receipt['within_budget'] === $receipt['selected']
            ? self::SUCCESS : self::FAILURE;
    }
}
