<?php

namespace App\Console\Commands;

use App\Models\GamesFile;
use App\Services\PlayerIndexBudget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PlayerAssessIndexBudget extends Command
{
    protected $signature = 'player:assess-index-budget {--after=0 : Exclusive gamefile ID cursor} {--limit=20 : At most 25 indexed versions}';
    protected $description = 'Read-only bounded assessment of historical EasyRPG index response budgets';

    public function handle(): int
    {
        $after = (string) $this->option('after');
        $limit = (string) $this->option('limit');
        if (!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $after) || (int) $after > 4294967295
            || !preg_match('/\A(?:[1-9]|1[0-9]|2[0-5])\z/', $limit)) {
            $this->error('Specify a valid cursor and page size of 1–25.');
            return self::FAILURE;
        }

        $ids = GamesFile::where('id', '>', (int) $after)
            ->where('extension', 'zip')->where('forbidden', 0)
            ->whereHas('game', fn ($query) => $query->whereIn('maker_id', [2, 3, 9, 11])
                ->where('is_banned', 0)->where('nsfw', 0)->where('internal_qa', 0))
            ->whereHas('playerIndex')->orderBy('id')->limit((int) $limit + 1)->pluck('id');

        $receipt = [
            'selected' => min($ids->count(), (int) $limit),
            'checked' => 0, 'within_budget' => 0, 'row_limit_exceeded' => 0,
            'key_byte_limit_exceeded' => 0, 'missing_index' => 0,
            'max_rows_observed' => 0, 'max_key_bytes_observed' => 0,
            'next_after' => (int) $after, 'has_more' => $ids->count() > (int) $limit,
        ];
        foreach ($ids->take((int) $limit) as $id) {
            // Count at most one row beyond the runtime limit. The database
            // returns only aggregates, not historical key strings or filenames.
            // Measure UTF-8 bytes even for legacy column charsets. utf8mb4
            // is conservative for supplementary characters on the utf8 connection.
            $bounded = DB::table('player_indexjson')->where('gamefile_id', $id)
                ->orderBy('id')->limit(PlayerIndexBudget::MAX_ROWS + 1)->select('key');
            $stats = DB::query()->fromSub($bounded, 'bounded_index')
                ->selectRaw('COUNT(*) AS row_count, COALESCE(SUM(OCTET_LENGTH(CONVERT(`key` USING utf8mb4))), 0) AS key_bytes')->first();
            $rows = (int) $stats->row_count;
            $bytes = (int) $stats->key_bytes;
            $receipt['checked']++;
            $receipt['max_rows_observed'] = max($receipt['max_rows_observed'], $rows);
            $receipt['max_key_bytes_observed'] = max($receipt['max_key_bytes_observed'], $bytes);
            $rowOverflow = $rows > PlayerIndexBudget::MAX_ROWS;
            $byteOverflow = $bytes > PlayerIndexBudget::MAX_KEY_BYTES;
            $receipt['row_limit_exceeded'] += (int) $rowOverflow;
            $receipt['key_byte_limit_exceeded'] += (int) $byteOverflow;
            $receipt['missing_index'] += (int) ($rows === 0);
            $receipt['within_budget'] += (int) ($rows > 0 && !$rowOverflow && !$byteOverflow);
            $receipt['next_after'] = (int) $id;
        }
        $this->line(json_encode($receipt, JSON_THROW_ON_ERROR));

        // An empty page is not evidence of compatibility. A successful page
        // does not imply the remaining catalogue or actual archives are safe.
        return $receipt['checked'] > 0 && $receipt['within_budget'] === $receipt['selected']
            ? self::SUCCESS : self::FAILURE;
    }
}
