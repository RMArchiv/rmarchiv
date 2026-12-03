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
        $user = User::with('roles')->withCount('boardposts')->orderBy('name')->orderBy('id')->paginate(25);

        return view('users.index', [
            'users' => $user,
        ]);
    }

    public function show($userid)
    {
        $user = User::with('roles')->findOrFail($userid);
        $viewer = \Auth::user();
        $lists = $user->userlists()->withCount(['listitems as visible_games_count' => fn ($items) => $items
            ->where('content_type', 'game')->whereHas('game', fn ($game) => $game->visibleTo($viewer))])->get();
        $obyxSummary = $user->userobyx()->join('obyx', 'obyx.id', '=', 'user_obyx.obyx_id')
            ->select('obyx.id', 'obyx.reason', 'obyx.value')
            ->selectRaw('COUNT(*) * obyx.value AS points')
            ->groupBy('obyx.id', 'obyx.reason', 'obyx.value')->orderBy('obyx.id')->get();
        $latestGames = $user->games()->visibleTo($viewer)->withCatalogRows()
            ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get();
        $latestDevelopers = $user->developers()->whereNull('deleted_at')->orderByDesc('created_at')->limit(8)->get();
        $latestShouts = $user->shoutbox()->with('user:id,name')->orderByDesc('created_at')->limit(5)->get();
        $latestPosts = $user->boardposts()->with(['user:id,name', 'cat', 'thread'])->orderByDesc('created_at')->limit(5)->get();

        // A public profile must never reveal comments on private events,
        // unpublished news or moderated/deleted targets.
        $comments = $user->comments()->where('deleted', 0)
            ->where(function ($query) {
                $query->where(function ($query) {
                    $query->where('content_type', 'game')->whereHas('game', fn ($game) => $game->catalogVisible());
                })->orWhere(function ($query) {
                    $query->where('content_type', 'news')->whereHas('news', fn ($news) => $news->where('approved', 1));
                })->orWhere(function ($query) {
                    $query->where('content_type', 'resource')->whereHas('resource');
                });
            })->with(['user', 'game', 'news'])->latest()->limit(5)->get();

        return view('users.show', [
            'user' => $user,
            'profileLists' => $lists,
            'obyxSummary' => $obyxSummary,
            'latestGames' => $latestGames,
            'latestDevelopers' => $latestDevelopers,
            'latestShouts' => $latestShouts,
            'latestPosts' => $latestPosts,
            'profileComments' => $comments,
        ]);
    }

    public function admin($userid)
    {
        $user = User::findOrFail($userid);
        $this->authorize('assign', $user);
        return view('users.admin', ['user' => $user, 'perms' => UserRole::query()
            ->when(!\Auth::user()->hasRole('owner'), fn ($query) => $query
                ->whereNotIn('name', ['admin', 'owner'])
                ->whereDoesntHave('permissions', fn ($permissions) => $permissions->where('name', 'admin-user')))
            ->orderBy('name')->get()]);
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
        $data = UserObyx::with('obyx', 'user:id,name')->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return view('users.activity.index', [
            'obyx' => $data,
        ]);
    }

    public function users_online()
    {
        $uo = UserOnline::with('user:id,name')->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return view('users.online', [
            'uo' => $uo,
        ]);
    }
}
