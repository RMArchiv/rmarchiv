<?php

namespace App\Services;

use ZipArchive;

/** Metadata-only observations; never extract or read member contents. */
final class PlayerZipBudget
{
    public function inspect(string $path, ?callable $oversized = null): array
    {
        clearstatcache(true, $path);
        $size = @filesize($path);
        $result = [
            'archive_bytes' => is_int($size) ? $size : 0,
            'entries' => 0, 'max_member_bytes' => 0, 'expanded_bytes_capped' => 0,
            'oversized_members' => 0, 'archive_limit' => false,
            'runtime_entry_limit' => false, 'index_entry_limit' => false,
            'expanded_limit' => false, 'invalid_metadata' => false, 'complete' => false,
        ];
        if (!is_int($size) || $size <= 0) {
            $result['invalid_metadata'] = true;
            return $result;
        }
        if ($size > PlayerZipLimits::MAX_ARCHIVE_BYTES) {
            $result['archive_limit'] = true;
            return $result;
        }
        $zip = new ZipArchive();
        if (@$zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            $result['invalid_metadata'] = true;
            return $result;
        }
        try {
            $result['entries'] = $zip->numFiles;
            $result['runtime_entry_limit'] = $zip->numFiles > PlayerZipLimits::MAX_RUNTIME_ENTRIES;
            $result['index_entry_limit'] = $zip->numFiles > PlayerZipLimits::MAX_INDEX_ENTRIES;
            if ($result['runtime_entry_limit']) {
                return $result;
            }
            if ($zip->numFiles < 1) {
                $result['invalid_metadata'] = true;
                return $result;
            }
            $sizes = (function () use ($zip, $oversized) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    if ($oversized !== null && is_array($stat) && is_int($stat['size'] ?? null)
                        && $stat['size'] > PlayerZipLimits::MAX_MEMBER_BYTES) {
                        $oversized($stat['name']);
                    }
                    yield is_array($stat) ? ($stat['size'] ?? null) : null;
                }
            })();
            return array_replace($result, self::summarizeSizes($sizes));
        } finally {
            $zip->close();
        }
    }

    /** Saturate the expanded sum just above the index limit, without overflow. */
    public static function summarizeSizes(iterable $sizes): array
    {
        $result = ['max_member_bytes' => 0, 'expanded_bytes_capped' => 0,
            'oversized_members' => 0, 'expanded_limit' => false,
            'invalid_metadata' => false, 'complete' => false];
        $cap = PlayerZipLimits::MAX_INDEX_EXPANDED_BYTES + 1;
        foreach ($sizes as $size) {
            if (!is_int($size) || $size < 0) {
                $result['invalid_metadata'] = true;
                return $result;
            }
            $result['max_member_bytes'] = max($result['max_member_bytes'], $size);
            $result['oversized_members'] += (int) ($size > PlayerZipLimits::MAX_MEMBER_BYTES);
            $result['expanded_bytes_capped'] += min($size, $cap - $result['expanded_bytes_capped']);
            $result['expanded_limit'] = $result['expanded_bytes_capped'] === $cap;
        }
        $result['complete'] = true;
        return $result;
    }
}
