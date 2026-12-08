<?php

namespace App\Console\Commands;

use App\Models\GamesFile;
use App\Services\PlayerHashMetadataReview;
use Illuminate\Console\Command;

final class PlayerAssessHashMetadata extends Command
{
    protected $signature = 'player:assess-hash-metadata {--after=0} {--limit=25} {--count}';
    protected $description = 'Read-only aggregate historical index/hash key comparison, no byte reads';

    public function handle(PlayerHashMetadataReview $review): int
    {
        $after = (string)$this->option('after');
        $limit = (string)$this->option('limit');
        if (!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/',$after) || (int)$after > 4294967295
            || !preg_match('/\A(?:[1-9]|[1-9][0-9]|100)\z/',$limit)) {
            $this->error('Invalid cursor or page size (1–100).');
            return self::FAILURE;
        }
        try {
            $eligible = GamesFile::where('extension','zip')->where('forbidden',0)
                ->whereHas('game',fn ($query) => $query->whereIn('maker_id',[2,3,9,11])
                    ->where('is_banned',0)->where('nsfw',0)->where('internal_qa',0))
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('player_file_gamefile_rel')
                    ->whereColumn('player_file_gamefile_rel.gamefile_id','games_files.id'));
            if ($this->option('count')) {
                $this->line(json_encode(['total'=>(clone $eligible)->count(),
                    'remaining'=>(clone $eligible)->where('id','>',(int)$after)->count()],JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }
            $ids = $eligible->where('id','>',(int)$after)->orderBy('id')->limit((int)$limit+1)->pluck('id');
            $receipt = ['selected'=>min($ids->count(),(int)$limit),'checked'=>0,
                'next_after'=>(int)$after,'has_more'=>$ids->count()>(int)$limit,
                'metadata'=>array_fill_keys(PlayerHashMetadataReview::COUNTERS,0)];
            $started = hrtime(true);
            foreach ($ids->take((int)$limit) as $id) {
                if (hrtime(true)-$started > 30000000000) break;
                foreach ($review->inspect((int)$id) as $key=>$value) $receipt['metadata'][$key]+=$value;
                $receipt['checked']++;
                $receipt['next_after']=(int)$id;
            }
            $receipt['has_more'] = $receipt['has_more'] || $receipt['checked'] < $receipt['selected'];
            $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
            return $receipt['checked']>0 && $receipt['metadata']['versions_with_exact_key_coverage']===$receipt['selected']
                ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable) {
            $this->error('Hash metadata assessment failed unexpectedly.');
            return self::FAILURE;
        }
    }
}
