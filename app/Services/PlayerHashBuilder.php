<?php

namespace App\Services;

use App\Models\GamesFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Trusted operator CLI only. Derive immutable blobs from one validated ZIP;
 * never extract archive-controlled paths or execute archived files.
 */
final class PlayerHashBuilder
{
    private const MAX_ENTRIES = 20000;
    private const MAX_SELECTED_BYTES = 1073741824;
    private const DISK_RESERVE_BYTES = 134217728;
    private const DEADLINE_NS = 120000000000;

    public function __construct(private PlayerIndexBuilder $index, private PlayerArchive $reader)
    {
    }

    public function build(int $id, bool $apply = false): array
    {
        $started = hrtime(true);
        $lock = null;
        try {
            if ($apply) {
                $root = $this->root(true);
                $lockPath = $root.'/.index.lock';
                if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) {
                    throw new PlayerIndexRejected('Unsafe hash index lock.');
                }
                $lock = @fopen($lockPath,'c');
                if (!is_resource($lock) || !flock($lock, LOCK_EX | LOCK_NB)) {
                    throw new PlayerIndexRejected('Hash indexing is busy.');
                }
            }

            return $this->index->withValidatedIndex($id, function (GamesFile $file, string $path, array $rows) use ($id,$apply,$started) {
                // MV has a different runtime contract; never publish its scripts as EasyRPG assets.
                if (!in_array((int) $file->game->maker_id,[2,3,9,11],true) || $file->game->nsfw) {
                    throw new PlayerIndexRejected('No eligible public EasyRPG archive.');
                }
                $zip = new ZipArchive();
                if (@$zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
                    throw new PlayerIndexRejected('Invalid ZIP directory.');
                }
                try {
                    return $this->derive($id,$zip,$rows,$apply,$started);
                } finally {
                    $zip->close();
                }
            });
        } finally {
            if (is_resource($lock)) {
                fclose($lock);
            }
        }
    }

    private function derive(int $id, ZipArchive $zip, array $rows, bool $apply, int $started): array
    {
        $manifest = [];
        $blobs = [];
        $total = 0;
        // Reject over-budget manifests before reading any decompressed data.
        foreach ($rows as $row) {
            $stat = $zip->statName($row['filename']);
            if (!is_array($stat) || $stat['size'] < 0 || $stat['size'] > self::MAX_SELECTED_BYTES - $total) {
                throw new PlayerIndexRejected('Selected player data exceeds processing limit.');
            }
            $total += $stat['size'];
        }
        foreach ($rows as $row) {
            $this->deadline($started);
            $data = $this->reader->readOpenMember($zip,$row['filename']);
            $size = strlen($data);
            $sha1 = sha1($data);
            $sha256 = hash('sha256',$data);
            unset($data);
            if (isset($blobs[$sha1]) && !hash_equals($blobs[$sha1]['sha256'],$sha256)) {
                throw new PlayerIndexRejected('Hash collision within archive.');
            }
            $manifest[$row['key']] = $sha1;
            $blobs[$sha1] ??= ['sha256'=>$sha256,'size'=>$size,'member'=>$row['filename']];
        }

        // Retain historical relation IDs and refuse ambiguous/incompatible old mappings.
        $existing = DB::table('player_file_gamefile_rel as rel')
            ->leftJoin('player_file_hashes as hashes','hashes.id','=','rel.file_hash_id')
            ->where('rel.gamefile_id',$id)->limit(self::MAX_ENTRIES+1)
            ->get(['rel.orig_filename','hashes.filehash']);
        $old = [];
        foreach ($existing as $relation) {
            if (!is_string($relation->filehash) || isset($old[$relation->orig_filename])) {
                throw new PlayerIndexRejected('Existing hash relations require review.');
            }
            $old[$relation->orig_filename] = $relation->filehash;
        }
        ksort($old);
        ksort($manifest);
        if ($existing->count() > self::MAX_ENTRIES || ($old !== [] && $old !== $manifest)) {
            throw new PlayerIndexRejected('Existing hash relations differ; manual review required.');
        }

        $ids = [];
        foreach (array_chunk(array_keys($blobs),200) as $chunk) {
            $records = DB::table('player_file_hashes')->whereIn('filehash',$chunk)
                ->limit(count($chunk)+1)->get(['id','filehash']);
            foreach ($records as $record) {
                if (!isset($blobs[$record->filehash]) || isset($ids[$record->filehash])) {
                    throw new PlayerIndexRejected('Ambiguous existing hash record.');
                }
                $ids[$record->filehash] = $record->id;
            }
        }

        $root = $this->root(false);
        $missing = [];
        $newBytes = 0;
        foreach ($blobs as $sha1 => $blob) {
            $this->deadline($started);
            $target = $this->target($root,$sha1,false);
            if ($target !== null && file_exists($target)) {
                $this->verifyBlob($target,$blob);
            } else {
                $missing[$sha1] = $blob;
                $newBytes += $blob['size'];
            }
        }
        $this->deadline($started);
        $result = ['state'=>$old === [] ? 'new' : ($missing === [] ? 'unchanged' : 'repair'),
            'entries'=>count($manifest),'unique_blobs'=>count($blobs),'reused'=>count($blobs)-count($missing),
            'missing'=>count($missing),'selected_bytes'=>$total,'new_bytes'=>$newBytes];
        if (!$apply) {
            return $result;
        }

        $free = disk_free_space($root);
        if ($newBytes > 0 && ($free === false || $free < $newBytes + self::DISK_RESERVE_BYTES)) {
            throw new PlayerIndexRejected('Insufficient derivative storage capacity.');
        }

        // Validate everything before creating files. A crash may leave complete,
        // unreferenced blobs; they are safe to reuse, never automatically delete.
        foreach ($missing as $sha1 => $blob) {
            $this->deadline($started);
            $target = $this->target($root,$sha1,true);
            $data = $this->reader->readOpenMember($zip,$blob['member']);
            if (strlen($data) !== $blob['size'] || !hash_equals($sha1,sha1($data))
                || !hash_equals($blob['sha256'],hash('sha256',$data))) {
                throw new PlayerIndexRejected('Archive member changed during derivation.');
            }
            $this->publishBlob($target,$data,$blob);
            unset($data);
        }
        $this->deadline($started);

        // Database transaction is owned by withValidatedIndex(). Only now
        // publish relations, and never overwrite or merge legacy hash IDs.
        foreach ($blobs as $sha1 => $blob) {
            $this->deadline($started);
            if (!isset($ids[$sha1])) {
                $ids[$sha1] = DB::table('player_file_hashes')->insertGetId([
                    'filehash'=>$sha1,'supported'=>0,'description'=>'Derived player member; engine compatibility not verified.',
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        }
        if ($old === []) {
            foreach (array_chunk($manifest,200,true) as $chunk) {
                $this->deadline($started);
                $relations = [];
                foreach ($chunk as $name => $sha1) {
                    $relations[] = ['gamefile_id'=>$id,'file_hash_id'=>$ids[$sha1],'orig_filename'=>$name,
                        'created_at'=>now(),'updated_at'=>now()];
                }
                DB::table('player_file_gamefile_rel')->insert($relations);
            }
            $result['state'] = 'created';
        } elseif ($missing !== []) {
            $result['state'] = 'repaired';
        }
        $this->deadline($started);
        return $result;
    }

    private function deadline(int $started): void
    {
        if (hrtime(true)-$started > self::DEADLINE_NS) {
            throw new PlayerIndexRejected('Hash indexing processing deadline exceeded.');
        }
    }

    private function root(bool $create): ?string
    {
        $base = realpath(Storage::disk('local')->path(''));
        if ($base === false) {
            throw new PlayerIndexRejected('Storage root unavailable.');
        }
        $root = $base.'/games_hashed';
        return $this->directory($root,$create) ? $root : null;
    }

    private function directory(string $path, bool $create): bool
    {
        clearstatcache(true,$path);
        if (is_link($path)) {
            throw new PlayerIndexRejected('Unsafe derivative directory.');
        }
        if (!file_exists($path)) {
            if (!$create) {
                return false;
            }
            if (!@mkdir($path,0750) && !is_dir($path)) {
                throw new PlayerIndexRejected('Cannot create derivative directory.');
            }
        }
        if (!is_dir($path) || realpath($path) !== $path) {
            throw new PlayerIndexRejected('Unsafe derivative directory.');
        }
        return true;
    }

    private function target(?string $root, string $sha1, bool $create): ?string
    {
        if ($root === null) {
            return null;
        }
        $bucket = $root.'/'.substr($sha1,0,2);
        if (!$this->directory($bucket,$create)) {
            return null;
        }
        $target = $bucket.'/'.$sha1;
        clearstatcache(true,$target);
        if (is_link($target) || (file_exists($target) && (!is_file($target) || realpath($target) !== $target))) {
            throw new PlayerIndexRejected('Unsafe existing derivative file.');
        }
        return $target;
    }

    private function verifyBlob(string $target, array $blob): void
    {
        clearstatcache(true,$target);
        if (is_link($target) || realpath($target) !== $target || !is_file($target)
            || filesize($target) !== $blob['size'] || !hash_equals($blob['sha256'],(string) @hash_file('sha256',$target))) {
            throw new PlayerIndexRejected('Existing derivative content differs; collision or corruption requires review.');
        }
    }

    private function publishBlob(string $target, string $data, array $blob): void
    {
        // Exclusive, unpredictable temporary file and atomic no-overwrite link.
        // Only a lowercase SHA-1 filename is accessible through the download route.
        $temporary = dirname($target).'/.tmp-'.bin2hex(random_bytes(16));
        $handle = @fopen($temporary,'xb');
        if (!is_resource($handle)) {
            throw new PlayerIndexRejected('Cannot create derivative temporary file.');
        }
        try {
            if (!chmod($temporary,0640) || fwrite($handle,$data) !== strlen($data)
                || !fflush($handle) || !fsync($handle)) {
                throw new PlayerIndexRejected('Cannot write derivative file.');
            }
            fclose($handle);
            $handle = null;
            if (!@link($temporary,$target)) {
                // A concurrent/external writer must have created identical bytes.
                $this->verifyBlob($target,$blob);
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($temporary);
        }
    }
}
