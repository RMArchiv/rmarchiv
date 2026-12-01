<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class StagedUpload
{
    private function scope(?int $gameId): string
    {
        return $gameId === null ? 'resources' : 'games/'.$gameId;
    }

    private function directory(Request $request, ?int $gameId, string $uuid): string
    {
        return $request->user()->id.'/'.$this->scope($gameId).'/'.$uuid;
    }

    public function stage(Request $request, UploadedFile $file, ?int $gameId, string $extension): string
    {
        $uuid = (string) Str::uuid();
        $path = $file->storeAs($this->directory($request, $gameId, $uuid), 'file.'.$extension, 'staged_uploads');
        abort_if($path === false, 500);

        return $uuid;
    }

    /** Only the original uploader, scope and extension can consume this UUID. */
    public function publish(Request $request, ?int $gameId): array
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'ext' => 'required|regex:/\A[a-z0-9]{1,16}\z/',
        ]);
        $uuid = $request->input('uuid');
        $extension = $request->input('ext');
        $staging = Storage::disk('staged_uploads');
        $relative = $this->directory($request, $gameId, $uuid).'/file.'.$extension;
        abort_unless($staging->exists($relative), 404);

        $source = $staging->path($relative);
        $root = realpath($staging->path(''));
        $resolved = realpath($source);
        abort_unless($root !== false && $resolved !== false
            && $resolved === $root.DIRECTORY_SEPARATOR.$relative
            && !is_link($source) && is_file($resolved), 404);

        $disk = Storage::disk('local');
        $folder = $gameId === null ? 'resources' : 'games';
        $destination = $folder.'/'.$uuid.'.'.$extension;
        $size = $staging->size($relative);
        $disk->makeDirectory($folder);

        // Both local disks live on the same filesystem. A hard link publishes
        // the complete file without overwriting an existing UUID, even on retry.
        $target = $disk->path($destination);
        $storageRoot = realpath($disk->path(''));
        abort_unless($storageRoot !== false && realpath($disk->path($folder)) === $storageRoot.DIRECTORY_SEPARATOR.$folder, 500);
        abort_if(file_exists($target) || is_link($target), 409);
        abort_unless(@link($resolved, $target), 409);
        if (!$disk->setVisibility($destination, 'public') || !@unlink($source)) {
            @unlink($target);
            $staging->setVisibility($relative, 'private');
            abort(500);
        }

        return ['filename' => $destination, 'size' => $size, 'extension' => $extension];
    }
}
