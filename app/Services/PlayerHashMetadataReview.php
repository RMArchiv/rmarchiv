<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Historical key/ID metadata only, not a byte-verified reconciliation plan. */
final class PlayerHashMetadataReview
{
    public const COUNTERS = [
        'complete','budget_rejected','index_rows','distinct_index_keys','duplicate_index_keys',
        'relation_rows','distinct_relation_keys','duplicate_relation_keys','conflicting_relation_keys',
        'exact_index_key_rows','normalized_only_rows','other_key_rows',
        'index_keys_without_exact_relation','dangling_hash_rows','invalid_hash_rows',
        'versions_without_index','versions_with_exact_key_coverage',
    ];

    public function inspect(int $fileId): array
    {
        $result = array_fill_keys(self::COUNTERS,0);
        $keys = $normalized = [];
        $bytes = 0;
        $index = DB::table('player_indexjson')->where('gamefile_id',$fileId)
            ->orderBy('id')->limit(PlayerIndexBudget::MAX_ROWS+1)->select('key')->cursor();
        foreach ($index as $row) {
            $result['index_rows']++;
            $bytes += strlen($row->key);
            if ($result['index_rows'] > PlayerIndexBudget::MAX_ROWS || $bytes > PlayerIndexBudget::MAX_KEY_BYTES) {
                return $this->rejected();
            }
            // Prefix to retain exact string key semantics even for numeric strings.
            $key = 'k:'.$row->key;
            $result['duplicate_index_keys'] += (int) isset($keys[$key]);
            $keys[$key] = true;
            $normalized[$this->normalized($row->key)] = true;
        }

        $seen = $conflicts = [];
        $bytes = 0;
        $relations = DB::table('player_file_gamefile_rel as rel')
            ->leftJoin('player_file_hashes as hashes','hashes.id','=','rel.file_hash_id')
            ->where('rel.gamefile_id',$fileId)->orderBy('rel.id')->limit(PlayerIndexBudget::MAX_ROWS+1)
            ->select(['rel.orig_filename','rel.file_hash_id','hashes.id as hash_id','hashes.filehash'])->cursor();
        foreach ($relations as $row) {
            $result['relation_rows']++;
            $bytes += strlen($row->orig_filename);
            if ($result['relation_rows'] > PlayerIndexBudget::MAX_ROWS || $bytes > PlayerIndexBudget::MAX_KEY_BYTES) {
                return $this->rejected();
            }
            $key = 'k:'.$row->orig_filename;
            if (isset($seen[$key])) {
                $result['duplicate_relation_keys']++;
                if ($seen[$key] !== (int)$row->file_hash_id) $conflicts[$key] = true;
            } else {
                $seen[$key] = (int)$row->file_hash_id;
            }
            $result[isset($keys[$key]) ? 'exact_index_key_rows'
                : (isset($normalized[$this->normalized($row->orig_filename)]) ? 'normalized_only_rows' : 'other_key_rows')]++;
            if ($row->hash_id === null) {
                $result['dangling_hash_rows']++;
            } elseif (!is_string($row->filehash) || preg_match('/\A[0-9a-f]{40}\z/',$row->filehash) !== 1) {
                $result['invalid_hash_rows']++;
            }
        }
        $result['distinct_index_keys'] = count($keys);
        $result['distinct_relation_keys'] = count($seen);
        $result['conflicting_relation_keys'] = count($conflicts);
        $result['index_keys_without_exact_relation'] = count(array_diff_key($keys,$seen));
        $result['versions_without_index'] = (int) ($keys === []);
        $result['versions_with_exact_key_coverage'] = (int) ($keys !== [] && $seen !== []
            && $result['index_keys_without_exact_relation'] === 0
            && $result['normalized_only_rows'] === 0 && $result['other_key_rows'] === 0
            && $result['duplicate_index_keys'] === 0 && $result['duplicate_relation_keys'] === 0
            && $result['dangling_hash_rows'] === 0 && $result['invalid_hash_rows'] === 0);
        $result['complete'] = 1;
        return $result;
    }

    private function normalized(string $key): string
    {
        return 'k:'.mb_strtolower(str_replace('\\/','/',$key),'UTF-8');
    }

    private function rejected(): array
    {
        $result = array_fill_keys(self::COUNTERS,0);
        $result['budget_rejected'] = 1;
        return $result;
    }
}
