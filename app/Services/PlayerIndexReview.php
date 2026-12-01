<?php

namespace App\Services;

/**
 * Compare manifests without writing, normalizing or exposing legacy paths.
 * A difference classification is a review aid, never authorization to replace.
 */
final class PlayerIndexReview
{
    public function compare(array $expected, array $existing): array
    {
        $byKey = [];
        $byMember = [];
        $byNormalizedKey = [];
        foreach ($expected as $row) {
            $byKey[$row['key']] = $row;
            $byMember[$row['filename']] = true;
            $byNormalizedKey[$this->normalized($row['key'])] = true;
        }

        $counts = [
            'exact_rows'=>0, 'changed_value_rows'=>0, 'changed_member_rows'=>0,
            'changed_value_and_member_rows'=>0, 'key_variant_rows'=>0,
            'other_key_same_member_rows'=>0, 'extra_rows'=>0,
            'duplicate_key_rows'=>0, 'missing_exact_keys'=>0,
            'value_case_or_separator_only_rows'=>0,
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

    private function normalized(string $key): string
    {
        // Diagnostic only: this must not be used to authorize a member,
        // select a filename or automatically reconcile a historical row.
        return mb_strtolower(str_replace('\/', '/', $key), 'UTF-8');
    }
}
