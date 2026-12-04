<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\GamesFile;
use App\Services\ArchiveFixity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BackfillArchiveFixity extends Command
{
    protected $signature = 'archive:backfill-fixity {run : UUIDv4 identifying this sweep} {--after=0 : Last completed file ID} {--limit=1 : Maximum files (1-3)}';
    protected $description = 'Explicit bounded archive fixity sweep; resume with the same run and cursor';

    public static function requestKey(string $run, int $file): string
    {
        $hex = substr(hash('sha256', 'archive-fixity-v1:'.$run.':'.$file), 0, 32);
        return substr($hex,0,8).'-'.substr($hex,8,4).'-4'.substr($hex,13,3).'-8'.substr($hex,17,3).'-'.substr($hex,20,12);
    }

    public function handle(ArchiveFixity $fixity): int
    {
        if (config('preservation.fixity_enabled') !== true) return self::FAILURE;
        $run = $this->argument('run');
        $after = $this->option('after');
        $limit = $this->option('limit');
        if (!is_string($run) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $run)
            || !is_string($after) || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $after) || (int)$after > 4294967295
            || !in_array((string)$limit, ['1','2','3'], true)) return self::INVALID;

        // MariaDB connection-scoped lock shared by all sweep processes for this database.
        $db = DB::connection();
        $lock = 'rmarchiv.fixity.'.substr(hash('sha256', $db->getDatabaseName()),0,40);
        if ((int)($db->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired ?? 0) !== 1) {
            $this->warn('Another fixity sweep is active.');
            return self::FAILURE;
        }
        try {
            $ids = GamesFile::withTrashed()->where('id','>',(int)$after)->orderBy('id')->limit((int)$limit+1)->pluck('id');
            $cursor = (int)$after;
            foreach ($ids->take((int)$limit) as $id) {
                $receipt = $fixity->check((int)$id,self::requestKey($run,(int)$id));
                $cursor = (int)$id;
                $this->line(json_encode(['file_id'=>$cursor,'receipt'=>$receipt], JSON_THROW_ON_ERROR));
            }
            $this->line(json_encode(['next_after'=>$cursor,'more'=>$ids->count()>(int)$limit], JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } finally {
            $db->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }
    }
}
