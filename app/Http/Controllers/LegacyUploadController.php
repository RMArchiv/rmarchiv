<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Compatibility endpoints for the retired Optimus uploader.
 * Logical client paths are not filesystem paths. All files are owner-scoped.
 */
class LegacyUploadController extends Controller
{
    private const MAX_BYTES = 20 * 1024 * 1024;
    private const MAX_PARTS = 128;
    private const MAX_IMAGE_PIXELS = 4_000_000;

    public function upload(Request $request): JsonResponse
    {
        $parts = $request->input('qqtotalparts', 1);
        $file = $request->file('qqfile');
        if (!is_scalar($parts) || !ctype_digit((string) $parts) || (int) $parts < 1 || (int) $parts > self::MAX_PARTS ||
            !$file instanceof UploadedFile || !$file->isValid() ||
            $file->getSize() <= 0 || $file->getSize() > self::MAX_BYTES) {
            return $this->invalid('A valid non-empty upload up to 20 MB is required.');
        }

        $directories = [];
        foreach (['base_directory', 'sub_directory'] as $key) {
            $value = $request->input($key, '');
            if ($value === '' || $value === 'null' || $value === null) {
                continue;
            }
            if (!is_string($value) || strlen($value) > 160 ||
                !preg_match('~\A[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\z~D', $value)) {
                return $this->invalid('Invalid upload directory.');
            }
            $directories[] = $value;
        }

        $original = $request->input('qqfilename', $file->getClientOriginalName());
        if (!is_string($original) || strlen($original) > 255 || basename($original) !== $original || str_contains($original, '\\') || preg_match('/[\x00-\x1f]/', $original)) {
            return $this->invalid('Invalid original filename.');
        }
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!preg_match('/\A[a-z0-9]{1,16}\z/D', $ext)) {
            return $this->invalid('Invalid filename extension.');
        }

        if ((int) $parts > 1) {
            return $this->chunk($request, $file, $directories, $original, $ext, (int) $parts);
        }
        $id = (string) Str::uuid();
        $name = $id.'.'.$ext;
        $logical = implode('/', [...$directories, $id]);
        $root = $this->root($request, $id);
        $disk = Storage::disk('legacy_uploads');
        $meta = [
            'uuid' => $id,
            'name' => $name,
            'upload_path' => $logical,
            'original_name' => $original,
            'file_type' => 'file',
        ];
        try {
            $disk->putFileAs($root, $file, 'payload');
            $meta = $this->finish($root, $meta);
        } catch (\Throwable $e) {
            report($e);
            $disk->deleteDirectory($root);
            return response()->json(['success' => false, 'error' => 'Could not save uploaded file.'], 500);
        }

        return $this->uploadResponse($meta);
    }

    public function session(Request $request): JsonResponse
    {
        $paths = $request->query()['optimus_uploader_files'] ?? [];
        if (!is_array($paths) || count($paths) > 100) {
            return $this->invalid('Invalid upload session.');
        }
        $items = [];
        foreach ($paths as $path) {
            $meta = $this->lookup($request, $path);
            if ($meta === null) {
                $items[] = ['type' => 'error', 'error_code' => 'S0001'];
                continue;
            }
            $items[] = [...$this->publicMeta($meta), 'type' => 'session',
                'upload_path' => $meta['upload_path'].'.'.pathinfo($meta['name'], PATHINFO_EXTENSION)];
        }

        return response()->json($items);
    }

    public function delete(Request $request, string $uuid): JsonResponse
    {
        $path = $request->input('upload_path', $uuid);
        // Resolve only exact logical paths or a server UUID; partial uploads
        // can be cancelled by their server UUID, never by a filesystem path.
        $meta = $this->lookup($request, $path);
        $id = $meta['uuid'] ?? (is_string($path) && Str::isUuid($path) ? $path : null);
        if ($id === null) {
            return response()->json(['success' => false, 'error' => 'Upload not found.'], 404);
        }

        return $this->locked($request, function () use ($request, $path, $id) {
            $disk = Storage::disk('legacy_uploads');
            $root = $this->root($request, $id);
            if (!$this->lookup($request, $path) &&
                !($path === $id && $disk->exists($root.'/chunks.json') && !$disk->exists($root.'/metadata.json'))) {
                return response()->json(['success' => false, 'error' => 'Upload not found.'], 404);
            }
            $disk->deleteDirectory($root);
            return response()->json(['deleted' => [$path]]);
        });
    }


    private function chunk(Request $request, UploadedFile $file, array $directories, string $original, string $ext, int $parts): JsonResponse
    {
        $client = $request->input('qquuid');
        $index = $request->input('qqpartindex');
        $total = $request->input('qqtotalfilesize');
        if (!is_string($client) || !Str::isUuid($client) ||
            !is_scalar($index) || !ctype_digit((string) $index) || (int) $index >= $parts ||
            !is_scalar($total) || !ctype_digit((string) $total) ||
            (int) $total < 1 || (int) $total > self::MAX_BYTES) {
            return $this->invalid('Invalid multipart upload metadata.');
        }
        $index = (int) $index;
        $total = (int) $total;
        // Stable server-derived identifier for retry/resume, scoped to the owner.
        $hash = hash_hmac('sha256', $request->user()->getAuthIdentifier().':'.strtolower($client), config('app.key'));
        $id = substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-8'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
        $root = $this->root($request, $id);
        $disk = Storage::disk('legacy_uploads');
        $contract = ['parts' => $parts, 'total' => $total, 'original' => $original, 'directories' => $directories];
        return $this->locked($request, function () use ($disk, $root, $contract, $id, $index, $total, $parts, $file, $ext, $original, $directories) {
            $manifestPath = $root.'/chunks.json';
            if ($disk->exists($manifestPath)) {
                if (json_decode($disk->get($manifestPath), true) !== $contract) {
                    return $this->invalid('Multipart upload metadata changed.');
                }
            } else {
                $disk->put($manifestPath, json_encode($contract, JSON_THROW_ON_ERROR));
            }

            $part = $root.'/parts/'.$index;
            $digest = hash_file('sha256', $file->getRealPath());
            $digestPath = $root.'/hashes/'.$index;
            if ($disk->exists($digestPath) && $disk->get($digestPath) !== $digest) {
                return $this->invalid('Conflicting upload part.');
            }
            if ($disk->exists($root.'/metadata.json') && $disk->exists($root.'/payload')) {
                return $this->uploadResponse(json_decode($disk->get($root.'/metadata.json'), true, flags: JSON_THROW_ON_ERROR));
            }
            if (!$disk->exists($part)) {
                $received = 0;
                foreach ($disk->files($root.'/parts') as $existing) {
                    $received += $disk->size($existing);
                }
                if ($received + $file->getSize() > $total) {
                    return $this->invalid('Multipart upload exceeds declared size.');
                }
                $disk->putFileAs($root.'/parts', $file, (string) $index);
                $disk->put($digestPath, $digest);
            } elseif (hash_file('sha256', $disk->path($part)) !== $digest) {
                return $this->invalid('Conflicting upload part.');
            } else {
                $disk->put($digestPath, $digest);
            }

            $size = 0;
            for ($i = 0; $i < $parts; $i++) {
                if (!$disk->exists($root.'/parts/'.$i)) {
                    return response()->json(['success' => true, 'chunk' => true, 'uuid' => $id]);
                }
                $size += $disk->size($root.'/parts/'.$i);
            }
            if ($size !== $total) {
                return $this->invalid('Multipart upload size does not match.');
            }
            $output = fopen($disk->path($root.'/assembling'), 'wb');
            if ($output === false) {
                throw new \RuntimeException('Cannot assemble upload.');
            }
            try {
                for ($i = 0; $i < $parts; $i++) {
                    $input = $disk->readStream($root.'/parts/'.$i);
                    if (!is_resource($input)) {
                        throw new \RuntimeException('Cannot read upload part.');
                    }
                    try {
                        if (stream_copy_to_stream($input, $output) !== $disk->size($root.'/parts/'.$i)) {
                            throw new \RuntimeException('Incomplete upload assembly.');
                        }
                    } finally {
                        fclose($input);
                    }
                }
            } finally {
                fclose($output);
            }
            $disk->move($root.'/assembling', $root.'/payload');
            $meta = $this->finish($root, [
                'uuid' => $id, 'name' => $id.'.'.$ext,
                'upload_path' => implode('/', [...$directories, $id]),
                'original_name' => $original, 'file_type' => 'file',
            ]);
            $disk->deleteDirectory($root.'/parts');
            return $this->uploadResponse($meta);
        });
    }

    private function locked(Request $request, callable $callback): mixed
    {
        $disk = Storage::disk('legacy_uploads');
        // One lock per owner bounds lock-file growth. Never unlink a live lock.
        $disk->makeDirectory('locks');
        $handle = fopen($disk->path('locks/'.(int) $request->user()->getAuthIdentifier().'.lock'), 'c');
        if ($handle === false) {
            throw new \RuntimeException('Cannot lock upload.');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Cannot lock upload.');
            }
            return $callback();
        } finally {
            fclose($handle);
        }
    }

    private function finish(string $root, array $meta): array
    {
        $disk = Storage::disk('legacy_uploads');
        $path = $disk->path($root.'/payload');
        $image = @getimagesize($path);
        if ($image && in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            && $image[0] > 0 && $image[1] > 0 && $image[0] * $image[1] <= self::MAX_IMAGE_PIXELS) {
            $source = @imagecreatefromstring($disk->get($root.'/payload'));
            if ($source !== false) {
                $scale = min(1, 320 / max($image[0], $image[1]));
                $thumb = imagescale($source, max(1, (int) ($image[0] * $scale)), max(1, (int) ($image[1] * $scale)));
                if ($thumb !== false && imagepng($thumb, $disk->path($root.'/thumbnail.png'))) {
                    $meta['file_type'] = 'image';
                }
            }
        }
        $disk->put($root.'/metadata.json', json_encode($meta, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        return $meta;
    }

    private function publicMeta(array $meta): array
    {
        if ($meta['file_type'] === 'image') {
            $meta['thumbnailUrl'] = route('legacy-upload.thumbnail', ['uuid' => $meta['uuid']], false);
        }
        return $meta;
    }

    private function uploadResponse(array $meta): JsonResponse
    {
        return response()->json([...$this->publicMeta($meta), 'type' => 'upload', 'success' => true]);
    }

    public function thumbnail(Request $request, string $uuid): StreamedResponse
    {
        $meta = $this->lookup($request, $uuid);
        $disk = Storage::disk('legacy_uploads');
        abort_unless($meta && $meta['file_type'] === 'image' && $disk->exists($this->root($request, $uuid).'/thumbnail.png'), 404);
        return $disk->response($this->root($request, $uuid).'/thumbnail.png', 'thumbnail.png', [
            'Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function root(Request $request, string $id): string
    {
        return 'users/'.(int) $request->user()->getAuthIdentifier().'/'.$id;
    }

    private function lookup(Request $request, mixed $path): ?array
    {
        if (!is_string($path) || strlen($path) > 400 ||
            !preg_match('~\A(?:[a-zA-Z0-9_-]+/)*([a-f0-9-]{36})(?:\.[a-z0-9]{1,16})?\z~D', $path, $matches) ||
            !Str::isUuid($matches[1])) {
            return null;
        }
        $root = $this->root($request, $matches[1]);
        $disk = Storage::disk('legacy_uploads');
        if (!$disk->exists($root.'/metadata.json') || !$disk->exists($root.'/payload')) {
            return null;
        }
        $meta = json_decode($disk->get($root.'/metadata.json'), true);
        if (!is_array($meta) || ($meta['uuid'] ?? null) !== $matches[1]) {
            return null;
        }
        $fullPath = $meta['upload_path'].'.'.pathinfo($meta['name'], PATHINFO_EXTENSION);
        return in_array($path, [$meta['uuid'], $meta['upload_path'], $fullPath], true) ? $meta : null;
    }

    private function invalid(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $message], 422);
    }
}
