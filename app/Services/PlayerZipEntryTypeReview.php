<?php

namespace App\Services;

use App\Models\GamesFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use ZipArchive;

/** Central-directory metadata only; never reads rejected entry payloads. */
final class PlayerZipEntryTypeReview
{
    public const COUNTERS = [
        'complete','unavailable','invalid_metadata','budget_rejected','archives_with_rejected_entries',
        'entries','rejected_entries','unix_symlink','unix_special','unix_type_mismatch',
        'dos_volume_label','dos_directory_without_slash','other_type',
        'rejected_zero_size','rejected_nonempty','rejected_directory_name','rejected_file_name',
        'exact_index_member','canonical_index_member','hash_mapping_candidate',
        'no_known_reference','unresolved_references','rejected_names_with_descendants',
        'rejected_names_with_slash_alias',
    ];

    public function __construct(private ArchiveDownload $archive, private PlayerArchive $reader)
    {
    }

    /** Explain the existing guard, without changing its acceptance policy. */
    public static function rejection(int $opsys, int $attributes, bool $directory): ?string
    {
        if (PlayerArchive::entryTypeMatches($opsys,$attributes,$directory)) return null;
        if ($opsys === ZipArchive::OPSYS_UNIX) {
            return match (($attributes >> 16) & 0170000) {
                0120000 => 'unix_symlink',
                0040000,0100000 => 'unix_type_mismatch',
                default => 'unix_special',
            };
        }
        if ($opsys === ZipArchive::OPSYS_DOS) {
            return ($attributes & 0x08) !== 0 ? 'dos_volume_label' : 'dos_directory_without_slash';
        }
        return 'other_type';
    }

    public function inspect(GamesFile $file): array
    {
        $r = array_fill_keys(self::COUNTERS,0);
        try {
            $path = $this->archive->path($file->filename,'games');
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 404) throw $e;
            $r['unavailable'] = 1;
            return $r;
        }
        clearstatcache(true,$path);
        $before = @stat($path);
        if (!is_array($before) || $before['size'] <= 0 || !is_readable($path)) {
            $r['unavailable'] = 1;
            return $r;
        }
        if ($before['size'] > PlayerZipLimits::MAX_ARCHIVE_BYTES) {
            $r['budget_rejected'] = 1;
            return $r;
        }
        $zip = new ZipArchive();
        if (@$zip->open($path,ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            $r['invalid_metadata'] = 1;
            return $r;
        }
        try {
            if ($zip->numFiles > PlayerZipLimits::MAX_INDEX_ENTRIES) {
                $r['budget_rejected'] = 1;
                return $r;
            }
            if ($zip->numFiles < 1) {
                $r['invalid_metadata'] = 1;
                return $r;
            }
            $rejected = [];
            $rejectedBytes = 0;
            for ($i=0; $i<$zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $opsys = $attributes = 0;
                if (!is_array($stat) || !is_string($stat['name'] ?? null)
                    || !is_int($stat['size'] ?? null) || $stat['size'] < 0
                    || !$zip->getExternalAttributesIndex($i,$opsys,$attributes)) {
                    $r['invalid_metadata'] = 1;
                    return $r;
                }
                $r['entries']++;
                $directory = str_ends_with($stat['name'],'/');
                $reason = self::rejection($opsys,$attributes,$directory);
                if ($reason === null) continue;
                $r[$reason]++;
                $r['rejected_entries']++;
                $r[$directory?'rejected_directory_name':'rejected_file_name']++;
                $r[$stat['size']===0?'rejected_zero_size':'rejected_nonempty']++;
                $rejectedBytes += strlen($stat['name']);
                if ($rejectedBytes > PlayerIndexBudget::MAX_KEY_BYTES) {
                    $r['budget_rejected'] = 1;
                    return $r;
                }
                $rejected[] = $stat['name'];
            }
            if ($rejected !== []) {
                $r['archives_with_rejected_entries'] = 1;
                $this->references((int)$file->id,$rejected,$r);
                $this->directoryClues($zip,$rejected,$r);
            }
            clearstatcache(true,$path);
            $after = @stat($path);
            foreach (['dev','ino','size','mtime','ctime'] as $key) {
                if (!is_array($after) || $before[$key] !== $after[$key]) {
                    throw new PlayerIndexRejected('Archive changed during entry-type review.');
                }
            }
            $r['complete'] = 1;
            return $r;
        } finally {
            $zip->close();
        }
    }

    /** Exact name topology only; no normalization or inference of safe directory semantics. */
    private function directoryClues(ZipArchive $zip,array $members,array &$r): void
    {
        $suspects = $descendants = $aliases = [];
        foreach ($members as $member) {
            if (!str_ends_with($member,'/')) $suspects['n:'.$member] = true;
        }
        if ($suspects === []) return;
        for ($i=0; $i<$zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name)) throw new PlayerIndexRejected('ZIP metadata changed during review.');
            $offset = 0;
            while (($slash = strpos($name,'/',$offset)) !== false) {
                $prefix = 'n:'.substr($name,0,$slash);
                if (isset($suspects[$prefix])) {
                    if ($slash === strlen($name)-1) $aliases[$prefix] = true;
                    else $descendants[$prefix] = true;
                }
                $offset = $slash+1;
            }
        }
        $r['rejected_names_with_descendants'] = count($descendants);
        $r['rejected_names_with_slash_alias'] = count($aliases);
    }

    private function references(int $id,array $members,array &$r): void
    {
        // Bounds apply before building the lookup maps. Exact strings only.
        $index = DB::table('player_indexjson')->where('gamefile_id',$id)->orderBy('id')
            ->limit(PlayerIndexBudget::MAX_ROWS+1)->get(['key','filename']);
        $hashes = DB::table('player_file_gamefile_rel')->where('gamefile_id',$id)->orderBy('id')
            ->limit(PlayerIndexBudget::MAX_ROWS+1)->pluck('orig_filename');
        $bytes = 0;
        if ($index->count() > PlayerIndexBudget::MAX_ROWS || $hashes->count() > PlayerIndexBudget::MAX_ROWS) {
            $r['unresolved_references'] = count($members);
            return;
        }
        $byName = $byHash = [];
        foreach ($index as $row) {
            $bytes += strlen((string)$row->key)+strlen((string)$row->filename);
            if ($bytes > PlayerIndexBudget::MAX_KEY_BYTES) {
                $r['unresolved_references'] = count($members);
                return;
            }
            if (is_string($row->filename) && is_string($row->key)) $byName['n:'.$row->filename][] = $row->key;
        }
        $bytes = 0;
        foreach ($hashes as $key) {
            $bytes += strlen((string)$key);
            if ($bytes > PlayerIndexBudget::MAX_KEY_BYTES) {
                $r['unresolved_references'] = count($members);
                return;
            }
            $byHash['k:'.$key] = true;
        }
        foreach ($members as $member) {
            $keys = $byName['n:'.$member] ?? [];
            $exact = $keys !== [];
            $canonical = false;
            $hash = isset($byHash['k:'.$member]);
            foreach ($keys as $key) {
                $hash = $hash || isset($byHash['k:'.$key]);
                try {
                    $this->reader->validateMember($member);
                    $canonical = $canonical || EasyRpgRuntimePath::forMember($key,$member)!==null;
                } catch (HttpExceptionInterface) {
                    // Unsafe names cannot be canonical player candidates.
                }
            }
            $r['exact_index_member'] += (int)$exact;
            $r['canonical_index_member'] += (int)$canonical;
            $r['hash_mapping_candidate'] += (int)$hash;
            $r['no_known_reference'] += (int)(!$exact && !$hash);
        }
    }
}
