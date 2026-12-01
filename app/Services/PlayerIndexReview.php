<?php

namespace App\Services;

/**
 * Compare manifests without writing, normalizing or exposing legacy paths.
 * A difference classification is a review aid, never authorization to replace.
 */
final class PlayerIndexReview
{
    public function compare(array $expected, array $existing, array $inventory = []): array
    {
        $byKey = [];
        $byMember = [];
        $byNormalizedKey = [];
        $root = null;
        foreach ($expected as $row) {
            $byKey[$row['key']] = $row;
            $byMember[$row['filename']] = true;
            $byNormalizedKey[$this->normalized($row['key'])] = true;
            if ($row['key'] === '.\\/rpg_rt.ldb') {
                $root = substr($row['filename'],0,-strlen('rpg_rt.ldb'));
            }
        }

        $counts = [
            'exact_rows'=>0, 'changed_value_rows'=>0, 'changed_member_rows'=>0,
            'changed_value_and_member_rows'=>0, 'key_variant_rows'=>0,
            'other_key_same_member_rows'=>0, 'extra_rows'=>0,
            'duplicate_key_rows'=>0, 'missing_exact_keys'=>0,
            'value_case_or_separator_only_rows'=>0,
            'extra_detail'=>[
                'missing_reference'=>0, 'missing_member'=>0, 'directory'=>0,
                'native_binary'=>0, 'savegame'=>0, 'oversized'=>0, 'other_excluded_member'=>0,
            ],
            'other_detail'=>['outside_root'=>0,'root_file'=>0,'one_directory'=>0,'nested'=>0,'unknown_root'=>0],
        ];
        $seen = [];
        foreach ($existing as $row) {
            $key = $row['key'];
            if (isset($seen[$key])) {
                $counts['duplicate_key_rows']++;
            }
            $seen[$key] = true;

            if (!isset($byKey[$key])) {
                if (isset($byNormalizedKey[$this->normalized($key)])) {
                    $counts['key_variant_rows']++;
                } elseif (is_string($row['filename']) && isset($byMember[$row['filename']])) {
                    $counts['other_key_same_member_rows']++;
                } else {
                    $counts['extra_rows']++;
                    $category = $this->extraCategory($row['filename'], $inventory);
                    $counts['extra_detail'][$category]++;
                    if ($category === 'other_excluded_member') {
                        $member = $row['filename'];
                        $location = match (true) {
                            $root === null => 'unknown_root',
                            !str_starts_with($member,$root) => 'outside_root',
                            default => match (substr_count(substr($member,strlen($root)),'/')) {
                                0 => 'root_file', 1 => 'one_directory', default => 'nested',
                            },
                        };
                        $counts['other_detail'][$location]++;
                    }
                }
                continue;
            }

            $expectedRow = $byKey[$key];
            $sameValue = $expectedRow['value'] === $row['value'];
            $sameMember = $expectedRow['filename'] === $row['filename'];
            $category = match (true) {
                $sameValue && $sameMember => 'exact_rows',
                $sameMember => 'changed_value_rows',
                $sameValue => 'changed_member_rows',
                default => 'changed_value_and_member_rows',
            };
            $counts[$category]++;
            // Subset of changed_value_rows, only when the actual member matches.
            if ($category === 'changed_value_rows'
                && $this->normalized($expectedRow['value']) === $this->normalized($row['value'])) {
                $counts['value_case_or_separator_only_rows']++;
            }
        }
        foreach ($byKey as $key => $row) {
            if (!isset($seen[$key])) {
                $counts['missing_exact_keys']++;
            }
        }

        return $counts;
    }

    private function extraCategory(?string $member, array $inventory): string
    {
        if ($member === null || $member === '') {
            return 'missing_reference';
        }
        // Exact directory metadata only. Never resolve a case variant or
        // infer membership from a historic key or file extension alone.
        if (!isset($inventory[$member])) {
            return 'missing_member';
        }
        if ($inventory[$member]['directory']) {
            return 'directory';
        }
        $extension = strtolower(pathinfo($member, PATHINFO_EXTENSION));
        if (in_array($extension, ['exe','dll','com','msi','bat','cmd','scr'], true)) {
            return 'native_binary';
        }
        if ($extension === 'lsd') {
            return 'savegame';
        }
        if ($inventory[$member]['size'] > 64 * 1024 * 1024) {
            return 'oversized';
        }
        return 'other_excluded_member';
    }

    private function normalized(string $key): string
    {
        // Diagnostic only: this must not be used to authorize a member,
        // select a filename or automatically reconcile a historical row.
        return mb_strtolower(str_replace('\/', '/', $key), 'UTF-8');
    }
}
