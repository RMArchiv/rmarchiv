<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Read-only operator review of a privately staged supervisor candidate.
 * Never grants play access, changes an index, or starts a decoder.
 */
final class RarDerivativeCandidate
{
    private const MAX_SOURCE = 2147483647;
    private const MAX_DERIVED = 1100 * 1024 * 1024;
    private const MAX_MEMBER = 64 * 1024 * 1024;
    private const MAX_EXPANDED = 1024 * 1024 * 1024;
    private const MAX_ENTRIES = 20000;
    private const DEADLINE_NS = 120000000000;

    public function __construct(
        private ArchiveDownload $archive,
        private PlayerArchive $reader,
        private PlayerIndexBuilder $index,
    ) {
    }

    public function verify(int $id, string $run, string $image): array
    {
        if ($id < 1 || $id > 2147483647 || !preg_match('/\A[0-9a-f]{32}\z/', $run)
            || !preg_match('/\Asha256:[0-9a-f]{64}\z/', $image)) {
            throw new PlayerIndexRejected('Specify an explicit file ID, candidate ID and approved image ID.');
        }
        $started = hrtime(true);
        $root = rtrim(Storage::disk('rar_candidates')->path(''), DIRECTORY_SEPARATOR);
        $job = $root.'/'.$run;
        $this->directory($root);
        $this->directory($job);
        $this->layout($job);
        $markerPath = $job.'/accepted.json';
        $derivedPath = $job.'/derived.zip';
        $markerStat = $this->regular($markerPath, 4096, true);
        $derivedStat = $this->regular($derivedPath, self::MAX_DERIVED, true);
        $marker = $this->markerBytes($markerPath);
        $receipt = $this->receipt($marker, $image);

        $file = $this->eligible($id);
        return DB::transaction(function () use ($id, $file, $root, $job, $markerPath, $derivedPath,
            $markerStat, $derivedStat, $marker, $receipt, $started) {
            Game::lockForUpdate()->findOrFail($file->game_id);
            $current = $this->eligible($id, true);
            if ((int) $current->game_id !== (int) $file->game_id || $current->filename !== $file->filename
                || (int) $current->game->maker_id !== (int) $file->game->maker_id) {
                throw new PlayerIndexRejected('Original relation changed during review.');
            }
            $source = $this->archive->path($current->filename, 'games');
            $sourceStat = $this->regular($source, self::MAX_SOURCE, false);
            if ($sourceStat['size'] !== $receipt['source_bytes']
                || (int) $current->filesize !== $receipt['source_bytes']
                || $derivedStat['size'] !== $receipt['derived_bytes']
                || $this->format($source) !== $receipt['source_format']) {
                throw new PlayerIndexRejected('Candidate size or source format differs.');
            }
            $this->verifyHash($source, $receipt['source_sha256'], $started);
            $this->verifyHash($derivedPath, $receipt['derived_sha256'], $started);
            $this->verifyZip($derivedPath, $receipt, $started);
            $manifest = $this->index->inspectZipManifest($derivedPath, (int) $current->game->maker_id);
            $this->deadline($started);
            // Bind the complete inspected bytes, not just selected player files.
            $this->directory($root);
            $this->directory($job);
            $this->layout($job);
            $this->verifyHash($source, $receipt['source_sha256'], $started);
            $this->verifyHash($derivedPath, $receipt['derived_sha256'], $started);
            if ($sourceStat !== $this->regular($source, self::MAX_SOURCE, false)
                || $derivedStat !== $this->regular($derivedPath, self::MAX_DERIVED, true)
                || $markerStat !== $this->regular($markerPath, 4096, true)
                || !hash_equals($marker, $this->markerBytes($markerPath))) {
                throw new PlayerIndexRejected('Candidate or original changed during review.');
            }
            $this->deadline($started);
            return ['state'=>'candidate-verified', 'file'=>$id, 'files'=>$receipt['files'],
                'expanded_bytes'=>$receipt['expanded_bytes'], 'player_entries'=>count($manifest),
                'source_sha256'=>$receipt['source_sha256'], 'derived_sha256'=>$receipt['derived_sha256']];
        });
    }

    private function eligible(int $id, bool $lock = false): GamesFile
    {
        $query = GamesFile::where('extension','rar')->where('forbidden',0)
            ->whereHas('game', fn ($game) => $game->where('is_banned',0)->whereIn('maker_id',[2,3,9,11]));
        if ($lock) {
            $query->lockForUpdate();
        }
        return $query->with('game')->findOrFail($id);
    }

    private function directory(string $path): void
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0040000
            || ($stat['mode'] & 0027) !== 0 || realpath($path) !== $path) {
            throw new PlayerIndexRejected('Private candidate directory unavailable or unsafe.');
        }
    }

    private function layout(string $job): void
    {
        $names = [];
        foreach (new FilesystemIterator($job, FilesystemIterator::SKIP_DOTS) as $entry) {
            $name = $entry->getFilename();
            if (!in_array($name,['accepted.json','derived.zip'],true)) {
                throw new PlayerIndexRejected('Unexpected candidate directory entry.');
            }
            $names[] = $name;
        }
        if (count($names) !== 2) {
            throw new PlayerIndexRejected('Incomplete candidate.');
        }
    }

    private function regular(string $path, int $max, bool $private): array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0100000
            || $stat['nlink'] !== 1 || $stat['size'] < 1 || $stat['size'] > $max
            || ($private && ($stat['mode'] & 0027) !== 0) || realpath($path) !== $path) {
            throw new PlayerIndexRejected('Candidate or original file unavailable or unsafe.');
        }
        return array_intersect_key($stat,array_flip(['dev','ino','size','mtime','ctime','mode','nlink','uid','gid']));
    }

    private function markerBytes(string $path): string
    {
        $raw = @file_get_contents($path,false,null,0,4097);
        if (!is_string($raw) || strlen($raw) > 4096) {
            throw new PlayerIndexRejected('Candidate marker exceeds limits.');
        }
        return $raw;
    }

    private function receipt(string $raw, string $image): array
    {
        try {
            $marker = json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new PlayerIndexRejected('Invalid candidate marker.');
        }
        if (!is_array($marker) || count($marker) !== 2 || ($marker['image'] ?? null) !== $image
            || !is_array($marker['receipt'] ?? null)) {
            throw new PlayerIndexRejected('Candidate marker or approved image differs.');
        }
        $receipt = $marker['receipt'];
        $keys = ['schema','source_format','source_sha256','source_bytes','derived_sha256','derived_bytes','files','expanded_bytes'];
        if (count($receipt) !== count($keys) || array_diff($keys,array_keys($receipt))) {
            throw new PlayerIndexRejected('Invalid receipt schema.');
        }
        foreach (['schema','source_bytes','derived_bytes','files','expanded_bytes'] as $key) {
            if (!is_int($receipt[$key])) {
                throw new PlayerIndexRejected('Invalid receipt number.');
            }
        }
        foreach (['source_sha256','derived_sha256'] as $key) {
            if (!is_string($receipt[$key]) || !preg_match('/\A[0-9a-f]{64}\z/',$receipt[$key])) {
                throw new PlayerIndexRejected('Invalid receipt digest.');
            }
        }
        if ($receipt['schema'] !== 1 || !in_array($receipt['source_format'],['rar','rar5'],true)
            || $receipt['source_bytes'] < 1 || $receipt['source_bytes'] > self::MAX_SOURCE
            || $receipt['derived_bytes'] < 1 || $receipt['derived_bytes'] > self::MAX_DERIVED
            || $receipt['files'] < 1 || $receipt['files'] > self::MAX_ENTRIES
            || $receipt['expanded_bytes'] < 0 || $receipt['expanded_bytes'] > self::MAX_EXPANDED) {
            throw new PlayerIndexRejected('Receipt exceeds limits or has unsupported format.');
        }
        // The supervisor writes sorted JSON with ASCII-only fixed fields.
        // Comparing the compact canonical form also rejects duplicate keys,
        // which json_decode would otherwise silently accept.
        ksort($receipt);
        $canonical = json_encode(['image'=>$image,'receipt'=>$receipt], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (preg_replace('/[ \t\r\n]+/','',$raw) !== $canonical) {
            throw new PlayerIndexRejected('Noncanonical or duplicate candidate marker.');
        }
        return $receipt;
    }

    private function format(string $path): string
    {
        $magic = @file_get_contents($path,false,null,0,8);
        if ($magic === hex2bin('526172211a070100')) {
            return 'rar5';
        }
        if (is_string($magic) && str_starts_with($magic,hex2bin('526172211a0700'))) {
            return 'rar';
        }
        throw new PlayerIndexRejected('Original is not a supported RAR signature.');
    }

    private function verifyHash(string $path, string $expected, int $started): void
    {
        $this->deadline($started);
        $hash = @hash_file('sha256',$path);
        if (!is_string($hash) || !hash_equals($expected,$hash)) {
            throw new PlayerIndexRejected('Candidate or original digest differs.');
        }
        $this->deadline($started);
    }

    private function verifyZip(string $path, array $receipt, int $started): void
    {
        $zip = new ZipArchive();
        if (@$zip->open($path,ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new PlayerIndexRejected('Invalid derivative ZIP.');
        }
        try {
            if ($zip->numFiles !== $receipt['files']) {
                throw new PlayerIndexRejected('Derivative member count differs.');
            }
            $files = [];
            $dirs = [];
            $total = 0;
            for ($i=0; $i<$zip->numFiles; $i++) {
                $this->deadline($started);
                $stat = $zip->statIndex($i);
                $opsys = $attributes = 0;
                if (!is_array($stat) || !$zip->getExternalAttributesIndex($i,$opsys,$attributes)
                    || $opsys !== ZipArchive::OPSYS_UNIX || (($attributes >> 16) & 0170000) !== 0100000
                    || ($stat['encryption_method'] ?? 0) !== 0 || $stat['comp_method'] !== ZipArchive::CM_DEFLATE
                    || $stat['size'] < 0 || $stat['size'] > self::MAX_MEMBER
                    || $stat['size'] > self::MAX_EXPANDED - $total) {
                    throw new PlayerIndexRejected('Unsupported derivative member or size.');
                }
                $name = $stat['name'];
                $this->reader->validateMember($name);
                if (strlen($name) > 1024 || !mb_check_encoding($name,'UTF-8') || substr_count($name,'/') >= 32) {
                    throw new PlayerIndexRejected('Derivative path exceeds limits.');
                }
                $fold = mb_convert_case($name,MB_CASE_FOLD,'UTF-8');
                if (isset($files[$fold]) || isset($dirs[$fold])) {
                    throw new PlayerIndexRejected('Ambiguous derivative path.');
                }
                $files[$fold] = true;
                $prefix = '';
                $parts = explode('/',$name);
                array_pop($parts);
                foreach ($parts as $part) {
                    $prefix = $prefix === '' ? $part : $prefix.'/'.$part;
                    $key = mb_convert_case($prefix,MB_CASE_FOLD,'UTF-8');
                    if (isset($files[$key]) || (isset($dirs[$key]) && $dirs[$key] !== $prefix)) {
                        throw new PlayerIndexRejected('Ambiguous derivative directory.');
                    }
                    $dirs[$key] = $prefix;
                    if (count($dirs) > self::MAX_ENTRIES) {
                        throw new PlayerIndexRejected('Derivative directory count exceeds limits.');
                    }
                }
                // Validate every member, including those outside the player
                // allowlist. This reads bytes but never executes or extracts.
                $data = $this->reader->readOpenMember($zip,$name);
                $total += strlen($data);
                unset($data);
            }
            if ($total !== $receipt['expanded_bytes']) {
                throw new PlayerIndexRejected('Derivative expanded size differs.');
            }
        } finally {
            $zip->close();
        }
        $this->deadline($started);
    }

    private function deadline(int $started): void
    {
        if (hrtime(true)-$started > self::DEADLINE_NS) {
            throw new PlayerIndexRejected('Candidate verification deadline exceeded.');
        }
    }
}
