<?php

namespace App\Console\Commands;

use App\Models\GamesFile;
use App\Services\PlayerHashBuilder;
use App\Services\PlayerHashConflictReview;
use App\Services\PlayerIndexRejected;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PlayerReviewHashSample extends Command
{
    protected $signature = 'player:review-hash-sample {--maker=2 : EasyRPG maker ID} {--after=0 : Exclusive gamefile ID cursor} {--limit=1 : At most three ZIP versions with historical hash relations}';
    protected $description = 'Read-only bounded sample of historical EasyRPG hash relations; aggregate output only';

    public function handle(PlayerHashBuilder $builder): int
    {
        $maker = (string) $this->option('maker');
        $after = (string) $this->option('after');
        $limit = (string) $this->option('limit');
        if (!in_array($maker, ['2','3','9','11'], true)
            || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $after) || (int) $after > 2147483647
            || !preg_match('/\A[1-3]\z/', $limit)) {
            $this->error('Specify a supported maker, valid cursor and sample size of 1–3.');
            return self::FAILURE;
        }
        $files = GamesFile::where('id', '>', (int) $after)
            ->where('extension', 'zip')->where('forbidden', 0)
            ->whereHas('game', fn ($query) => $query->where('maker_id', (int) $maker)->where('is_banned', 0)->where('nsfw', 0)->where('internal_qa', 0))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('player_file_gamefile_rel')
                ->whereColumn('player_file_gamefile_rel.gamefile_id', 'games_files.id'))
            ->orderBy('id')->limit((int) $limit)->pluck('id');
        $result = ['maker'=>(int) $maker, 'requested'=>(int) $limit, 'selected'=>$files->count(),
            'reviewed'=>0, 'unchanged'=>0, 'ready'=>0, 'blocked'=>0, 'rejected'=>0, 'unexpected_errors'=>0,
            'expected_rows'=>0, 'existing_rows'=>0, 'missing_relations'=>0, 'missing_blobs'=>0,
            'ready_missing_relations'=>0, 'blocked_missing_exact_keys'=>0, 'rejection_reasons'=>[],
            'blocked_review'=>['exact'=>0, 'extra_key'=>0, 'changed_hash'=>0, 'duplicate_key'=>0, 'invalid_hash'=>0],
            'conflict_review'=>array_fill_keys(PlayerHashConflictReview::COUNTERS,0),
            'next_after'=>(int) $after];
        $started = hrtime(true);
        foreach ($files as $id) {
            // Cooperative bound between archives. Each archive uses the
            // existing hash/byte/locking contract, not an external timeout.
            if (hrtime(true)-$started > 30000000000) {
                break;
            }
            try {
                $review = $builder->build((int) $id, false, true);
                if ($review['state'] === 'reconcile-blocked') {
                    $result['blocked']++;
                    $result['missing_relations'] += $review['missing_exact_keys'];
                    $result['blocked_missing_exact_keys'] += $review['missing_exact_keys'];
                    foreach (array_keys($result['conflict_review']) as $key) {
                        $result['conflict_review'][$key] += $review['conflict_review'][$key];
                    }
                    foreach (array_keys($result['blocked_review']) as $key) {
                        $result['blocked_review'][$key] += $review['review'][$key];
                    }
                } elseif ($review['state'] === 'reconcile-ready') {
                    $result['missing_relations'] += $review['insert_missing'];
                    $result['ready_missing_relations'] += $review['insert_missing'];
                    $result['missing_blobs'] += $review['missing'];
                    $result[$review['insert_missing'] || $review['missing'] ? 'ready' : 'unchanged']++;
                } else {
                    throw new \LogicException('Unexpected hash review state.');
                }
                $result['reviewed']++;
                $result['expected_rows'] += $review['entries'];
                $result['existing_rows'] += $review['existing'];
                // Never expose per-file hashes, paths or reconciliation tokens.
            } catch (PlayerIndexRejected | ModelNotFoundException | HttpExceptionInterface $e) {
                $result['rejected']++;
                $reason = match (true) {
                    $e instanceof ModelNotFoundException => 'ineligible',
                    $e instanceof HttpExceptionInterface => $e->getStatusCode() === 413 ? 'member_limit' : 'path_or_member_access',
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
                        'Archive exceeds entry count limit.', 'Existing hash relations exceed review limit.',
                        'Archive exceeds input limits.', 'Unsupported ZIP entry or expanded size limit.',
                        'Selected player data exceeds processing limit.' => 'limits_or_unsupported',
                        'Ambiguous existing hash record.' => 'ambiguous_hash_record',
                        'Existing derivative content differs; collision or corruption requires review.' => 'derivative_integrity',
                        'Unsafe derivative directory.', 'Unsafe existing derivative file.' => 'derivative_path',
                        'Hash indexing processing deadline exceeded.' => 'deadline',
                        default => 'other_validation',
                    },
                };
                $result['rejection_reasons'][$reason] = ($result['rejection_reasons'][$reason] ?? 0)+1;
            } catch (\Throwable) {
                $result['unexpected_errors']++;
                break;
            }
            $result['next_after'] = (int) $id;
        }
        $result['complete_sample'] = $result['reviewed']+$result['rejected'] === $result['selected']
            && $result['unexpected_errors'] === 0;
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        return $result['complete_sample'] && $result['selected'] > 0
            && $result['ready'] === 0 && $result['blocked'] === 0 && $result['rejected'] === 0
            ? self::SUCCESS : self::FAILURE;
    }
}
