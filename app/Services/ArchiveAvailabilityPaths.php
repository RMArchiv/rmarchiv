<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/** Diagnostic metadata only. Never resolves a fallback for delivery. */
final class ArchiveAvailabilityPaths
{
    public const REASONS = ['missing_leaf','missing_parent','invalid_syntax','wrong_subtree',
        'storage_root_unavailable','symlink_or_alias','nonregular','unreadable','empty','stat_uncertain'];
    public const CLUES = ['canonical_basename_candidate','canonical_basename_size_match',
        'case_variant_candidate','extension_variant_candidate','variant_size_match','variant_review_truncated'];

    private const MAX_DIRECTORY_ENTRIES = 20000;
    private const MAX_CANDIDATES = 100;
    private ?string $cachedDirectory = null;
    private array $cachedNames = [];
    private bool $cachedTruncated = false;

    public function inspect(?string $relative, int $recordedSize): array
    {
        $result = array_fill_keys([...self::REASONS,...self::CLUES],0);
        $reason = $this->reason($relative);
        if ($reason !== null) {
            $result[$reason] = 1;
        }
        // Only a single deterministic basename candidate inside the authorized
        // games subtree. Never inspect a rejected path outside that subtree.
        if (is_string($relative) && $this->safeSyntax($relative)) {
            $candidate = 'games/'.basename($relative);
            if ($candidate !== $relative && $this->reason($candidate) === null) {
                $result['canonical_basename_candidate'] = 1;
                $size = @filesize(app(ArchiveDownload::class)->path($candidate,'games'));
                $result['canonical_basename_size_match'] = (int) (is_int($size) && $size > 0 && $size === $recordedSize);
            }
        }
        if ($reason === 'missing_leaf' && is_string($relative)) {
            $this->variants($relative,$recordedSize,$result);
        }
        return $result;
    }

    /** Same-parent case or extension clues only; never use them for delivery. */
    private function variants(string $relative, int $recordedSize, array &$result): void
    {
        $parent = dirname($relative);
        $disk = Storage::disk('local');
        $base = realpath($disk->path(''));
        $directory = $disk->path($parent);
        if (!is_string($base) || realpath($directory) !== $base.'/'.$parent || !is_dir($directory)) {
            $result['variant_review_truncated'] = 1;
            return;
        }
        if ($directory !== $this->cachedDirectory) {
            $this->cachedNames = [];
            $this->cachedTruncated = false;
            $this->cachedDirectory = $directory;
            try {
                foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
                    if (count($this->cachedNames) >= self::MAX_DIRECTORY_ENTRIES) {
                        $this->cachedTruncated = true;
                        break;
                    }
                    $this->cachedNames[] = $entry->getFilename();
                }
            } catch (\UnexpectedValueException) {
                $this->cachedTruncated = true;
            }
        }
        $result['variant_review_truncated'] = (int)$this->cachedTruncated;
        $name = basename($relative);
        $stem = pathinfo($name,PATHINFO_FILENAME);
        $examined = 0;
        foreach ($this->cachedNames as $other) {
            if ($other === $name) continue;
            $case = strcasecmp($other,$name) === 0;
            $extension = $stem !== '' && strcasecmp(pathinfo($other,PATHINFO_FILENAME),$stem) === 0
                && strcasecmp(pathinfo($other,PATHINFO_EXTENSION),pathinfo($name,PATHINFO_EXTENSION)) !== 0;
            if (!$case && !$extension) continue;
            if (++$examined > self::MAX_CANDIDATES) {
                $result['variant_review_truncated'] = 1;
                break;
            }
            $candidate = $parent.'/'.$other;
            if ($this->reason($candidate) !== null) continue;
            if ($case) $result['case_variant_candidate'] = 1;
            if ($extension) $result['extension_variant_candidate'] = 1;
            $size = @filesize(app(ArchiveDownload::class)->path($candidate,'games'));
            if (is_int($size) && $size > 0 && $size === $recordedSize) $result['variant_size_match'] = 1;
        }
    }

    private function safeSyntax(string $path): bool
    {
        return $path !== '' && !str_starts_with($path,'/') && !str_ends_with($path,'/')
            && !str_contains($path,'//')
            && preg_match('~(?:^|/)(?:\.{1,2})(?:/|$)|[\\\\:\x00-\x1f\x7f]~',$path) === 0;
    }

    private function reason(?string $relative): ?string
    {
        if (!is_string($relative) || !$this->safeSyntax($relative)) return 'invalid_syntax';
        if (!str_starts_with($relative,'games/')) return 'wrong_subtree';
        clearstatcache(true);
        $disk = Storage::disk('local');
        $base = realpath($disk->path(''));
        $root = realpath($disk->path('games'));
        if ($base === false || $root !== $base.'/games') return 'storage_root_unavailable';
        $parts = explode('/',substr($relative,6));
        $path = $root;
        foreach ($parts as $i=>$part) {
            $path .= '/'.$part;
            $last = $i === count($parts)-1;
            $stat = @lstat($path);
            if ($stat === false) {
                if (!is_readable(dirname($path)) || !is_executable(dirname($path))) return 'stat_uncertain';
                return $last ? 'missing_leaf' : 'missing_parent';
            }
            $type = $stat['mode'] & 0170000;
            if ($type === 0120000 || realpath($path) !== $path) return 'symlink_or_alias';
            if ($type !== ($last ? 0100000 : 0040000)) return 'nonregular';
            if ($last) {
                if (!is_readable($path)) return 'unreadable';
                if ($stat['size'] <= 0) return 'empty';
            }
        }
        return null;
    }
}
