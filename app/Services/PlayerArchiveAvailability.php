<?php

namespace App\Services;

use App\Models\GamesFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Read-only, bounded provenance clues for unavailable player originals. */
final class PlayerArchiveAvailability
{
    public const COUNTERS = ['available','missing_leaf','path_rejected','unreadable_or_empty',
        'with_filename_history','with_available_historical_path','with_size_matching_historical_path','with_same_size_sibling','with_actual_size_matching_sibling',
        'with_file_source','with_approved_file_source','with_game_source','with_fixity_reference',
        'with_latest_missing_check','with_current_matching_receipt_candidate','candidate_review_truncated'];

    public function __construct(private ArchiveDownload $archive, private ArchiveFixity $fixity)
    {
    }

    private function state(?string $relative): string
    {
        clearstatcache(true);
        try {
            $path = $this->archive->pathOrMissing($relative, 'games');
            if ($path === null) {
                return 'missing_leaf';
            }
            $size = @filesize($path);
            return is_readable($path) && is_int($size) && $size > 0
                ? 'available' : 'unreadable_or_empty';
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 404) {
                throw $e;
            }
            return 'path_rejected';
        }
    }

    public function inspect(GamesFile $file): array
    {
        $counts = array_fill_keys(self::COUNTERS, 0);
        $state = $this->state($file->filename);
        $counts[$state] = 1;
        if ($state === 'available') {
            return $counts;
        }

        // Only version-bound filename history, never user fields or free-text evidence.
        $history = DB::table('revisions')->where('revisionable_type', GamesFile::class)
            ->where('revisionable_id', $file->id)->where('key', 'filename')
            ->orderByDesc('id')->limit(101)->get(['old_value','new_value']);
        $counts['with_filename_history'] = (int) $history->isNotEmpty();
        $truncated = $history->count() > 100;
        foreach ($history->take(100) as $row) {
            foreach ([$row->old_value, $row->new_value] as $path) {
                if (is_string($path) && $path !== $file->filename && $this->state($path) === 'available') {
                    $counts['with_available_historical_path'] = 1;
                    $size = @filesize($this->archive->path($path,'games'));
                    if (is_int($size) && $size > 0 && $size === (int) $file->filesize) {
                        $counts['with_size_matching_historical_path'] = 1;
                    }
                }
            }
        }

        $sources = DB::table('archive_sources')->where('game_id', $file->game_id)->whereNull('withdrawn_at');
        $bound = (clone $sources)->where('gamefile_id', $file->id);
        $counts['with_file_source'] = (int) (clone $bound)->exists();
        $counts['with_approved_file_source'] = (int) (clone $bound)->where('status','approved')->exists();
        $counts['with_game_source'] = (int) (clone $sources)->whereNull('gamefile_id')->exists();

        // Same-size sibling paths are only clues, never identity evidence.
        $siblings = GamesFile::where('game_id', $file->game_id)->where('id', '<>', $file->id)
            ->where('forbidden', 0)->where('filesize', $file->filesize)->where('filesize', '>', 0)
            ->orderBy('id')->limit(101)->get(['filename']);
        $truncated = $truncated || $siblings->count() > 100;
        foreach ($siblings->take(100) as $sibling) {
            if ($this->state($sibling->filename) === 'available') {
                $counts['with_same_size_sibling'] = 1;
                $size = @filesize($this->archive->path($sibling->filename,'games'));
                if (is_int($size) && $size > 0 && $size === (int) $file->filesize) {
                    $counts['with_actual_size_matching_sibling'] = 1;
                }
            }
        }

        $checks = DB::table('archive_file_checks')->where('gamefile_id', $file->id);
        $latest = (clone $checks)->orderByDesc('id')->first(['status']);
        $counts['with_latest_missing_check'] = (int) ($latest?->status === 'missing');
        $reference = (clone $checks)->where('status','reference')->orderBy('id')->first(['sha256','byte_size']);
        if ($reference && is_string($reference->sha256) && preg_match('/\A[0-9a-f]{64}\z/', $reference->sha256)
            && (int) $reference->byte_size > 0) {
            $counts['with_fixity_reference'] = 1;
            $matches = DB::table('archive_file_checks')->where('gamefile_id','<>',$file->id)
                ->where('sha256',$reference->sha256)->where('byte_size',$reference->byte_size)
                ->whereIn('status',['reference','matched'])->orderByDesc('id')->limit(101)
                ->get(['gamefile_id','snapshot']);
            $truncated = $truncated || $matches->count() > 100;
            foreach ($matches->take(100) as $match) {
                $candidate = GamesFile::where('forbidden',0)
                    ->whereHas('game',fn ($query) => $query->where('is_banned',0)->where('nsfw',0)->where('internal_qa',0))
                    ->find($match->gamefile_id);
                if ($candidate && is_string($match->snapshot) && $this->fixity->snapshotMatches($candidate,$match->snapshot)) {
                    $counts['with_current_matching_receipt_candidate'] = 1;
                    break;
                }
            }
        }
        $counts['candidate_review_truncated'] = (int) $truncated;
        return $counts;
    }
}
