<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Events\Obyx;
use App\Models\Logo;
use App\Models\LogoVote;
use App\Support\HeaderLogo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image;

class LogoController extends Controller
{
    public function vote_get()
    {
        $logos = [];

        if (\Auth::check()) {
            $logos = \DB::table('logos')
                ->whereNull('logos.deleted_at')
                ->leftJoin('users', 'logos.user_id', '=', 'users.id')
                ->select(['logos.id', 'logos.filename', 'logos.title', 'users.name', 'logos.user_id'])
                ->whereNotExists(function ($query) {
                    $query->select(\DB::raw(1))
                        ->from('logo_votes')
                        ->whereRaw('logo_votes.logo_id = logos.id')
                        ->where('logo_votes.user_id', \Auth::id())->whereNull('logo_votes.deleted_at');
                })
                ->inRandomOrder()
                ->first();
        }

        return view('logo.index', ['logos' => $logos]);
    }

    public function vote_add($id, Request $request)
    {
        $data = $request->validate(['value' => 'required|in:0,1']);
        $created = \DB::transaction(function () use ($id, $data) {
            $logo = Logo::lockForUpdate()->findOrFail($id);
            if (LogoVote::whereLogoId($id)->where('user_id', \Auth::id())->whereNull('deleted_at')->exists()) {
                return false;
            }
            LogoVote::create(['logo_id' => $logo->id, 'user_id' => \Auth::id(),
                'up' => (int) $data['value'], 'down' => 1 - (int) $data['value']]);
            return true;
        });
        if ($created) {
            HeaderLogo::invalidate();
            event(new Obyx('logo-vote', \Auth::id()));
        }

        return \Redirect::back();
    }

    public function admin(){
        $logos = Logo::query()
            ->withSum('activeVotes as votes_up', 'up')
            ->withSum('activeVotes as votes_down', 'down')
            ->orderByDesc('id')->paginate(24);

        return view('logo.admin', [
                'logos' => $logos,
            ]);
    }

    public function delete($id){
        $logo = Logo::findOrFail($id);
        $logo->delete();
        HeaderLogo::invalidate();

        return Redirect::action('LogoController@admin');
    }

    public function show_logo($id){
        $s = Logo::findOrFail($id);

        $filename = str_replace('logo/', 'logos/', $s->filename);

        if(Storage::exists($filename)) {
            $img = Image::read(Storage::path($filename));

            $response = response()->image($img, Format::PNG);
            $response->header('Content-Type', 'image/png');
            $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0');

            $response->header('Content-Type', 'image/png');

            $response->setPublic();
        }
        else {
            return response("logo not found", 404);
        }
        return $response;
    }
}
