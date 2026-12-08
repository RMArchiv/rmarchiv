<?php

namespace App\Console\Commands;

use App\Models\GamesFile;
use App\Services\PlayerIndexBuilder;
use App\Services\PlayerIndexRejected;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PlayerReviewIndexSample extends Command
{
    protected $signature = 'player:review-index-sample {--maker=2 : EasyRPG maker ID} {--after=0 : Exclusive gamefile ID cursor} {--limit=3 : At most five indexed ZIP versions}';
    protected $description = 'Read-only bounded sample of historical EasyRPG indexes; aggregate output only';

    public function handle(PlayerIndexBuilder $builder): int
    {
        $maker = (string) $this->option('maker');
        $after = (string) $this->option('after');
        $limit = (string) $this->option('limit');
        if (!in_array($maker,['2','3','9','11'],true)
            || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/',$after) || (int) $after > 2147483647
            || !preg_match('/\A[1-5]\z/',$limit)) {
            $this->error('Specify a supported maker, valid cursor and sample size of 1–5.');
            return self::FAILURE;
        }
        $files = GamesFile::where('id','>',(int)$after)->where('extension','zip')->where('forbidden',0)
            ->whereHas('game',fn ($query) => $query->where('maker_id',(int)$maker)->where('is_banned',0)->where('nsfw',0)->where('internal_qa',0))
            ->whereHas('playerIndex')->orderBy('id')->limit((int)$limit)->pluck('id');
        $result = ['maker'=>(int)$maker,'requested'=>(int)$limit,'selected'=>$files->count(),
            'reviewed'=>0,'unchanged'=>0,'different'=>0,'rejected'=>0,'unexpected_errors'=>0,
            'expected_rows'=>0,'existing_rows'=>0,'review'=>[],'rejection_reasons'=>[],'next_after'=>(int)$after];
        $started = hrtime(true);
        foreach ($files as $id) {
            // Metadata only; a cooperative bound between archives, not an
            // external I/O or DB statement timeout. No automatic pagination.
            if (hrtime(true)-$started > 30000000000) {
                break;
            }
            try {
                $review = $builder->build((int)$id,false,true);
                $result['reviewed']++;
                $result[$review['state'] === 'unchanged' ? 'unchanged' : 'different']++;
                $result['expected_rows'] += $review['entries'];
                $result['existing_rows'] += $review['existing'];
                foreach ($review['review'] as $key=>$value) {
                    if (is_array($value)) {
                        foreach ($value as $category=>$count) {
                            $result['review'][$key][$category] = ($result['review'][$key][$category] ?? 0)+$count;
                        }
                    } else {
                        $result['review'][$key] = ($result['review'][$key] ?? 0)+$value;
                    }
                }
            } catch (PlayerIndexRejected | ModelNotFoundException | HttpExceptionInterface $e) {
                $result['rejected']++;
                // Only fixed application-authored categories, never exception
                // text, paths, titles or individual IDs in the aggregate.
                $reason = match (true) {
                    $e instanceof ModelNotFoundException => 'ineligible',
                    $e instanceof HttpExceptionInterface => 'path_or_access',
                    default => match ($e->getMessage()) {
                        'Missing or ambiguous EasyRPG root.' => 'engine_root',
                        'Ambiguous case-insensitive ZIP path.' => 'case_collision',
                        'Ambiguous or oversized player entry.' => match ($e->getCode()) {
                            1 => 'player_key_collision',
                            2 => 'player_key_length',
                            3 => 'player_member_size',
                            default => 'player_entry',
                        },
                        'Invalid ZIP directory.' => 'zip_directory',
                        'Invalid or ambiguous ZIP path.' => 'zip_path',
                        'Nonregular ZIP entry.' => 'nonregular_entry',
                        'Archive exceeds entry count limit.', 'Existing index exceeds review limit.',
                        'Archive exceeds input limits.', 'Unsupported ZIP entry or expanded size limit.' => 'limits_or_unsupported',
                        default => 'other_validation',
                    },
                };
                $result['rejection_reasons'][$reason] = ($result['rejection_reasons'][$reason] ?? 0)+1;
            } catch (\Throwable) {
                $result['unexpected_errors']++;
                // Do not continue after an unexpected infrastructure error.
                break;
            }
            $result['next_after'] = (int)$id;
        }
        $result['complete_sample'] = $result['reviewed']+$result['rejected'] === $result['selected']
            && $result['unexpected_errors'] === 0;
        $this->line(json_encode($result,JSON_THROW_ON_ERROR));
        return $result['complete_sample'] && $result['different'] === 0 && $result['rejected'] === 0
            ? self::SUCCESS : self::FAILURE;
    }
}
