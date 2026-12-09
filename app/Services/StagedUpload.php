<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use FilesystemIterator;
use RuntimeException;

final class StagedUpload
{
    public const MAX_GAME_BYTES = 2147483647;
    public const MAX_RESOURCE_BYTES = 268435456;
    private const MAX_OWNER_BYTES = 4294967296;
    private const MAX_TOTAL_BYTES = 21474836480;
    private const MAX_OWNER_FILES = 16;
    private const MAX_TOTAL_FILES = 512;
    // At most five entries per legitimate distinct file path (including
    // directories), plus headroom for empty directories and the lock.
    private const MAX_INVENTORY_ENTRIES = 4096;

    private function scope(?int $gameId): string
    {
        return $gameId === null ? 'resources' : 'games/'.$gameId;
    }

    private function directory(Request $request, ?int $gameId, string $uuid): string
    {
        return $request->user()->id.'/'.$this->scope($gameId).'/'.$uuid;
    }

    private function locked(callable $callback): mixed
    {
        $disk = Storage::disk('staged_uploads');
        $root = rtrim($disk->path(''), DIRECTORY_SEPARATOR);
        $unavailable = 'Upload staging unavailable.';
        $headers = ['Cache-Control'=>'private, no-store'];
        clearstatcache(true, $root);
        abort_unless(is_dir($root) || @mkdir($root, 0700, true) || is_dir($root), 503, $unavailable, $headers);
        abort_unless(realpath($root) === $root && !is_link($root), 503, $unavailable, $headers);
        $lockPath = $root.'/.staging.lock';
        clearstatcache(true, $lockPath);
        $before = @lstat($lockPath);
        abort_if($before !== false && !$this->regularLock($before), 503, $unavailable, $headers);
        // Never truncate or unlink the shared lock. All staging operations
        // use the same persistent inode on the trusted local filesystem.
        $lock = @fopen($lockPath, 'c');
        abort_unless(is_resource($lock), 503, $unavailable, $headers);
        try {
            $opened = fstat($lock);
            abort_unless(is_array($opened) && $this->regularLock($opened)
                && ($before === false || $this->sameLock($before, $opened))
                && $this->namedLockMatches($lockPath, $opened), 503, $unavailable, $headers);
            if (!flock($lock, LOCK_EX | LOCK_NB, $wouldBlock)) {
                if ($wouldBlock === 1) {
                    abort(503, 'Upload staging busy.', ['Retry-After'=>'2', ...$headers]);
                }
                abort(503, $unavailable, $headers);
            }
            // Recheck the named inode after acquiring the mutex.
            abort_unless($this->namedLockMatches($lockPath, $opened), 503, $unavailable, $headers);
            return $callback($root);
        } finally {
            fclose($lock);
        }
    }

    private function regularLock(array $stat): bool
    {
        return ($stat['mode'] & 0170000) === 0100000 && $stat['nlink'] === 1;
    }

    private function sameLock(array $a, array $b): bool
    {
        return $a['dev'] === $b['dev'] && $a['ino'] === $b['ino'];
    }

    private function namedLockMatches(string $path, array $opened): bool
    {
        clearstatcache(true, $path);
        $named = @lstat($path);
        return is_array($named) && $this->regularLock($named)
            && $this->sameLock($opened, $named) && realpath($path) === $path;
    }

    /**
     * Enumerate only regular files in the server-generated private staging
     * hierarchy. Unexpected entries are counted separately, not followed.
     */
    private function inventory(string $root): array
    {
        $files = [];
        $unknown = 0;
        $entries = 0;
        $walk = function (string $dir, string $prefix, int $depth) use (&$walk, &$files, &$unknown, &$entries): bool {
            try {
                foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $entry) {
                    if ($entries >= self::MAX_INVENTORY_ENTRIES) return false;
                    $entries++;
                    $name = $entry->getFilename();
                    if ($depth === 0 && $name === '.staging.lock' && !$entry->isLink() && $entry->isFile()) {
                        continue;
                    }
                    $relative = $prefix.$name;
                    if ($entry->isLink()) {
                        $unknown++;
                        continue;
                    }
                    if ($entry->isDir()) {
                        // Only descend into canonical server-generated layout.
                        $directory = match ($depth) {
                            0 => preg_match('~\A[1-9][0-9]*\z~D',$name)===1,
                            1 => in_array($name,['games','resources'],true),
                            2 => str_ends_with($prefix,'/games/')
                                ? preg_match('~\A[1-9][0-9]*\z~D',$name)===1
                                : str_ends_with($prefix,'/resources/') && Str::isUuid($name) && strtolower($name)===$name,
                            3 => preg_match('~\A[1-9][0-9]*/games/[1-9][0-9]*/\z~D',$prefix)===1
                                && Str::isUuid($name) && strtolower($name)===$name,
                            default => false,
                        };
                        if (!$directory || realpath($entry->getPathname())!==$entry->getPathname()) {
                            $unknown++;
                            continue;
                        }
                        if (!$walk($entry->getPathname(), $relative.'/', $depth + 1)) return false;
                        continue;
                    }
                    if (!$entry->isFile() || !preg_match('~\A([1-9][0-9]*)/(?:games/[1-9][0-9]*|resources)/([a-f0-9-]{36})/file\.([a-z0-9]{1,16})\z~D', $relative, $m)
                        || !Str::isUuid($m[2]) || !UploadContent::supportsExtension($m[3])) {
                        $unknown++;
                        continue;
                    }
                    clearstatcache(true,$entry->getPathname());
                    $stat = @lstat($entry->getPathname());
                    if (!is_array($stat) || ($stat['mode'] & 0170000)!==0100000
                        || realpath($entry->getPathname())!==$entry->getPathname()) {
                        $unknown++;
                        continue;
                    }
                    $files[] = ['owner'=>$m[1], 'relative'=>$relative, 'size'=>$stat['size'],
                        'mtime'=>$stat['mtime'], 'links'=>$stat['nlink'], 'dev'=>$stat['dev'],
                        'ino'=>$stat['ino'], 'ctime'=>$stat['ctime'], 'mode'=>$stat['mode']];
                }
                return true;
            } catch (\UnexpectedValueException) {
                // Inaccessible or disappearing directories make the inventory
                // incomplete. Do not expose paths or treat partial sums as quotas.
                return false;
            }
        };
        $complete=$walk($root, '', 0);
        return [$files, $unknown, $complete, $entries];
    }

    public function stage(Request $request, UploadedFile $file, ?int $gameId, string $extension): string
    {
        return $this->locked(function (string $root) use ($request, $file, $gameId, $extension) {
            [$files, $unknown, $complete, $entries] = $this->inventory($root);
            // Conservatively reserve the entire new path, even if some of
            // its parents already exist. Never create an over-budget tree.
            abort_unless($complete && $entries <= self::MAX_INVENTORY_ENTRIES-($gameId===null?4:5),
                503,'Upload storage inventory requires review.');
            $owner = (string) $request->user()->id;
            $own = array_filter($files, fn ($item) => $item['owner'] === $owner);
            $size = $file->getSize();
            abort_unless(is_int($size) && $size > 0 && $size <= ($gameId === null ? self::MAX_RESOURCE_BYTES : self::MAX_GAME_BYTES), 422);
            abort_if($unknown > 0, 503, 'Upload storage requires review.');
            abort_if(count($own) >= self::MAX_OWNER_FILES
                || array_sum(array_column($own, 'size')) + $size > self::MAX_OWNER_BYTES, 429, 'Pending upload limit reached.');
            abort_if(count($files) >= self::MAX_TOTAL_FILES
                || array_sum(array_column($files, 'size')) + $size > self::MAX_TOTAL_BYTES, 503, 'Upload storage capacity reached.');
            $uuid = (string) Str::uuid();
            $directory = $this->directory($request, $gameId, $uuid);
            $disk = Storage::disk('staged_uploads');
            abort_if(file_exists($disk->path($directory)) || is_link($disk->path($directory)), 409);
            try {
                $path = $file->storeAs($directory, 'file.'.$extension, 'staged_uploads');
                abort_if($path === false, 500);
            } catch (\Throwable $e) {
                // A failed new UUID must not leave a partial upload.
                $disk->deleteDirectory($directory);
                $this->pruneEmptyParents($root, dirname($disk->path($directory)));
                throw $e;
            }
            return $uuid;
        });
    }

    /**
     * Only the original uploader, scope and extension can consume this UUID.
     * Keep the private source until the database transaction has committed.
     */
    public function publish(Request $request, ?int $gameId, callable $persist): mixed
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'ext' => 'required|regex:/\A[a-z0-9]{1,16}\z/',
        ]);
        return $this->locked(function (string $root) use ($request, $gameId, $persist) {
            $uuid = $request->input('uuid');
            $extension = $request->input('ext');
            $staging = Storage::disk('staged_uploads');
            $relative = $this->directory($request, $gameId, $uuid).'/file.'.$extension;
            $source = $staging->path($relative);
            $resolved = realpath($source);
            abort_unless($resolved !== false && $resolved === $root.DIRECTORY_SEPARATOR.$relative
                && !is_link($source) && is_file($resolved), 404);

            clearstatcache(true, $resolved);
            $stat = lstat($resolved);
            abort_unless(is_array($stat) && $stat['nlink'] === 1, 409);
            $size = filesize($resolved);
            abort_unless(is_int($size) && $size > 0 && $size <= ($gameId === null ? self::MAX_RESOURCE_BYTES : self::MAX_GAME_BYTES), 422);
            abort_unless(UploadContent::check($resolved, $extension, $gameId === null ? $request->input('content_type') : null), 422);

            $disk = Storage::disk('local');
            $folder = $gameId === null ? 'resources' : 'games';
            $destination = $folder.'/'.$uuid.'.'.$extension;
            $disk->makeDirectory($folder);
            $target = $disk->path($destination);
            $storageRoot = realpath($disk->path(''));
            abort_unless($storageRoot !== false && realpath($disk->path($folder)) === $storageRoot.DIRECTORY_SEPARATOR.$folder, 500);
            abort_if(file_exists($target) || is_link($target), 409);
            abort_unless(@link($resolved, $target), 409);

            try {
                // Controlled routes serve the result only after its DB row is committed.
                $result = DB::transaction(function () use ($persist, $destination, $size, $extension) {
                    $result = $persist(['filename' => $destination, 'size' => $size, 'extension' => $extension]);
                    if ($result === false) {
                        throw new RuntimeException('Upload record could not be persisted.');
                    }
                    return $result;
                });
            } catch (\Throwable $e) {
                // A failed commit may be ambiguous after a connection loss.
                // Keep both links if we cannot establish that no relation exists.
                try {
                    $referenced = $gameId === null
                        ? DB::table('resources')->where('content_path', $destination)->exists()
                        : DB::table('games_files')->where('filename', $destination)->exists();
                    if (!$referenced && !@unlink($target)) {
                        report(new RuntimeException('Staged publish compensation requires review.'));
                    }
                } catch (\Throwable) {
                    report(new RuntimeException('Staged publish commit outcome requires review.'));
                }
                throw $e;
            }

            // Do not change the inode to public visibility: storage is read
            // by the application, not directly by the web server.
            if (!@unlink($source)) {
                report(new RuntimeException('Committed upload requires staging cleanup.'));
            }
            $this->pruneEmptyParents($root, dirname($source));
            return $result;
        });
    }

    /**
     * Reserved QA widget probe: exact synthetic ZIP bytes, one QA owner and
     * game, no age-based or broad deletion. Only called by the DEV-only CLI.
     */
    public function qaWidgetProbe(int $owner, int $game, string $marker, bool $discard): array
    {
        $bytes = \App\Support\StagedUploadQaFixture::bytes($marker);
        return $this->locked(function (string $root) use ($owner,$game,$bytes,$discard) {
            [$files,$unknown,$complete] = $this->inventory($root);
            abort_unless($complete, 503);
            $matches = [];
            $prefix = $owner.'/games/'.$game.'/';
            foreach ($files as $item) {
                if (!str_starts_with($item['relative'], $prefix)
                    || !str_ends_with($item['relative'], '/file.zip') || $item['size'] !== strlen($bytes)) {
                    continue;
                }
                $path = $root.'/'.$item['relative'];
                abort_unless(realpath($path)===$path && !is_link($path), 503);
                $data = @file_get_contents($path, false, null, 0, strlen($bytes)+1);
                abort_unless(is_string($data), 503);
                if (hash_equals($bytes, $data)) $matches[] = $item;
            }
            abort_unless(count($matches)<=1, 409);
            $removed = 0;
            if ($discard && $matches !== []) {
                $item = $matches[0];
                $path = $root.'/'.$item['relative'];
                $name = basename(dirname($path)).'.zip';
                $destinations = ['games/'.$name,'resources/'.$name,$item['relative']];
                // No published, withdrawn, linked or ambiguous staged copy.
                foreach ([['games_files','filename'],['resources','content_path']] as [$table,$column]) {
                    abort_if(DB::table($table)->whereIn($column,$destinations)->exists(),409);
                }
                foreach ($destinations as $destination) {
                    $target = Storage::disk('local')->path($destination);
                    clearstatcache(true,$target);
                    abort_if(file_exists($target)||is_link($target),409);
                }
                clearstatcache(true,$path);
                $current = @lstat($path);
                abort_unless(is_array($current) && realpath($path)===$path && !is_link($path)
                    && $current['nlink']===1 && $item['links']===1
                    && $current['dev']===$item['dev'] && $current['ino']===$item['ino']
                    && $current['mtime']===$item['mtime'] && $current['ctime']===$item['ctime']
                    && $current['size']===$item['size'] && $current['mode']===$item['mode']
                    && hash_equals($bytes,(string)@file_get_contents($path,false,null,0,strlen($bytes)+1)),409);
                abort_unless(@unlink($path),503);
                $this->pruneEmptyParents($root,dirname($path));
                $removed=1;
            }
            return ['files'=>count($files)-$removed,'unknown'=>$unknown,
                'matched'=>count($matches)-$removed,'removed'=>$removed,'sha256'=>hash('sha256',$bytes),
                'bytes'=>strlen($bytes)];
        });
    }

    private function pruneEmptyParents(string $root, string $directory): void
    {
        while ($directory !== $root && str_starts_with($directory, $root.'/')
            && realpath($directory) === $directory && @rmdir($directory)) {
            $directory = dirname($directory);
        }
    }

    /**
     * Default is a read-only candidate report. Only explicitly approved
     * cleanup removes expired single-link private files, never archive originals.
     */
    public function cleanup(bool $apply, int $cutoff): array
    {
        return $this->locked(function (string $root) use ($apply, $cutoff) {
            [$files, $unknown, $complete, $entries] = $this->inventory($root);
            $stats = ['files' => count($files), 'bytes' => array_sum(array_column($files, 'size')),
                'unknown' => $unknown, 'linked' => 0, 'protected' => 0, 'candidates' => 0, 'candidate_bytes' => 0,
                'removed' => 0, 'errors' => 0, 'inventory_complete' => $complete, 'entries_scanned' => $entries];
            // Counts are observations only if the traversal stopped early.
            // Never apply partial cleanup, even to apparently old files.
            if (!$complete) {
                $stats['errors']=1;
                return $stats;
            }
            // Resolve publication references before deleting anything. Include
            // withdrawn rows and existing destination files, even if they are
            // no longer hardlinked (e.g. following a restore).
            $destinations = [];
            foreach ($files as $item) {
                if ($item['links'] === 1 && $item['mtime'] < $cutoff) {
                    $name = basename(dirname($item['relative'])).'.'.pathinfo($item['relative'], PATHINFO_EXTENSION);
                    $destinations[$item['relative']] = ['games/'.$name, 'resources/'.$name, $item['relative']];
                }
            }
            $references = [];
            try {
                if ($destinations !== []) {
                    $paths = array_values(array_unique(array_merge(...array_values($destinations))));
                    foreach ([['games_files','filename'], ['resources','content_path']] as [$table,$column]) {
                        foreach (DB::table($table)->whereIn($column,$paths)->pluck($column) as $reference) {
                            $references[strtolower($reference)] = true;
                        }
                    }
                }
            } catch (\Throwable) {
                // A failed reference check must not become permission to delete.
                $stats['errors'] = 1;
                return $stats;
            }
            $published = Storage::disk('local');
            foreach ($files as $item) {
                if ($item['links'] !== 1) {
                    $stats['linked']++;
                    continue;
                }
                if ($item['mtime'] >= $cutoff) {
                    continue;
                }
                foreach ($destinations[$item['relative']] as $destination) {
                    $target = $published->path($destination);
                    clearstatcache(true, $target);
                    if (isset($references[strtolower($destination)]) || file_exists($target) || is_link($target)) {
                        $stats['protected']++;
                        continue 2;
                    }
                }
                $stats['candidates']++;
                $stats['candidate_bytes'] += $item['size'];
                if ($apply) {
                    $path = $root.'/'.$item['relative'];
                    clearstatcache(true,$path);
                    $current=@lstat($path);
                    if (!is_array($current) || realpath($path) !== $path || is_link($path)
                        || $current['nlink']!==1 || $current['dev']!==$item['dev'] || $current['ino']!==$item['ino']
                        || $current['size']!==$item['size'] || $current['mtime']!==$item['mtime']
                        || $current['ctime']!==$item['ctime'] || $current['mode']!==$item['mode']
                        || !@unlink($path)) {
                        $stats['errors']++;
                        continue;
                    }
                    $stats['removed']++;
                    $this->pruneEmptyParents($root, dirname($path));
                }
            }
            return $stats;
        });
    }
}
