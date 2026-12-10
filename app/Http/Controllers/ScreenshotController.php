<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Events\Obyx;
use App\Models\Game;
use App\Models\Screenshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

class ScreenshotController extends Controller
{
    private const MAX_SCREENSHOT_COUNT = 16;

    public function show($gameid, $screenid, $full = null)
    {
        // Gallery originals must be real images, not successful placeholders.
        // Historical show and preview URLs retain their fallback contract.
        $strict = request()->query('strict') === '1';
        abort_if($strict && !$full, 404);
        $raster = $this->visibleRaster($gameid, $screenid, $strict);
        try {
            $image = Image::read($raster);
            return $this->imageResponse(
                $full ? (string) $image->toPng() : (string) $image->toJpeg(quality: 80),
                $full ? 'image/png' : 'image/jpeg'
            );
        } catch (\Intervention\Image\Exceptions\DecoderException) {
            abort(404);
        }
    }

    /** Fixed-size previews and original dimensions share one guarded read path. */
    public function preview($gameid, $screenid, $size)
    {
        abort_unless(in_array((string) $size, ['240', '480', '960'], true), 404);
        $raster = $this->visibleRaster($gameid, $screenid);
        try {
            $image = Image::read($raster)->scaleDown(width: (int) $size, height: (int) $size);
            return $this->imageResponse((string) $image->toJpeg(quality: 80), 'image/jpeg');
        } catch (\Intervention\Image\Exceptions\DecoderException) {
            abort(404);
        }
    }

    private function visibleRaster($gameid, $screenid, bool $strict = false): \GdImage
    {
        abort_unless(ctype_digit((string) $screenid) && (int) $screenid >= 1
            && (int) $screenid <= self::MAX_SCREENSHOT_COUNT, 404);
        Game::visibleTo(\Auth::user())->findOrFail($gameid);
        $screenshot = Screenshot::whereGameId($gameid)->where('screenshot_id', $screenid)->orderBy('id')->first();
        $path = $screenshot
            ? app(\App\Services\ArchiveDownload::class)->pathOrMissing($screenshot->filename, 'screenshots')
            : null;
        abort_if($strict && $path === null, 404);
        $path ??= public_path('assets/no_image.png');
        $info = @getimagesize($path);
        abort_unless(is_array($info) && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            && $info[0] > 0 && $info[1] > 0 && $info[0] <= 4096 && $info[1] <= 4096
            && $info[0] * $info[1] <= 4_000_000 && filesize($path) <= 20 * 1024 * 1024, 404);
        // Only a bounded single raster, never raw archive bytes or a public cache.
        $raster = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        abort_unless($raster instanceof \GdImage, 404);
        return $raster;
    }

    private function imageResponse(string $bytes, string $type)
    {
        return response($bytes, 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    public function create($gameid, $screenid)
    {
        if (\Auth::check()) {
            abort_unless(\Auth::user()->hasPermission('create-game-screenshots') && !\Auth::user()->isBanned(), 403);
            $target = Game::findOrFail($gameid);
            abort_if($target->internal_qa && !\App\Support\GameVisibility::allowsInternalQa(\Auth::user()), 404);
            abort_if(!ctype_digit((string) $screenid) || (int) $screenid < 1 || (int) $screenid > self::MAX_SCREENSHOT_COUNT, 404);

            $game = Game::findOrFail($gameid);
            $occupiedSlots = Screenshot::whereGameId($gameid)->pluck('screenshot_id')->map(fn ($slot) => (int) $slot)->unique()->values()->all();

            return view('screenshots.create', [
                'gameid'   => $gameid,
                'screenid' => (int) $screenid,
                'game'     => $game,
                'occupiedSlots' => $occupiedSlots,
                'maxSlots' => self::MAX_SCREENSHOT_COUNT,
                'previewAllowed' => Game::visibleTo(\Auth::user())->whereKey($gameid)->exists(),
            ]);
        } else {
            return redirect()->back();
        }
    }

    public function upload(Request $request, $gameid, $screenid)
    {
        if (\Auth::check()) {
            abort_unless(\Auth::user()->hasPermission('create-game-screenshots') && !\Auth::user()->isBanned(), 403);
            $target = Game::findOrFail($gameid);
            abort_if($target->internal_qa && !\App\Support\GameVisibility::allowsInternalQa(\Auth::user()), 404);
            abort_if(!ctype_digit((string) $screenid) || (int) $screenid < 1 || (int) $screenid > self::MAX_SCREENSHOT_COUNT, 404);

            $this->validate($request, [
                'file' => 'required|image|mimes:png|max:2048',
            ]);

            $file = $request->file('file');
            abort_unless(\App\Services\UploadContent::image($file->getRealPath(), strtolower($file->getClientOriginalExtension())), 422);
            $imageName = Storage::putFile('screenshots', $file);
            abort_unless(is_string($imageName), 503);

            try {
                $created = \DB::transaction(function () use ($gameid, $screenid, $imageName) {
                    // Serialize replacements of a slot, including its initial insert.
                    abort_unless(\DB::table('games')->where('id', $gameid)->lockForUpdate()->first(), 404);
                    $scr = Screenshot::whereGameId($gameid)->where('screenshot_id', $screenid)
                        ->orderBy('id')->lockForUpdate()->first() ?? new Screenshot();
                    $created = !$scr->exists;
                    $scr->game_id = $gameid;
                    $scr->user_id = \Auth::id();
                    $scr->screenshot_id = $screenid;
                    $scr->filename = $imageName;
                    if (!$scr->save()) {
                        throw new \RuntimeException('Screenshot could not be persisted.');
                    }
                    return $created;
                });
            } catch (\Throwable $e) {
                // Preserve both files if the commit outcome cannot be established.
                try {
                    if (!\DB::table('screenshots')->where('filename', $imageName)->exists()) {
                        Storage::delete($imageName);
                    }
                } catch (\Throwable) {
                    report(new \RuntimeException('Screenshot upload outcome requires review.'));
                }
                throw $e;
            }

            if ($created) {
                event(new Obyx('screenshot-add', \Auth::id()));
            }

            return redirect()->route('screenshot.upload.success', $gameid);
        } else {
            return redirect()->back();
        }
    }
}
