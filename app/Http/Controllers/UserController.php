<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserObyx;
use App\Models\UserRole;
use App\Models\UserOnline;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index()
    {
        $user = User::orderBy('name')->paginate(25);

        $obyxmax = \DB::table('user_obyx as uo')
            ->leftJoin('obyx as o', 'o.id', '=', 'uo.obyx_id')
            ->selectRaw('SUM(o.value) as value')
            ->groupBy('uo.user_id')
            ->orderByRaw('SUM(o.value) DESC')
            ->first();

        return view('users.index', [
            'users'   => $user,
            'obyxmax' => $obyxmax,
        ]);
    }

    public function show($userid)
    {
        $user = User::findOrFail($userid);

        $data = UserObyx::with('obyx', 'user')->orderBy('created_at', 'desc')->where('user_id', '=', $userid)->take(10)->get();

        // A public profile must never reveal comments on private events,
        // unpublished news or moderated/deleted targets.
        $comments = $user->comments()->where('deleted', 0)
            ->where(function ($query) {
                $query->where(function ($query) {
                    $query->where('content_type', 'game')->whereHas('game', fn ($game) => $game->where('is_banned', 0)->where('nsfw', 0));
                })->orWhere(function ($query) {
                    $query->where('content_type', 'news')->whereHas('news', fn ($news) => $news->where('approved', 1));
                })->orWhere(function ($query) {
                    $query->where('content_type', 'resource')->whereHas('resource');
                });
            })->with(['user', 'game', 'news'])->latest()->limit(5)->get();

        return view('users.show', [
            'user' => $user,
            'obyx' => $data,
            'profileComments' => $comments,
        ]);
    }

    public function admin($userid)
    {
        $user = User::findOrFail($userid);
        $this->authorize('assign', $user);
        return view('users.admin', ['user' => $user, 'perms' => UserRole::all()]);
    }

    public function admin_store(Request $request, $userid)
    {
        $user = User::findOrFail($userid);
        $this->authorize('assign', $user);
        $data = $request->validate(['perm' => 'required|integer|exists:user_roles,id']);
        $role = UserRole::findOrFail($data['perm']);
        abort_if(!\Auth::user()->hasRole('owner') && (in_array($role->name, ['admin', 'owner'], true)
            || $role->permissions()->where('name', 'admin-user')->exists()), 403);
        \DB::transaction(fn () => $user->syncRoles([$role->id]));
        return redirect()->action('UserController@admin', [$userid]);
    }

    public function activity_index()
    {
        $data = UserObyx::with('obyx', 'user')->orderBy('created_at', 'desc')->paginate(25);

        return view('users.activity.index', [
            'obyx' => $data,
        ]);
    }

    public function users_online()
    {
        $uo = UserOnline::orderBy('created_at', 'desc')->get();

        return view('users.online', [
            'uo' => $uo,
        ]);
    }
}
