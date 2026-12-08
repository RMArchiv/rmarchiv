<?php

namespace App\Console\Commands;

use App\Models\GamesFile;
use App\Services\PlayerHashMetadataReview;
use App\Services\PlayerZipEntryTypeReview;
use Illuminate\Console\Command;

final class PlayerAssessHashMetadata extends Command
{
    protected $signature = 'player:assess-hash-metadata {--after=0} {--limit=25} {--count} {--entry-types : Review ZIP entry types and historical references without payload reads}';
    protected $description = 'Read-only aggregate historical index/hash key comparison, no byte reads';

    public function handle(PlayerHashMetadataReview $review, PlayerZipEntryTypeReview $entryTypes): int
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
            $types = (bool)$this->option('entry-types');
            $files = $eligible->where('id','>',(int)$after)->orderBy('id')->limit((int)$limit+1)->get(['id','filename']);
            $section = $types ? 'entry_types' : 'metadata';
            $receipt = ['selected'=>min($files->count(),(int)$limit),'checked'=>0,
                'next_after'=>(int)$after,'has_more'=>$files->count()>(int)$limit,
                $section=>array_fill_keys($types ? PlayerZipEntryTypeReview::COUNTERS : PlayerHashMetadataReview::COUNTERS,0)];
            $started = hrtime(true);
            foreach ($files->take((int)$limit) as $file) {
                if (hrtime(true)-$started > 30000000000) break;
                $observed = $types ? $entryTypes->inspect($file) : $review->inspect((int)$file->id);
                foreach ($observed as $key=>$value) $receipt[$section][$key]+=$value;
                $receipt['checked']++;
                $receipt['next_after']=(int)$file->id;
            }
            $receipt['has_more'] = $receipt['has_more'] || $receipt['checked'] < $receipt['selected'];
            $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
            $clean = $types ? ($receipt[$section]['complete']===$receipt['selected']
                && $receipt[$section]['rejected_entries']===0) : $receipt[$section]['versions_with_exact_key_coverage']===$receipt['selected'];
            return $receipt['checked']>0 && $clean
                ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable) {
            $this->error('Hash metadata assessment failed unexpectedly.');
            return self::FAILURE;
        }
    }
}
