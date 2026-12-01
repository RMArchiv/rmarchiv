<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\StagedUpload;

class FineUploaderController extends Controller
{
    /**
     * FineUploader multipart contract used by the game and resource forms.
     * Those forms use single-part uploads. Legacy gameupload routes are separate.
     */
    public function endpoint(Request $request): JsonResponse
    {
        $this->authorize('create', \App\Models\Game::class);
        if ($request->route('id') !== null) {
            \App\Models\Game::findOrFail($request->route('id'));
        }
        $parts = $request->input('qqtotalparts', 1);
        if (!is_scalar($parts) || !in_array((string) $parts, ['1'], true)) {
            return response()->json(['success' => false, 'error' => 'Chunked uploads are not supported by this endpoint.'], 422);
        }

        $file = $request->file('qqfile');
        if (!$file instanceof \Illuminate\Http\UploadedFile || !$file->isValid() || $file->getSize() <= 0) {
            return response()->json(['success' => false, 'error' => 'No valid non-empty upload received.'], 422);
        }

        // Do not trust client UUIDs or use an original filename as a storage path.
        $extension = strtolower($file->getClientOriginalExtension());
        if (!preg_match('/\A[a-z0-9]{1,16}\z/D', $extension)) {
            return response()->json(['success' => false, 'error' => 'Invalid filename extension.'], 422);
        }

        $gameId = $request->route('id');
        if ($file->getSize() > ($gameId === null ? StagedUpload::MAX_RESOURCE_BYTES : StagedUpload::MAX_GAME_BYTES)) {
            return response()->json(['success' => false, 'error' => 'Upload exceeds the allowed size.'], 422);
        }
        if (!\App\Services\UploadContent::check($file->getRealPath(), $extension)) {
            return response()->json(['success' => false, 'error' => 'Unsupported or invalid file format.'], 422);
        }
        $uuid = app(StagedUpload::class)->stage($request, $file, $gameId === null ? null : (int) $gameId, $extension);

        return response()->json([
            'success' => true,
            'uuid' => $uuid,
            'uploadName' => 'file',
            'ext' => $extension,
        ]);
    }
}
