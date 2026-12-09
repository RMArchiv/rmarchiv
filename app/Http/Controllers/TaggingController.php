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
        $visible = fn ($query) => $query->where('content_type', 'game')
            ->whereIn('content_id', Game::catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user()))->select('games.id'));
        $tags = Tag::where('title', '!=', '')->whereHas('tag_relations', $visible)
            ->withCount(['tag_relations' => $visible])->orderBy('title')->orderBy('id')->paginate(60);

        return view('tags.index', [
            'tags'      => $tags,
            'orderby'   => $orderby,
            'direction' => $direction,
        ]);
    }

    public function showGames($id, $orderby = 'title', $direction = 'asc')
    {
        $tag = \App\Support\TagVisibility::metadata(\Auth::user())->findOrFail($id);
        [$orderby, $direction] = \App\Support\GameListOrder::normalize($orderby, $direction);
        $games = Game::withCatalogRows()
            ->catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user()))
            ->whereHas('tags', fn ($query) => $query->where('tag_id', $id));
        $games = \App\Support\GameListOrder::apply($games, $orderby, $direction)->paginate(25);

        return response()->view('tags.show', [
            'games'     => $games,
            'tag'       => $tag,
            'orderby'   => $orderby,
            'direction' => $direction,
        ])->header('Cache-Control', 'private, no-store');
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
        if ($content instanceof Game) {
            // Same collaborative editing boundary as removing a game tag.
            abort_if($content->internal_qa && !\App\Support\GameVisibility::allowsInternalQa($request->user()), 404);
            $this->authorize('update', $content);
        }
        // Never allow tags to be attached to a draft.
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
