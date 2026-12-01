<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Models\Game;
use App\Models\TagRelation;
use Illuminate\Http\Request;

class TaggingController extends Controller
{
    public function index($orderby = 'tag', $direction = 'asc')
    {
        $tags = Tag::all()->sortBy('title');

        return view('tags.index', [
            'tags'      => $tags,
            'orderby'   => $orderby,
            'direction' => $direction,
        ]);
    }

    public function showGames($id, $orderby = 'title', $direction = 'asc')
    {
        $tag = Tag::whereId($id)->first();

        if ($orderby == 'developer.name') {
            $games = Game::Join('games_developer', 'games.id', '=', 'games_developer.game_id')
                ->Join('developer', 'games_developer.developer_id', '=', 'developer.id')
                ->Join('tag_relations', 'tag_relations.content_id', '=', 'games.id')
                ->Where('tag_relations.tag_id', '=', $id)
                ->where('tag_relations.content_type', '=', 'game')
                ->orderBy($orderby, $direction)
                ->select('games.*')
                ->paginate(25);
        } else {
            $games = Game::Join('tag_relations', 'tag_relations.content_id', '=', 'games.id')
                ->Where('tag_relations.tag_id', '=', $id)
                ->where('tag_relations.content_type', '=', 'game')
                ->orderBy($orderby, $direction)
                ->orderBy('title')
                ->orderBy('subtitle')
                ->select('games.*')
                ->paginate(25);
        }

        return view('tags.show', [
            'games'     => $games,
            'tag'       => $tag,
            'orderby'   => $orderby,
            'direction' => $direction,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'content_id' => 'required|integer|min:1',
            'content_type' => 'required|in:game,news,resource',
        ]);
        $this->authorize('create', Game::class);
        $type = $data['content_type'];
        $model = match ($type) {
            'game' => Game::class,
            'news' => \App\Models\News::class,
            'resource' => \App\Models\Resource::class,
        };
        $content = $model::findOrFail($data['content_id']);
        // Tags are public metadata. Never allow tags to be attached to a draft.
        abort_if($content instanceof \App\Models\News && (int) $content->approved !== 1, 404);
        $title = trim($data['title']);
        abort_if($title === '', 422);
        \DB::transaction(function () use ($title, $type, $content) {
            $tag = Tag::firstOrCreate(['title' => $title]);
            TagRelation::firstOrCreate([
                'tag_id' => $tag->id, 'content_id' => $content->id, 'content_type' => $type,
            ], ['user_id' => \Auth::id()]);
        });
        return match ($type) {
            'game' => redirect()->action('GameController@show', $content->id),
            'news' => redirect()->action('NewsController@show', $content->id),
            'resource' => redirect()->route('resources.show', [$content->type, $content->cat, $content->id]),
        };
    }

    public function delete_gametag($gameid, $tagid)
    {
        $this->authorize('update', Game::findOrFail($gameid));
        $relations = TagRelation::whereContentId($gameid)->where('content_type', 'game')->where('tag_id', $tagid);
        abort_unless($relations->exists(), 404);
        $relations->delete();

        return redirect()->action('GameController@edit', $gameid);
    }
}
