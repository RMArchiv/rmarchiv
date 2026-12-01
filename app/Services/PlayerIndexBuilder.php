<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\PlayerIndexjson;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/**
 * Builds only metadata. No extraction, execution or modification of an archive.
 * Run one explicit file at a time in a resource-limited CLI worker.
 */
final class PlayerIndexBuilder
{
    private const MAX_ENTRIES = 20000;
    private const MAX_TOTAL_BYTES = 4294967296;
    private const MAX_ARCHIVE_BYTES = 2147483647;
    private const MAX_MEMBER_BYTES = 67108864;
    private const MAX_PATH_BYTES = 1024;
    private const ENGINES = [2, 3, 6, 9, 11];
    public const ASSET_FOLDERS = [
        'backdrop', 'battle', 'battle2', 'battlecharset', 'battleweapon',
        'charset', 'chipset', 'faceset', 'frame', 'gameover', 'monster',
        'panorama', 'picture', 'system', 'system2', 'title', 'music', 'sound',
    ];
    private const ROOT_FILES = ['rpg_rt.ldb', 'rpg_rt.lmt', 'rpg_rt.ini', 'rpg_rt.dat'];

    public function __construct(private ArchiveDownload $archive, private PlayerArchive $reader)
    {
    }

    /** Preview by default. Applying never overwrites an existing index. */
    public function build(int $id, bool $apply = false, bool $review = false): array
    {
        if ($apply && $review) {
            throw new PlayerIndexRejected('Review and apply are mutually exclusive.');
        }
        return $this->withValidatedIndex($id, function (GamesFile $current, string $path, array $rows, ?string $digest, array $inventory) use ($id, $apply, $review) {
            $existing = PlayerIndexjson::whereGamefileId($id)->orderBy('id')->limit(self::MAX_ENTRIES + 1)->get(['key','value','filename']);
            if ($existing->count() > self::MAX_ENTRIES) {
                throw new PlayerIndexRejected('Existing index exceeds review limit.');
            }
            $same = $existing->count() === count($rows)
                && $existing->map(fn ($row) => $row->only(['key','value','filename']))->sortBy('key')->values()->all()
                    === collect($rows)->sortBy('key')->values()->all();
            $state = $existing->isEmpty() ? 'new' : ($same ? 'unchanged' : 'existing-index-review');
            if ($apply && $state === 'existing-index-review') {
                throw new PlayerIndexRejected('Existing index differs; manual review required.');
            }
            if ($apply && $state === 'new') {
                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table('player_indexjson')->insert(array_map(fn ($row) => [
                        ...$row, 'gamefile_id'=>$id, 'created_at'=>now(), 'updated_at'=>now(),
                    ], $chunk));
                }
                $state = 'created';
            }
            $result = ['state'=>$state, 'entries'=>count($rows), 'existing'=>$existing->count()];
            if ($review) {
                $result['review'] = app(PlayerIndexReview::class)->compare(
                    $rows, $existing->map(fn ($row) => $row->only(['key','value','filename']))->all(), $inventory
                );
            }
            return $result;
        }, false, $review);
    }

    /** Share the validated archive manifest and lock with derivative builders. */
    public function withValidatedIndex(int $id, callable $callback, bool $verifyContent = false, bool $includeInventory = false, bool $collectCollisions = false): mixed
    {
        $file = $this->eligible($id);
        $path = $this->archive->path($file->filename, 'games');
        $before = stat($path);
        if (!is_array($before) || $before['size'] <= 0 || $before['size'] > self::MAX_ARCHIVE_BYTES) {
            throw new PlayerIndexRejected('Archive exceeds input limits.');
        }
        $digest = $verifyContent ? $this->archiveHash($path) : null;
        ['rows'=>$rows, 'inventory'=>$inventory] = $this->inspectZip($path, (int) $file->game->maker_id, $includeInventory, $collectCollisions);
        $fingerprint = fn (array $stat) => array_intersect_key($stat, array_flip(['dev','ino','size','mtime','ctime']));
        clearstatcache(true, $path);
        $after = stat($path);
        if (!is_array($after) || $fingerprint($before) !== $fingerprint($after)) {
            throw new PlayerIndexRejected('Archive changed during inspection.');
        }

        return DB::transaction(function () use ($id, $file, $rows, $callback, $path, $before, $fingerprint, $digest, $inventory) {
            // Serialize with archive withdrawal/restoration and parent moderation.
            Game::lockForUpdate()->findOrFail($file->game_id);
            $current = $this->eligible($id, true);
            clearstatcache(true, $path);
            $stat = stat($path);
            if ((int) $current->game_id !== (int) $file->game_id || $current->filename !== $file->filename || (int) $current->game->maker_id !== (int) $file->game->maker_id
                || !is_array($stat) || $fingerprint($stat) !== $fingerprint($before)) {
                throw new PlayerIndexRejected('Archive relation changed during inspection.');
            }
            $result = $callback($current, $path, $rows, $digest, $inventory);
            if ($digest !== null && !hash_equals($digest, $this->archiveHash($path))) {
                throw new PlayerIndexRejected('Archive content changed during processing.');
            }
            clearstatcache(true, $path);
            $stat = stat($path);
            if (!is_array($stat) || $fingerprint($stat) !== $fingerprint($before)) {
                throw new PlayerIndexRejected('Archive changed during processing.');
            }
            return $result;
        });
    }

    private function archiveHash(string $path): string
    {
        $digest = @hash_file('sha256', $path);
        if (!is_string($digest)) {
            throw new PlayerIndexRejected('Archive could not be verified.');
        }
        return $digest;
    }

    private function eligible(int $id, bool $lock = false): GamesFile
    {
        $query = GamesFile::where('forbidden', 0)->where('extension', 'zip')
            ->whereHas('game', fn ($game) => $game->where('is_banned', 0)->whereIn('maker_id', self::ENGINES));
        if ($lock) {
            $query->lockForUpdate();
        }
        return $query->with('game')->findOrFail($id);
    }

    /** Internal CLI helper. Caller must establish eligible archive identity and input size. */
    public function inspectZipManifest(string $path, int $maker): array
    {
        return $this->inspectZip($path,$maker,false)['rows'];
    }

    private function inspectZip(string $path, int $maker, bool $includeInventory, bool $collectCollisions = false): array
    {
        $zip = new ZipArchive();
        if (@$zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new PlayerIndexRejected('Invalid ZIP directory.');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new PlayerIndexRejected('Archive exceeds entry count limit.');
            }
            $members = [];
            $inventory = [];
            $seen = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    throw new PlayerIndexRejected('Invalid ZIP entry.');
                }
                $name = $stat['name'];
                $directory = str_ends_with($name, '/');
                $checked = $directory ? substr($name, 0, -1) : $name;
                $this->reader->validateMember($checked);
                if (strlen($name) > self::MAX_PATH_BYTES || !mb_check_encoding($name,'UTF-8')
                    || isset($seen[$checked])) {
                    throw new PlayerIndexRejected('Invalid or ambiguous ZIP path.');
                }
                $seen[$checked] = true;
                $opsys = $attributes = 0;
                if (!$zip->getExternalAttributesIndex($i,$opsys,$attributes)) {
                    throw new PlayerIndexRejected('Missing ZIP attributes.');
                }
                if ($opsys === ZipArchive::OPSYS_UNIX) {
                    $type = ($attributes >> 16) & 0170000;
                    if ($type !== 0 && $type !== ($directory ? 0040000 : 0100000)) {
                        throw new PlayerIndexRejected('Nonregular ZIP entry.');
                    }
                }
                if ($stat['size'] < 0 || ($stat['encryption_method'] ?? 0) !== 0
                    || $stat['size'] > self::MAX_TOTAL_BYTES - $total) {
                    throw new PlayerIndexRejected('Unsupported ZIP entry or expanded size limit.');
                }
                $total += $stat['size'];
                if ($includeInventory) {
                    $inventory[$name] = ['directory'=>$directory, 'size'=>$stat['size']];
                }
                if (!$directory && !str_starts_with($name, '__MACOSX/')) {
                    $members[$name] = $stat['size'];
                }
            }

            return ['rows'=>$maker === 6 ? $this->mv($members) : $this->easyRpg($members, $collectCollisions), 'inventory'=>$inventory];
        } finally {
            $zip->close();
        }
    }

    private function mv(array $members): array
    {
        $roots = [];
        foreach ($members as $name => $size) {
            if (preg_match('~(?:^|/)www/index\.html\z~D', $name)) {
                $prefix = substr($name, 0, -strlen('index.html'));
                if ($size > 0 && ($members[$prefix.'js/rpg_core.js'] ?? 0) > 0
                    && ($members[$prefix.'js/rpg_managers.js'] ?? 0) > 0) {
                    $roots[] = $prefix;
                }
            }
        }
        if (count($roots) !== 1) {
            throw new PlayerIndexRejected('Missing or ambiguous MV root.');
        }
        $prefix = $roots[0];
        foreach ($members as $name => $size) {
            if (str_starts_with($name,$prefix) && $size > self::MAX_MEMBER_BYTES) {
                throw new PlayerIndexRejected('MV member exceeds player read limit.');
            }
        }
        return [['key'=>'www','value'=>$prefix,'filename'=>$prefix]];
    }

    private function easyRpg(array $members, bool $collectCollisions = false): array
    {
        $roots = [];
        $lower = [];
        foreach ($members as $name => $size) {
            $key = mb_strtolower($name,'UTF-8');
            if (isset($lower[$key])) {
                throw new PlayerIndexRejected('Ambiguous case-insensitive ZIP path.');
            }
            $lower[$key] = $name;
        }
        foreach ($lower as $name => $original) {
            if (basename($name) === 'rpg_rt.ldb') {
                $prefix = substr($name,0,-strlen('rpg_rt.ldb'));
                if ($members[$original] > 0 && isset($lower[$prefix.'rpg_rt.lmt'])
                    && $members[$lower[$prefix.'rpg_rt.lmt']] > 0) {
                    $roots[] = $prefix;
                }
            }
        }
        if (count($roots) !== 1) {
            throw new PlayerIndexRejected('Missing or ambiguous EasyRPG root.');
        }

        $rows = [];
        $keys = [];
        $prefix = $roots[0];
        foreach ($lower as $name => $original) {
            if (!str_starts_with($name,$prefix)) {
                continue;
            }
            $relative = substr($name,strlen($prefix));
            $parts = explode('/',$relative);
            if (count($parts) === 1 && (in_array($relative,self::ROOT_FILES,true) || preg_match('/\Amap[0-9]{4}\.lmu\z/',$relative))) {
                $value = './'.$relative;
                $key = $value;
            } elseif (count($parts) === 2 && in_array($parts[0],self::ASSET_FOLDERS,true)
                && preg_match('/\.(?:png|bmp|xyz|jpg|jpeg|webp|wav|mid|midi|ogg|mp3|flac|wma|mod|xm|it|s3m|opus|aif|aiff)\z/',$relative)) {
                $value = $relative;
                $key = preg_replace('/\.[a-z0-9]+\z/','',$relative);
            } else {
                // Never index embedded executables, DLLs, saves or unrelated files.
                continue;
            }
            $key = str_replace('/','\/',$key);
            $value = str_replace('/','\/',$value);
            if (isset($keys[$key]) && !$collectCollisions) {
                throw new PlayerIndexRejected('Ambiguous or oversized player entry.', 1);
            }
            if (strlen($key) > self::MAX_PATH_BYTES || strlen($value) > self::MAX_PATH_BYTES) {
                throw new PlayerIndexRejected('Ambiguous or oversized player entry.', 2);
            }
            if ($members[$original] > self::MAX_MEMBER_BYTES) {
                throw new PlayerIndexRejected('Ambiguous or oversized player entry.', 3);
            }
            $keys[$key] = true;
            $rows[] = ['key'=>$key,'value'=>$value,'filename'=>$original];
        }
        return array_values($rows);
    }
}
