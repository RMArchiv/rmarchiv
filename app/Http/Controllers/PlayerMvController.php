<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 * (c) 2018 by Gabriel 'Ghabry' Kind
 */

namespace App\Http\Controllers;

use App\Models\GamesFile;
use App\Services\ArchiveFixity;
use App\Services\MvPlayerSession;
use App\Services\PlayerArchive;
use Illuminate\Http\Request;

class PlayerMvController extends Controller
{
    public function index(Request $request, $gamefileid)
    {
        $gamefile = GamesFile::findOrFail($gamefileid);
        $this->authorize('play', $gamefile);
        $game = $gamefile->game()->firstOrFail();
        abort_unless($request->isMethod('GET'), 405, '', ['Allow' => 'GET']);
        $normal = MvPlayerSession::runtimeReady();
        if (!$normal && !\App\Support\DevMvQaProbe::active($request->user(),$gamefile)) {
            return response()->view('playermv.unavailable', [
                'game' => $game, 'gamefileid' => $gamefileid,
            ], 503)->header('Cache-Control', 'private, no-store');
        }
        $index = MvPlayerSession::index($gamefile);
        // Session creation checks the entry point within the archive identity pin.
        $session = app(MvPlayerSession::class)->create($request->user(), $gamefile, $request->session()->getId(), $index);

        // Separate message correlation from both server-side launch credentials.
        $frameChannel = bin2hex(random_bytes(16));
        $url = parse_url(route('playermv.run', $gamefileid));
        $parentOrigin = $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
        $tracking = $normal && $this->trackingEnabled() && $request->query() === [];
        $frameHtml = view('playermv.runtime-shell', [
            'frameChannel' => $frameChannel, 'parentOrigin' => $parentOrigin,
            'playtimeTracking' => $tracking,
        ])->render();

        return response()->view('playermv.index', [
            'gamefileid' => $gamefileid,
            'game' => $game,
            'frameHtml' => $frameHtml,
            'frameChannel' => $frameChannel,
            'bridge' => $session['bridge'],
            'ticket' => $session['ticket'],
            'playtimeTracking' => $tracking,
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function trackingEnabled(): bool
    {
        return config('library.enabled')===true && config('playtime.enabled')===true
            && config('playtime.sessions_http_enabled')===true && config('playtime.mv_tracking_enabled')===true;
    }

    /** The trusted parent alone can request inert member bytes. No URL capability. */
    public function resource(Request $request, string $gamefileid)
    {
        \Debugbar::disable();
        abort_unless($request->query() === [] && $request->isJson()
            && strlen($request->getContent()) <= 16384, 404);
        [$file, $root, $snapshot] = app(MvPlayerSession::class)->authorizeResource($request, $gamefileid);
        $input = $request->json()->all();
        abort_unless(array_keys($input) === ['member'] && is_string($input['member']), 404);
        $member = $input['member'];
        app(PlayerArchive::class)->validateMember($member);
        $type = $member === 'index.html' ? 'text/html' : match (strtolower(pathinfo($member, PATHINFO_EXTENSION))) {
            'js' => 'application/javascript', 'css' => 'text/css', 'json' => 'application/json',
            'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
            'webp' => 'image/webp', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4',
            'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'woff' => 'font/woff',
            'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
            'rpgmvp', 'rpgmvo', 'rpgmvm', 'bin' => 'application/octet-stream',
            default => null,
        };
        abort_if($type === null, 404);
        $content = $this->read($file, $member, $root);
        // Never return bytes if the observed archive identity changed during the read.
        abort_unless(app(ArchiveFixity::class)->snapshotMatches($file,$snapshot),404);
        return response($content, 200, [
            'Content-Type' => 'application/octet-stream',
            'X-MV-Resource-Type' => $type,
            'Content-Disposition' => 'attachment',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    public function deliver($gamefileid, $filename)
    {
        $file = GamesFile::findOrFail($gamefileid);
        $this->authorize('play', $file);
        // The legacy endpoint remains a byte download; never an executable
        // script/HTML document on the authenticated application origin.
        return response($this->read($file, $filename), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    public function loadSaves(Request $request, string $gamefileid)
    {
        app(MvPlayerSession::class)->authorizeBridge($request, $gamefileid, readOnly:true);
        return app(SavegameController::class)->api_load($gamefileid);
    }

    public function saveSlot(Request $request, string $gamefileid, string $slot)
    {
        $generation=app(MvPlayerSession::class)->authorizeBridge($request, $gamefileid);
        abort_unless(ctype_digit($slot) && (int) $slot >= 1 && (int) $slot <= 99
            && \App\Services\SavegamePayload::validData($request->getContent()), 422);
        $data = json_decode($request->getContent(), true);
        abort_unless(is_array($data) && is_string($data['global'] ?? null)
            && is_string($data['save'] ?? null), 422);
        app(\App\Services\SavegameWrites::class)->store($request->user(),(int)$gamefileid,
            [(int)$slot=>$request->getContent()],$generation);
        return response('',200);
    }

    private function read(GamesFile $file, string $filename, ?string $root = null): string
    {
        $root ??= MvPlayerSession::index($file)->value;
        $reader = app(PlayerArchive::class);
        $reader->validateMember($filename);
        if ($filename === 'js/plugins/OrangeMouseData.js') {
            $path = public_path('mv/'.$filename);
            abort_unless(is_file($path) && !is_link($path) && realpath($path) === $path, 404);
            return file_get_contents($path);
        }
        return $reader->member($file->filename, $root.$filename);
    }
}
