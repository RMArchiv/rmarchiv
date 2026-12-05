<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 * (c) 2018 by Gabriel 'Ghabry' Kind
 */

namespace App\Http\Controllers;

use App\Models\GamesFile;
use App\Models\PlayerIndexjson;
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
        if (!config('player.mv_runtime_enabled') || config('session.driver') !== 'database') {
            return response()->view('playermv.unavailable', [
                'game' => $game, 'gamefileid' => $gamefileid,
            ], 503)->header('Cache-Control', 'private, no-store');
        }
        $index = PlayerIndexjson::whereGamefileId($gamefileid)->firstOrFail();
        // Confirm the entry point exists before issuing a capability.
        app(PlayerArchive::class)->member($gamefile->filename, $index->value.'index.html');
        $session = app(MvPlayerSession::class)->create($request->user(), $gamefile, $request->session()->getId());

        return response()->view('playermv.index', [
            'gamefileid' => $gamefileid,
            'game' => $game,
            'frameUrl' => route('playermv.runtime', [$gamefileid, $session['ticket'], 'index.html']),
            'bridge' => $session['bridge'],
            'ticket' => $session['ticket'],
            'playtimeTracking' => $this->trackingEnabled() && $request->query()===[],
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function trackingEnabled(): bool
    {
        return config('library.enabled')===true && config('playtime.enabled')===true
            && config('playtime.sessions_http_enabled')===true && config('playtime.mv_tracking_enabled')===true;
    }

    public function runtime(Request $request, string $gamefileid, string $ticket, string $filename)
    {
        \Debugbar::disable();
        [$file, $bridge] = app(MvPlayerSession::class)->resolve($ticket, $gamefileid);
        $content = $this->read($file, $filename);
        $prefix = route('playermv.runtime', [$gamefileid, $ticket, 'index.html']);
        $prefix = substr($prefix, 0, -strlen('index.html'));
        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Access-Control-Allow-Origin' => '*',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), serial=(), clipboard-read=(), clipboard-write=()',
            'Content-Security-Policy' => "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline' 'unsafe-eval' {$prefix}; connect-src {$prefix}; img-src {$prefix} data: blob:; media-src {$prefix} data: blob:; font-src {$prefix} data:; style-src 'unsafe-inline' {$prefix}; object-src 'none'; base-uri 'none'; form-action 'none'; frame-src 'none'; worker-src 'none'; frame-ancestors 'self'",
        ];
        if ($filename === 'index.html') {
            $url = parse_url($prefix);
            $parentOrigin = $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
            $hook = view('playermv.runtime-hook', ['bridge' => $bridge, 'parentOrigin' => $parentOrigin, 'playtimeTracking' => $this->trackingEnabled()])->render();
            return response($content.$hook, 200, $headers + ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        $mime = match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'js' => 'application/javascript', 'css' => 'text/css', 'json' => 'application/json',
            'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
            'webp' => 'image/webp', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4',
            'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'woff' => 'font/woff',
            'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
            default => 'application/octet-stream',
        };
        if ($mime === 'application/octet-stream') {
            $headers['Content-Disposition'] = 'attachment';
        }
        return response($content, 200, $headers + ['Content-Type' => $mime]);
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
        app(MvPlayerSession::class)->authorizeBridge($request, $gamefileid);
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

    private function read(GamesFile $file, string $filename): string
    {
        $index = PlayerIndexjson::whereGamefileId($file->id)->firstOrFail();
        $reader = app(PlayerArchive::class);
        $reader->validateMember($filename);
        if ($filename === 'js/plugins/OrangeMouseData.js') {
            $path = public_path('mv/'.$filename);
            abort_unless(is_file($path) && !is_link($path) && realpath($path) === $path, 404);
            return file_get_contents($path);
        }
        return $reader->member($file->filename, $index->value.$filename);
    }
}
