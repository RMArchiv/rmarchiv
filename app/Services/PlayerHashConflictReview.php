<?php

namespace App\Services;

/**
 * Diagnostic only. Compare every row of each duplicate-key group against
 * the byte-derived manifest, independently of historical row order.
 */
final class PlayerHashConflictReview
{
    public const COUNTERS = [
        'duplicate_groups','duplicate_rows','conflicting_id_groups',
        'conflicting_digest_groups','groups_without_canonical_key',
        'groups_with_canonical_key','groups_no_matching_id','groups_one_matching_id',
        'groups_multiple_matching_ids','matching_rows','different_rows',
        'invalid_rows','different_rows_matching_other_member',
        'first_relation_matches','last_relation_matches',
    ];

    public function compare(iterable $relations, array $manifest): array
    {
        $result = array_fill_keys(self::COUNTERS,0);
        $groups = [];
        foreach ($relations as $row) {
            $groups['k:'.$row->orig_filename][] = $row;
        }
        $knownDigests = array_fill_keys(array_values($manifest),true);
        foreach ($groups as $key=>$rows) {
            if (count($rows) < 2) continue;
            $result['duplicate_groups']++;
            $result['duplicate_rows'] += count($rows)-1;
            $ids = $digests = [];
            foreach ($rows as $row) {
                $ids[(int)$row->file_hash_id] = true;
                if ($this->valid($row->filehash)) $digests[$row->filehash] = true;
            }
            if (count($ids) < 2) continue;
            $result['conflicting_id_groups']++;
            $result['conflicting_digest_groups'] += (int)(count($digests)>1);
            $expected = $manifest[substr($key,2)] ?? null;
            if ($expected === null) {
                $result['groups_without_canonical_key']++;
                continue;
            }
            $result['groups_with_canonical_key']++;
            // Caller supplies relations ordered by ID; these are observations,
            // not guarantees of any HTTP endpoint's effective row order.
            $result['first_relation_matches'] += (int)($this->valid($rows[0]->filehash)
                && hash_equals($expected,$rows[0]->filehash));
            $last = $rows[count($rows)-1];
            $result['last_relation_matches'] += (int)($this->valid($last->filehash)
                && hash_equals($expected,$last->filehash));
            $matchingIds = [];
            foreach ($rows as $row) {
                if (!$this->valid($row->filehash)) {
                    $result['invalid_rows']++;
                } elseif (hash_equals($expected,$row->filehash)) {
                    $result['matching_rows']++;
                    $matchingIds[(int)$row->file_hash_id] = true;
                } else {
                    $result['different_rows']++;
                    $result['different_rows_matching_other_member'] += (int)isset($knownDigests[$row->filehash]);
                }
            }
            $result[match(count($matchingIds)) {
                0 => 'groups_no_matching_id',
                1 => 'groups_one_matching_id',
                default => 'groups_multiple_matching_ids',
            }]++;
        }
        return $result;
    }

    private function valid(mixed $digest): bool
    {
        return is_string($digest) && preg_match('/\A[0-9a-f]{40}\z/',$digest)===1;
    }
}
