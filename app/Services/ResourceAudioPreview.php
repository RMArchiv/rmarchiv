<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Resource;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Bounded PCM-only preview; never invokes a decoder or emits arbitrary source chunks. */
final class ResourceAudioPreview
{
    private const MAX_SOURCE_BYTES = 64 * 1024 * 1024;
    private const MAX_CHUNKS = 128;
    public const SECONDS = 30;

    public static function candidate(?string $path, ?string $kind): bool
    {
        $filename = ResourceRasterPreview::filename($path);
        return $kind === 'audio' && $filename !== null && strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'wav';
    }

    public function available(string $id): bool
    {
        try {
            return $this->withSource($id, fn ($handle, $format) => true);
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 404) throw $e;
            return false;
        }
    }

    public function render(string $id): string
    {
        return $this->withSource($id, function ($handle, $format): string {
            $length = min($format['length'], $format['byteRate'] * self::SECONDS);
            abort_unless(fseek($handle, $format['offset']) === 0, 404);
            $samples = self::read($handle, $length);
            $padding = $length % 2;
            return 'RIFF'.pack('V', 36 + $length + $padding).'WAVEfmt '.pack('VvvVVvv', 16, 1,
                $format['channels'], $format['rate'], $format['byteRate'], $format['align'], $format['bits'])
                .'data'.pack('V', $length).$samples.str_repeat("\0", $padding);
        });
    }

    private function withSource(string $id, callable $action): mixed
    {
        $resource = Resource::whereKey($id)->first(['id','content_type','content_path']);
        abort_unless($resource && self::candidate($resource->content_path, $resource->content_type), 404);
        $path = app(ArchiveDownload::class)->path($resource->content_path, 'resources');
        $handle = @fopen($path, 'rb');
        abort_unless(is_resource($handle), 404);
        try {
            return $action($handle, $this->inspect($handle));
        } finally {
            fclose($handle);
        }
    }

    private static function read($handle, int $length): string
    {
        abort_unless($length > 0 && $length <= 48000 * 4 * self::SECONDS, 404);
        $bytes = @fread($handle, $length);
        abort_unless(is_string($bytes) && strlen($bytes) === $length, 404);
        return $bytes;
    }

    private function inspect($handle): array
    {
        $stat = fstat($handle);
        abort_unless(is_array($stat) && ($stat['mode'] & 0170000) === 0100000
            && $stat['size'] >= 44 && $stat['size'] <= self::MAX_SOURCE_BYTES, 404);
        $header = self::read($handle, 12);
        $end = (int) $stat['size'];
        abort_unless(substr($header,0,4) === 'RIFF' && substr($header,8,4) === 'WAVE'
            && unpack('V',substr($header,4,4))[1] === $end - 8, 404);
        $format = null;
        $data = null;
        $position = 12;
        $chunks = 0;
        while ($position < $end) {
            abort_unless(++$chunks <= self::MAX_CHUNKS && $end - $position >= 8, 404);
            $chunk = self::read($handle,8);
            $kind = substr($chunk,0,4);
            $length = unpack('V',substr($chunk,4,4))[1];
            $offset = $position + 8;
            $padded = $length + ($length % 2);
            abort_unless($padded <= $end - $offset, 404);
            if ($kind === 'fmt ') {
                abort_unless($format === null && $length === 16, 404);
                $format = unpack('vencoding/vchannels/Vrate/VbyteRate/valign/vbits',self::read($handle,16));
                abort_unless($format['encoding'] === 1 && in_array($format['channels'],[1,2],true)
                    && in_array($format['bits'],[8,16],true) && $format['rate'] >= 8000 && $format['rate'] <= 48000
                    && $format['align'] === $format['channels'] * intdiv($format['bits'],8)
                    && $format['byteRate'] === $format['rate'] * $format['align'], 404);
            } elseif ($kind === 'data') {
                abort_unless($format !== null && $data === null && $length > 0 && $length % $format['align'] === 0, 404);
                $data = ['offset'=>$offset,'length'=>$length];
            }
            // Skip all other chunks without loading them into memory.
            $position = $offset + $padded;
            abort_unless(fseek($handle,$position) === 0,404);
        }
        abort_unless($position === $end && $format !== null && $data !== null,404);
        return $format + $data;
    }
}
