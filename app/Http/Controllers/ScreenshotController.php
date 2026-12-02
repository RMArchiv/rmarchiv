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
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image;

class ScreenshotController extends Controller
{
    private const MAX_SCREENSHOT_COUNT = 16;

    public function show($gameid, $screenid, $full = null)
    {
        Game::visibleTo(\Auth::user())->findOrFail($gameid);
        $s = Screenshot::whereGameId($gameid)->where('screenshot_id', $screenid)
            ->first();

        //Prüfen ob Screenshots vorhanden sind
        if (!$s) {//Es sind keine Screenshots vorhanden
            $img = Image::read(public_path().'/assets/no_image.png');

            $response = response()->image($img, Format::PNG);
            $response->header('Content-Type', 'image/png');
            $response->header('Cache-Control', 'private, no-store');

            return $response;

        } else {//Es sind Screenshots vorhanden
            $cachePath = implode("/",array("cache",explode("screenshots/", $s->filename)[1]));
            if(!Storage::exists("cache")){
                Storage::makeDirectory("cache");
            }
            if (! $full) {
                if(\Storage::exists($cachePath)) {
                    $img = Image::read(\Storage::get($cachePath));
                    if($img) {
                        return response()->image($img, Format::JPEG)->header('Cache-Control', 'private, no-store');
                    }
                    return response($img, 200, ['Content-Type'=> 'image/jpeg', 'Cache-Control' => 'private, no-store']);
                }
                else {
                    $result = Image::read(\Storage::get( $s->filename))->toJpeg(quality:80);
                    $result->save(Storage::path($cachePath));
                    $img = $result;
                    return response($img, 200, ['Content-Type'=> 'image/jpeg', 'Cache-Control' => 'private, no-store']);
                }
            } else {
                $response = $response = response()->image(Image::read(\Storage::get( $s->filename)), Format::PNG);
                $response->header('Content-Type', 'image/png');
                $response->header('Cache-Control', 'private, no-store');
                return $response;
            }

        }
    }

    /** Fixed-size previews; the original and legacy screenshot URLs stay unchanged. */
    public function preview($gameid, $screenid, $size)
    {
        abort_unless(in_array((string) $size, ['240', '480', '960'], true)
            && ctype_digit((string) $screenid) && (int) $screenid >= 1 && (int) $screenid <= self::MAX_SCREENSHOT_COUNT, 404);
        Game::visibleTo(\Auth::user())->findOrFail($gameid);
        $screenshot = Screenshot::whereGameId($gameid)->where('screenshot_id', $screenid)->first();
        $path = $screenshot
            ? app(\App\Services\ArchiveDownload::class)->pathOrMissing($screenshot->filename, 'screenshots')
            : null;
        $path ??= public_path('assets/no_image.png');
        $info = @getimagesize($path);
        abort_unless(is_array($info) && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            && $info[0] > 0 && $info[1] > 0 && $info[0] <= 4096 && $info[1] <= 4096
            && $info[0] * $info[1] <= 4_000_000 && filesize($path) <= 20 * 1024 * 1024, 404);
        // No public derivative files or cache bypass: visibility is checked on every request.
        // A single GD raster also bounds decoding of legacy animated images.
        $raster = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        abort_unless($raster instanceof \GdImage, 404);
        try {
            $image = Image::read($raster)->scaleDown(width: (int) $size, height: (int) $size);
            return response((string) $image->toJpeg(quality: 80), 200, [
                'Content-Type' => 'image/jpeg',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "sandbox; default-src 'none'",
            ]);
        } catch (\Intervention\Image\Exceptions\DecoderException) {
            abort(404);
        }
    }

    public function create($gameid, $screenid)
    {
        if (\Auth::check()) {
            abort_unless(\Auth::user()->hasPermission('create-game-screenshots') && !\Auth::user()->isBanned(), 403);
            Game::findOrFail($gameid);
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
            Game::findOrFail($gameid);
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
