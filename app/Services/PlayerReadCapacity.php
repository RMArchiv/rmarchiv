<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Bound expensive ZIP opens and reads across PHP workers on one trusted host.
 * Kernel locks are released on process exit; lock files are never unlinked.
 */
final class PlayerReadCapacity
{
    public const SLOTS = 4;

    public function run(callable $work): mixed
    {
        $root = rtrim(Storage::disk('player_read_locks')->path(''), DIRECTORY_SEPARATOR);
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
            abort(503, 'Player read capacity unavailable.');
        }
        abort_unless(realpath($root) === $root && !is_link($root), 503);
        for ($slot = 0; $slot < self::SLOTS; $slot++) {
            $path = $root.'/slot-'.$slot.'.lock';
            clearstatcache(true, $path);
            $before = @lstat($path);
            abort_if($before !== false && !$this->regular($before), 503);
            $handle = @fopen($path, 'c');
            abort_unless(is_resource($handle), 503);
            try {
                clearstatcache(true, $path);
                $opened = fstat($handle);
                $named = @lstat($path);
                abort_unless(is_array($opened) && is_array($named)
                    && $this->regular($opened) && $this->regular($named)
                    && $opened['dev'] === $named['dev'] && $opened['ino'] === $named['ino']
                    && realpath($path) === $path, 503);
                if (!flock($handle, LOCK_EX | LOCK_NB, $wouldBlock)) {
                    abort_unless($wouldBlock === 1, 503);
                    continue;
                }
                return $work();
            } finally {
                fclose($handle);
            }
        }
        // Do not queue more PHP workers behind a busy reader.
        abort(503, 'Player read capacity busy.', ['Retry-After'=>'2', 'Cache-Control'=>'private, no-store']);
    }

    private function regular(array $stat): bool
    {
        return ($stat['mode'] & 0170000) === 0100000 && $stat['nlink'] === 1;
    }
}
