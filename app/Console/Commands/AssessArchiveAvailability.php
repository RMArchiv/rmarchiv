<?php

namespace App\Console\Commands;

use App\Models\GamesFile;
use App\Services\ArchiveAvailabilityPaths;
use App\Services\PlayerArchiveAvailability;
use Illuminate\Console\Command;

/** Same eligible corpus as the private report, without generating a report. */
final class AssessArchiveAvailability extends Command
{
    protected $signature = 'archive:assess-availability {--after=0} {--limit=500}';
    protected $description = 'Read-only aggregate availability and historical path classification';

    public function handle(PlayerArchiveAvailability $availability, ArchiveAvailabilityPaths $paths): int
    {
        $after = (string) $this->option('after');
        $limit = (string) $this->option('limit');
        if (!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/',$after) || (int)$after > 4294967295
            || !preg_match('/\A(?:[1-9][0-9]{0,2}|1000)\z/',$limit) || (int)$limit > 1000) {
            $this->error('Invalid cursor or page size (1–1000).');
            return self::FAILURE;
        }
        try {
            $files = GamesFile::where('id','>',(int)$after)->where('forbidden',0)
                ->whereHas('game',fn ($query) => $query->where('is_banned',0)->where('nsfw',0)->where('internal_qa',0))
                ->withExists('playerIndex')->orderBy('id')->limit((int)$limit+1)
                ->get(['id','game_id','filename','filesize','extension']);
            $receipt = ['selected'=>min($files->count(),(int)$limit),'checked'=>0,
                'next_after'=>(int)$after,'has_more'=>$files->count()>(int)$limit,
                'availability'=>array_fill_keys(PlayerArchiveAvailability::COUNTERS,0),
                'paths'=>array_fill_keys([...ArchiveAvailabilityPaths::REASONS,...ArchiveAvailabilityPaths::CLUES],0),
                'unavailable_by_format'=>array_fill_keys(['zip','rar','7z','other'],0),
                'unavailable_indexed'=>0,'unavailable_unindexed'=>0,'unavailable_without_known_candidate'=>0,
                'unresolved_path_reason'=>0];
            foreach ($files->take((int)$limit) as $file) {
                $observed = $availability->inspect($file);
                foreach ($observed as $key=>$count) $receipt['availability'][$key] += $count;
                if (!$observed['available']) {
                    $detail = $paths->inspect($file->filename,(int)$file->filesize);
                    foreach ($detail as $key=>$count) $receipt['paths'][$key] += $count;
                    $receipt['unresolved_path_reason'] += (int) (array_sum(array_intersect_key($detail,array_flip(ArchiveAvailabilityPaths::REASONS))) !== 1);
                    $format = strtolower((string)$file->extension);
                    $receipt['unavailable_by_format'][in_array($format,['zip','rar','7z'],true)?$format:'other']++;
                    $receipt[$file->player_index_exists?'unavailable_indexed':'unavailable_unindexed']++;
                    $receipt['unavailable_without_known_candidate'] += (int) (!$observed['with_available_historical_path']
                        && !$observed['with_same_size_sibling'] && !$observed['with_current_matching_receipt_candidate']
                        && !$detail['canonical_basename_candidate'] && !$detail['case_variant_candidate']
                        && !$detail['extension_variant_candidate']);
                }
                $receipt['checked']++;
                $receipt['next_after'] = (int)$file->id;
            }
            $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
            return $receipt['checked']>0 && $receipt['availability']['available']===$receipt['checked'] ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable) {
            $this->error('Archive availability classification failed unexpectedly.');
            return self::FAILURE;
        }
    }
}
