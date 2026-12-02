<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\Game;
use App\Models\UserList;
use App\Models\User;
use App\Models\UserListItem;
use Illuminate\Http\Request;

class UserListController extends Controller
{
    public function create()
    {
        $this->authorize('create', UserList::class);
        return view('users.lists.create');
    }

    public function store(Request $request)
    {
        $this->authorize('create', UserList::class);
        $this->validate($request, [
            'title' => 'required|string|max:255',
            'desc'  => 'required|string|max:5000',
        ]);

        \DB::transaction(function () use ($request) {
            $list = UserList::create([
                'user_id'    => \Auth::id(),
                'title'      => $request->get('title'),
                'desc_md'    => $request->get('desc'),
                'desc_html'  => \Markdown::convert($request->get('desc')),
                'created_at' => Carbon::now(),
            ]);
            app(\App\Services\ContentAttachments::class)->bind($list, \Auth::user());
        });

        return \Redirect::back();
    }

    public function delete_game($listid, $itemid)
    {
        $list = UserList::findOrFail($listid);
        $this->authorize('update', $list);
        $list->listitems()->where('content_id', $itemid)->where('content_type', 'game')->delete();

        return \Redirect::back();
    }

    public function delete($listid)
    {
        $list = UserList::findOrFail($listid);
        $this->authorize('delete', $list);
        \DB::transaction(function () use ($list) {
            $list->listitems()->delete();
            $list->delete();
        });

        return \Redirect::back();
    }

    public function add_game($listid, $gameid)
    {
        $list = UserList::findOrFail($listid);
        $this->authorize('update', $list);
        $game = Game::visibleTo(\Auth::user())->findOrFail($gameid);
        $list->listitems()->firstOrCreate([
            'content_id' => $game->id, 'content_type' => 'game',
        ], ['user_id' => \Auth::id()]);

        return \Redirect::action('GameController@show', $game->id);
    }

    public function show($userid, $listid)
    {
        // Existing lists are public; the URL must identify the actual owner.
        $list = UserList::whereUserId($userid)->findOrFail($listid);
        $this->authorize('view', $list);
        $arr = $list->listitems()->where('content_type', 'game')->pluck('content_id')->toArray();
        $games = Game::visibleTo(\Auth::user())->whereKey($arr)->withCatalogRows()->get();

        return view('users.lists.show', [
            'list' => $list, 'games' => $games, 'orderby' => '', 'direction' => '',
        ]);
    }

    public function index($userid)
    {
        $owner = User::findOrFail($userid);
        $lists = UserList::query()
            ->where('user_id', '=', $owner->id)
            ->select([
                'id',
                'title',
                'user_id',
                'created_at',
            ])
            ->withCount(['listitems as count' => fn ($items) => $items->where('content_type', 'game')
                ->whereHas('game', fn ($game) => $game->visibleTo(\Auth::user()))])
            ->orderBy('title')
            ->get();

        return view('users.lists.index', [
            'lists' => $lists, 'owner' => $owner,
        ]);
    }
}
