<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Events\Obyx;
use App\Models\Game;
use App\Models\GamesFile;
use Illuminate\Http\Request;
use App\Models\GamesFilesType;
use App\Helpers\DatabaseHelper;
use App\Models\UserDownloadLog;

/**
 *
 */
class GameFileController extends Controller
{
    /**
     * This is the Download Function with simple directlink prevention
     * @param Request $request <p>Its unneeded but used...</p>
     * @param $id id of gamefile
     * @param $ts <p>unix timestamp. if older then 30 minutes redirect to gamepage</p>
     * @return \Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse|void
     */
    public function download(Request $request, $id, $ts = 0)
    {
        $file = GamesFile::findOrFail($id);
        $this->authorize('download', $file);
        $game = $file->game;
        // Preserve the timestamp-based legacy link contract until P01-04.
        if (!ctype_digit((string) $ts) || (int) $ts > time() || time() - (int) $ts > 1800) {
            return \Redirect::action([GameController::class, 'show'], ['game' => $game->id]);
        }
        $path = app(\App\Services\ArchiveDownload::class)->availableGamePath($file->filename);
        $parts = [
            '{title}' => $game->title,
            '{subtitle}' => $game->subtitle,
            '{reltype}' => $file->gamefiletype?->title ?? '',
            '{relversion}' => $file->release_version,
            '{relyear}' => str_pad((string) $file->release_year, 2, '0', STR_PAD_LEFT),
            '{relmonth}' => str_pad((string) $file->release_month, 2, '0', STR_PAD_LEFT),
            '{relday}' => str_pad((string) $file->release_day, 2, '0', STR_PAD_LEFT),
            '{ext}' => $file->extension,
        ];
        $template = $request->user()?->settings?->download_template ?: '{title} - {subtitle} [{reltype}-{relversion}]-{relyear}-{relmonth}-{relday}.{ext}';
        $name = strtr($template, $parts);
        $name = preg_replace('/[\x00-\x1f\x7f\/\\\\%]/u', '_', $name) ?: $file->id.'.'.$file->extension;
        $response = response()->download($path, $name, ['Cache-Control' => 'private, no-store']);
        $response->setPrivate();
        if ($request->isMethod('get')) {
            \DB::transaction(function () use ($file, $request) {
                \DB::table('games_files')->where('id', $file->id)->increment('downloadcount');
                UserDownloadLog::insert([
                    'user_id' => $request->user()?->id ?? 0,
                    'gamefile_id' => $file->id,
                    'created_at' => Carbon::now(),
                ]);
            });
        }

        return $response;
    }

    public function downloadHash(Request $request, string $hash)
    {
        $allowed = \App\Models\PlayerFileGamefileRel::query()
            ->join('player_file_hashes', 'player_file_hashes.id', '=', 'player_file_gamefile_rel.file_hash_id')
            ->where('player_file_hashes.filehash', $hash)
            ->whereIn('gamefile_id', GamesFile::where('forbidden', 0)
                ->whereHas('game', fn ($query) => $query->visibleTo($request->user()))->select('id'))
            ->exists();
        abort_unless($allowed, 404);
        $path = app(\App\Services\ArchiveDownload::class)->path('games_hashed/'.substr($hash, 0, 2).'/'.$hash, 'games_hashed');

        return response()->download($path, $hash, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store'])->setPrivate();
    }

    /** Backup service: explicit machine identity, never arbitrary client paths. */
    public function download_wo_count(Request $request)
    {
        abort_unless(app()->environment('testing') || ($request->isSecure()
            && $request->getSchemeAndHttpHost()===rtrim(config('app.url'),'/')),403);
        $authorization=$request->headers->all('authorization');
        abort_unless(count($authorization)===1,403);
        return app(\App\Services\BackupTokens::class)->download(
            $authorization[0], function (\App\Models\User $actor) use ($request) {
                $request->validate(['id' => 'required|integer|min:1', 'filename' => 'prohibited']);
                abort_if($request->query()!==[] || array_diff(array_keys($request->all()),['id']),422);
                $file = GamesFile::findOrFail($request->input('id'));
                abort_if(\Gate::forUser($actor)->denies('backup', $file),403);
                $download = app(\App\Services\ArchiveDownload::class);
                $path = $download->path($file->filename, 'games');
                return $download->privateBackupAttachment($path, (int) $file->id);
            }
        );
    }

    /**
     * @param $id
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function create($id)
    {
        $this->authorize('update', Game::findOrFail($id));
        $gamefiles = GamesFile::with(['gamefiletype', 'language', 'user:id,name'])->withExists('playerIndex')->whereGameId($id)
            ->orderBy('release_year', 'desc')
            ->orderBy('release_month', 'desc')
            ->orderBy('release_day', 'desc')
            ->get();
        $game = Game::whereId($id)->first();
        $withdrawn = collect();
        $restorable = [];
        if (\Auth::user()?->hasPermission('admin-games') && !\Auth::user()->isBanned()) {
            $withdrawn = GamesFile::onlyTrashed()->whereGameId($id)->orderByDesc('deleted_at')->get();
            $lifecycle = app(\App\Services\ArchiveLifecycle::class);
            foreach ($withdrawn as $file) {
                $restorable[$file->id] = $lifecycle->available($file);
            }
        }
        $filetypes = GamesFilesType::get();

        return response()->view('games.gamefiles', [
            'checksums' => app(\App\Services\PublicArchiveChecksum::class)->forFiles($gamefiles, request()->user()),
            'gamefiles' => $gamefiles,
            'withdrawn' => $withdrawn,
            'restorable' => $restorable,
            'game'      => $game,
            'filetypes' => $filetypes,
            'languages' => \App\Models\Language::orderBy('name')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * @param Request $request
     * @param $id
     * @return \Illuminate\Http\RedirectResponse
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request, $id)
    {
        $this->authorize('update', Game::findOrFail($id));
        if (in_array($request->input('language'), [0, '0', ''], true)) {
            $request->merge(['language' => null]);
        }
        $this->validate($request, [
            'uuid'              => 'required',
            'version'           => 'required|string|max:255',
            'releasedate_day'   => 'required|integer|between:1,31',
            'releasedate_month' => 'required|integer|between:1,12',
            'releasedate_year'  => 'required|integer|between:1900,2100',
            'filetype'          => 'required|integer|exists:games_files_types,id',
            'language'          => 'nullable|integer|exists:languages,id',
            'notes'             => 'nullable|string|max:5000',
        ]);
        abort_unless(checkdate((int) $request->releasedate_month, (int) $request->releasedate_day, (int) $request->releasedate_year), 422);

        app(\App\Services\StagedUpload::class)->publish($request, (int) $id, fn ($upload) => \DB::table('games_files')->insert([
            'game_id'         => $id,
            'filesize'        => $upload['size'],
            'extension'       => $upload['extension'],
            'release_type'    => $request->get('filetype'),
            'release_version' => $request->get('version'),
            'release_day'     => $request->get('releasedate_day'),
            'release_month'   => $request->get('releasedate_month'),
            'release_year'    => $request->get('releasedate_year'),
            'language_id'     => $request->get('language'),
            'notes'           => $request->get('notes'),
            'user_id'         => \Auth::id(),
            'filename'        => $upload['filename'],
            'created_at'      => Carbon::now(),
        ]));

        event(new Obyx('gamefile-add', \Auth::id()));

        DatabaseHelper::setReleaseInfos($id);

        return redirect()->route('gamefiles.index', [$id]);
    }

    /**
     * @param $id
     * @param $fileid
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy($id, $fileid)
    {
        app(\App\Services\ArchiveLifecycle::class)->withdraw(\Auth::user(), (int) $id, (int) $fileid);

        return redirect()->route('gamefiles.index', [$id])->with('archive_status', __('app.archive_withdrawn_success'));
    }

    /**
     * @param $id
     * @param $gamefileid
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function edit($id, $gamefileid)
    {
        $gamefile = GamesFile::whereGameId($id)->findOrFail($gamefileid);
        $this->authorize('update', $gamefile);
        $filetypes = GamesFilesType::get();

        return view('games.gamefiles_edit', [
            'gamefile'  => $gamefile,
            'filetypes' => $filetypes,
            'languages' => \App\Models\Language::orderBy('name')->get(),
        ]);
    }

    /**
     * @param $gamefileid
     * @return \Illuminate\Http\RedirectResponse
     */
    public function restoreWithdrawn($id, $fileid)
    {
        app(\App\Services\ArchiveLifecycle::class)->restore(\Auth::user(), (int) $id, (int) $fileid);
        return redirect()->route('gamefiles.index', [$id])->with('archive_status', __('app.archive_restored_success'));
    }

    public function restore($gamefileid)
    {
        $gamefile = \DB::transaction(function () use ($gamefileid) {
            $file = GamesFile::lockForUpdate()->findOrFail($gamefileid);
            $this->authorize('moderate', $file);
            $file->forbidden = 0;
            $file->reason = '';
            if (!$file->save()) {
                throw new \RuntimeException('Archive moderation could not be persisted.');
            }
            return $file;
        });

        return redirect()->route('gamefiles.index', [$gamefile->game_id]);
    }

    /**
     * @param Request $request
     * @param $id
     * @param $gamefileid
     * @return \Illuminate\Http\RedirectResponse
     * @throws \Illuminate\Validation\ValidationException
     */
    public function update(Request $request, $id, $gamefileid)
    {
        $gamefile = GamesFile::whereGameId($id)->findOrFail($gamefileid);
        $this->authorize('update', $gamefile);
        if ($request->has('forbidden')) {
            $this->authorize('moderate', $gamefile);
            $this->validate($request, ['forbidden' => 'nullable|string|max:1000']);
        }
        if (in_array($request->input('language'), [0, '0', ''], true)) {
            $request->merge(['language' => null]);
        }
        $this->validate($request, [
            'uuid'              => 'nullable|uuid',
            'version'           => 'required|string|max:255',
            'releasedate_day'   => 'required|integer|between:1,31',
            'releasedate_month' => 'required|integer|between:1,12',
            'releasedate_year'  => 'required|integer|between:1900,2100',
            'filetype'          => 'required|integer|exists:games_files_types,id',
            'language'          => 'nullable|integer|exists:languages,id',
            'notes'             => 'nullable|string|max:5000',
        ]);
        abort_unless(checkdate((int) $request->releasedate_month, (int) $request->releasedate_day, (int) $request->releasedate_year), 422);

        $gamefile->release_version = $request->get('version');
        $gamefile->release_day = $request->get('releasedate_day');
        $gamefile->release_month = $request->get('releasedate_month');
        $gamefile->release_year = $request->get('releasedate_year');
        $gamefile->release_type = $request->get('filetype');
        $gamefile->language_id = $request->get('language');
        $gamefile->notes = $request->get('notes');

        if ($request->has('forbidden')) {
            $reason = $request->input('forbidden', '');
            $gamefile->forbidden = $reason !== null && $reason !== '' ? 1 : 0;
            $gamefile->reason = $reason ?? '';
        }

        if ($request->filled('uuid')) {
            // Keep the previous archive file and commit the replacement relation
            // before consuming the private staged upload.
            app(\App\Services\StagedUpload::class)->publish($request, (int) $id, function ($upload) use ($gamefile, $id, $request) {
                \App\Models\Game::lockForUpdate()->findOrFail($id);
                $active = GamesFile::whereGameId($id)->lockForUpdate()->findOrFail($gamefile->id);
                $this->authorize('update', $active);
                if ($request->has('forbidden')) $this->authorize('moderate',$active);
                app(\App\Services\LostGameFileGuard::class)->beforeLoss($request->user(),$active);
                $active->forceFill($gamefile->getDirty());
                $active->filesize = $upload['size'];
                $active->extension = $upload['extension'];
                $active->filename = $upload['filename'];
                if (!$active->save()) {
                    throw new \RuntimeException('Archive replacement could not be persisted.');
                }
                // The old generated index belongs to the previous bytes. Keep
                // original and hashed files, revoke stale derived associations.
                \DB::table('player_indexjson')->where('gamefile_id', $active->id)->delete();
                \DB::table('player_file_gamefile_rel')->where('gamefile_id', $active->id)->delete();
                return true;
            });
        } else {
            \DB::transaction(function () use ($gamefile, $id, $request) {
                \App\Models\Game::lockForUpdate()->findOrFail($id);
                $active = GamesFile::whereGameId($id)->lockForUpdate()->findOrFail($gamefile->id);
                $this->authorize('update', $active);
                if ($request->has('forbidden')) {
                    $this->authorize('moderate',$active);
                    if ($gamefile->isDirty('forbidden') && (int)$gamefile->forbidden !== 0) {
                        app(\App\Services\LostGameFileGuard::class)->beforeLoss($request->user(),$active);
                    }
                }
                $active->forceFill($gamefile->getDirty());
                if (!$active->save()) {
                    throw new \RuntimeException('Archive metadata could not be persisted.');
                }
            });
        }

        DatabaseHelper::setReleaseInfos($id);

        return redirect()->route('gamefiles.index', [$id]);
    }
}
