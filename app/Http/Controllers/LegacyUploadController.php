<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Compatibility endpoints for the retired Optimus uploader.
 * Logical client paths are not filesystem paths. All files are owner-scoped.
 */
class LegacyUploadController extends Controller
{
    private const MAX_BYTES = 20 * 1024 * 1024;

    public function upload(Request $request): JsonResponse
    {
        $parts = $request->input('qqtotalparts', 1);
        $file = $request->file('qqfile');
        if (!is_scalar($parts) || (string) $parts !== '1' ||
            !$file instanceof UploadedFile || !$file->isValid() ||
            $file->getSize() <= 0 || $file->getSize() > self::MAX_BYTES) {
            return $this->invalid('A non-empty single-part upload up to 20 MB is required.');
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

        $ext = strtolower($file->getClientOriginalExtension());
        if (!preg_match('/\A[a-z0-9]{1,16}\z/D', $ext)) {
            return $this->invalid('Invalid filename extension.');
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
            'original_name' => $file->getClientOriginalName(),
            'file_type' => str_starts_with((string) $file->getMimeType(), 'image/') ? 'image' : 'file',
        ];
        try {
            $disk->putFileAs($root, $file, 'payload');
            $disk->put($root.'/metadata.json', json_encode($meta, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        } catch (\Throwable $e) {
            report($e);
            $disk->deleteDirectory($root);
            return response()->json(['success' => false, 'error' => 'Could not save uploaded file.'], 500);
        }

        return response()->json([...$meta, 'type' => 'upload', 'success' => true]);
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
            $items[] = [...$meta, 'type' => 'session',
                'upload_path' => $meta['upload_path'].'.'.pathinfo($meta['name'], PATHINFO_EXTENSION)];
        }

        return response()->json($items);
    }

    public function delete(Request $request, string $uuid): JsonResponse
    {
        $path = $request->input('upload_path', $uuid);
        $meta = $this->lookup($request, $path);
        if ($meta === null) {
            return response()->json(['success' => false, 'error' => 'Upload not found.'], 404);
        }
        Storage::disk('legacy_uploads')->deleteDirectory($this->root($request, $meta['uuid']));

        return response()->json(['deleted' => [$path]]);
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
