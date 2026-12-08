<?php

namespace App\Services;

use App\Models\GamesFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Single private aggregate receipt, never a list of files or uploaders. */
final class MissingArchiveReport
{
    public const RETENTION_SECONDS = 86400;

    public function __construct(private ArchiveLifecycle $archive)
    {
    }

    private function requireSafe(bool $condition): void
    {
        if (!$condition) {
            throw new RuntimeException('Unsafe private report storage.');
        }
    }

    private function directory(): string
    {
        $path = rtrim(Storage::disk('missing_archive_reports')->path(''), DIRECTORY_SEPARATOR);
        $storage = realpath(storage_path());
        $public = realpath(public_path());
        $publicStorage = realpath(storage_path('app/public'));
        $publicLink = realpath(public_path('storage'));
        $this->requireSafe(is_string($storage) && is_string($public)
            && str_starts_with($path, $storage.'/'));
        foreach ([$public, $publicStorage, $publicLink] as $exposed) {
            if (is_string($exposed)) {
                $this->requireSafe($path !== $exposed && !str_starts_with($path, $exposed.'/'));
            }
        }
        if (!is_dir($path)) {
            $this->requireSafe(@mkdir($path, 0700, true));
        }
        $this->requireSafe(realpath($path) === $path && !is_link($path)
            && @chmod($path, 0700));
        return $path;
    }

    private function regularOrAbsent(string $path): bool
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false) {
            $this->requireSafe(!is_link($path) && !file_exists($path));
            return false;
        }
        $this->requireSafe(($stat['mode'] & 0170000) === 0100000
            && $stat['nlink'] === 1 && ($stat['mode'] & 0077) === 0);
        return true;
    }

    private function remove(string $path): void
    {
        if ($this->regularOrAbsent($path)) {
            $this->requireSafe(@unlink($path));
        }
    }

    public function run(bool $pruneOnly): array
    {
        $dir = $this->directory();
        $path = $dir.'/latest.json';
        $temporary = $dir.'/latest.json.tmp';
        $lockPath = $dir.'/.lock';
        $lockExists = $this->regularOrAbsent($lockPath);
        $lock = @fopen($lockPath, $lockExists ? 'r+' : 'x+');
        $this->requireSafe(is_resource($lock));
        try {
            $this->requireSafe(@chmod($lockPath, 0600) && flock($lock, LOCK_EX | LOCK_NB));
            // An interrupted earlier publication is never retained as a second report.
            $this->remove($temporary);
            if ($this->regularOrAbsent($path)) {
                $modified = @filemtime($path);
                $this->requireSafe(is_int($modified));
                if ($modified <= now()->timestamp - self::RETENTION_SECONDS || $modified > now()->timestamp) {
                    $this->remove($path);
                }
            }
            if ($pruneOnly) {
                return ['retained' => $this->regularOrAbsent($path)];
            }

            $checked = $unavailable = 0;
            GamesFile::query()->where('forbidden', 0)
                ->whereHas('game', fn ($query) => $query->where('is_banned',0)
                    ->where('nsfw',0)->where('internal_qa',0))
                ->select(['id','filename'])->chunkById(100, function ($files) use (&$checked, &$unavailable) {
                    foreach ($files as $file) {
                        $checked++;
                        $unavailable += (int) !$this->archive->available($file);
                    }
                });
            $generated = now()->utc();
            $receipt = ['schema'=>1,'generated_at'=>$generated->toIso8601String(),
                'expires_at'=>$generated->copy()->addSeconds(self::RETENTION_SECONDS)->toIso8601String(),
                'checked'=>$checked,'unavailable'=>$unavailable];
            $bytes = json_encode($receipt, JSON_THROW_ON_ERROR)."\n";
            $handle = @fopen($temporary,'x');
            $this->requireSafe(is_resource($handle));
            try {
                $this->requireSafe(@chmod($temporary,0600)
                    && fwrite($handle,$bytes) === strlen($bytes) && fflush($handle));
            } finally {
                fclose($handle);
            }
            $this->regularOrAbsent($path);
            $this->requireSafe(@rename($temporary,$path));
            return $receipt;
        } finally {
            // Never remove a temporary file belonging to a different lock holder.
            fclose($lock);
        }
    }
}
