<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Developer;
use App\Models\Game;
use App\Support\TagVisibility;
use App\Models\User;

class AutocompleteController extends Controller
{
    public function search($term)
    {
        $games = \App\Support\ArchiveSearch::gameSuggestions($term, \Auth::user(), legacy: true);
        return response()->json($games->map(fn ($game) => [
            'id' => $game->id, 'title' => $game->title,
            'value' => view('_partials.inline_gamebox', ['game'=>$game])->render(),
        ])->values())->header('Cache-Control','private, no-store');
    }

    public function searchNew($term = '')
    {
        $term = \App\Support\GameSearch::requestTerm($term);
        if (request()->query->has('category')) {
            $mode = request()->query('category');
            abort_unless(is_string($mode), 422);
            return response()->json(\App\Support\ArchiveSearch::suggestions($mode, $term, \Auth::user()))
                ->header('Cache-Control', 'private, no-store');
        }
        $games = \App\Support\ArchiveSearch::gameSuggestions($term, \Auth::user(), legacy: true);
        $result = $games->map(function ($g) {
            $file = $g->gamefiles->first(fn ($file) => !$file->trashed() && (int) $file->forbidden === 0);
            return [
                'link' => url('games', $g->id),
                'comments' => $g->comments,
                'gameTypeShort' => $file?->gamefiletype?->short,
                'gameType' => $file?->gamefiletype?->title,
                'maker' => $g->maker?->title,
                'makerShort' => $g->maker?->short,
                'languageIconURLSegment' => strtoupper($g->language?->short ?? ''),
                'language' => $g->language?->name,
                'urlGame' => action('GameController@show', $g->id),
                'makerLink' => $g->maker ? route('maker.show', $g->maker->id) : null,
                'id' => $g->id,
                'subtitle' => $g->subtitle,
                'title' => $g->title,
                'description' => \Illuminate\Support\Str::limit($g->desc_md ?? '', 320),
                'developers' => $g->catalogDevelopers->pluck('name')->unique()->implode(', '),
                'release' => $g->catalogReleaseDate(),
                'votesUp' => $g->voteup ?? 0,
                'votesDown' => $g->votedown ?? 0,
                'tags' => $g->tags,
                'hasCdc' => $g->cdcs->isNotEmpty(),
                'screenshot' => route('screenshot.show', [$g->id, 1]),
                'value' => '',
                'average' => number_format((float) $g->avg, 2),
                'translation' => [
                    'titleScreenAlt' => trans('app.titlescreen'),
                    'coupdecoeur' => trans('app.coupdecoeur'),
                    'released' => trans('app.release_date'),
                    'created' => trans('app.addition_date'),
                    'rate_up' => trans('app.rate_up'),
                    'rate_neut' => trans('app.rate_neut'),
                    'rate_down' => trans('app.rate_down'),
                ],
            ];
        });
        return response()->json($result->values())->header('Cache-Control','private, no-store');
    }

    public function developer($term)
    {
        $result = [];

        $devs = Developer::visibleTo(\Auth::user())
            ->when(!\App\Support\DeveloperVisibility::allowsInternalQaAssignment(\Auth::user()), fn ($query) => $query->where('internal_qa', 0))
            ->where('name', 'like', '%'.$term.'%')->get();

        foreach ($devs as $dev) {
            $result[] = ['id' => $dev->id, 'value' => $dev->name];
        }

        return \Response::json($result);
    }

    public function game($term)
    {
        $result = [];

        $games = Game::catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user()))
            ->select([
                'id',
                'title',
                'subtitle',
            ])
            ->where(fn ($query) => $query->where('title', 'like', '%'.$term.'%')
                ->orWhere('subtitle', 'like', '%'.$term.'%'))
            ->get();

        foreach ($games as $g) {
            if (is_null($g->subtitle) || $g->subtitle == '') {
                $result[] = ['id' => $g->id, 'value' => $g->title];
            } else {
                $result[] = ['id' => $g->id, 'value' => $g->title.' -=- '.$g->subtitle];
            }
        }

        return \Response::json($result);
    }

    public function faqcat($term)
    {
        $result = [];

        //$devs = Developer::whereName($term)->get();
        $devs = \DB::table('faq')
            ->select(['id', 'cat'])
            ->where('faq.cat', 'like', '%'.$term.'%')
            ->groupBy('faq.cat')
            ->get();

        foreach ($devs as $dev) {
            $result[] = ['id' => $dev->id, 'value' => $dev->cat];
        }

        return \Response::json($result);
    }

    public function awardpage($term)
    {
        $result = [];
        $aw = \DB::table('award_pages')->get();

        foreach ($aw as $item) {
            $result[] = [
                'id'    => $item->id,
                'value' => $item->title,
            ];
        }

        return \Response::json($result);
    }

    public function awardcat($term)
    {
        $result = [];
        $aw = \DB::table('award_cats')->get();

        foreach ($aw as $item) {
            $result[] = [
                'id'    => $item->id,
                'value' => $item->title,
            ];
        }

        return \Response::json($result);
    }

    public function awardsubcat($term)
    {
        $result = [];
        $aw = \DB::table('award_subcats')->get();

        foreach ($aw as $item) {
            $result[] = [
                'id'    => $item->id,
                'value' => $item->title,
            ];
        }

        return \Response::json($result);
    }

    public function user($term)
    {
        $result = [];
        $users = User::where('name', 'like', '%'.$term.'%')->get();

        foreach ($users as $user) {
            $result[] = [
                'id'    => $user->id,
                'value' => $user->name,
            ];
        }

        return \Response::json($result);
    }

    public function tag($term)
    {
        $result = [];
        $tags = TagVisibility::metadata(\Auth::user())
            ->where('title', 'like', '%'.$term.'%')->orderBy('title')->orderBy('id')->get();

        foreach ($tags as $tag) {
            $result[] = [
                'id'    => $tag->id,
                'value' => $tag->title,
            ];
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
