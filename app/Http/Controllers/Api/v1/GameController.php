<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v1;

use Carbon\Carbon;
use App\Models\Game;
use Dingo\Api\Routing\Helpers;
use App\Http\Controllers\Controller;

class GameController extends Controller
{
    use Helpers;

    public function index()
    {
        $games = Game::catalogVisible()->with(['catalogDevelopers' => fn ($query) => $query->visibleTo(request()->user())])->select([
            'id',
            'title',
            'subtitle',
            ])->get();

        return $games->map(fn (Game $game) => [
            'id' => $game->id,
            'title' => $game->title,
            'subtitle' => $game->subtitle,
            'developers' => $game->catalogDevelopers->mapWithKeys(fn ($developer) => [$developer->id => $developer->name]),
        ]);
    }

    public function show($id)
    {
        //Lade Spielinformationen
        $game = Game::catalogVisible()->whereId($id)->first();
        if (!$game) {
            return response()->json(['message' => 'Game not found.'], 404);
        }

        //Fülle Array
        $array = [
            'type'      => 'RpgGame',
            'version'   => 'rmapi_v1',
            'data_date' => Carbon::now()->toDateTimeString(),
            'game'      => [
                'id'               => $game->id,
                'title'            => $game->title,
                'subtitle'         => $game->subtitle,
                'release_date'     => $game->release_date,
                'description_md'   => $game->desc_md,
                'description_html' => \App\Helpers\InlineBoxHelper::markdownHtml($game->desc_md, $game->desc_html),
                'language'         => $game->language?->short,
                'engine'           => $game->maker?->short,
                'website'          => $game->website_url,
            ],
        ];

        //Lade Entwickler
        $t = $game->visibleCatalogDevelopers(request()->user())
            ->mapWithKeys(fn ($dev) => [$dev->id => $dev->name])->all();
        $array['game']['developers'] = $t;

        //Lade Tags
        $t_tag = [];
        foreach($game->tags as $tag){
            if ($tag->tag) { $t_tag[$tag->tag_id] = $tag->tag->title; }
        }
        $array['game']['tags'] = $t_tag;

        //Lade Gamefiles
        $t_files = [];
        $files = $game->gamefiles()->withoutTrashed()->where('forbidden', 0)->get();
        $checksums = app(\App\Services\PublicArchiveChecksum::class)->forFiles($files, request()->user());
        foreach($files as $gf){
            $t_files[$gf->id]['release_type'] = $gf->gamefiletype?->title;
            $t_files[$gf->id]['release_version'] = $gf->release_version;
            $t_files[$gf->id]['release_date'] = $gf->release_year.'-'.str_pad($gf->release_month,2,0,STR_PAD_LEFT).'-'.str_pad($gf->release_day,2,0,STR_PAD_LEFT);
            $t_files[$gf->id]['release_language'] = $gf->language?->name;
            $t_files[$gf->id] += $checksums[$gf->id] ?? \App\Services\PublicArchiveChecksum::HIDDEN;
        }
        $array['game']['gamefiles'] = $t_files;

        return response()->json($array)->header('Cache-Control', 'private, no-store');
    }

    public function show_app()
    {
        $games = Game::catalogVisible()->with('developers', 'user', 'maker', 'screenshots')->orderBy('created_at')->limit(25)->get();

        $jason = [
            '$jason' => [
                'head' => [
                    'title'       => 'rmarchiv',
                    'description' => 'description',
                    'offline'     => true,
                    'body'        => [
                        'type'  => 'label',
                        'text'  => 'Dies ist Zeile 1',
                        'style' => [
                            'font'    => 'HelveticaNeue',
                            'size'    => 20,
                            'color'   => '#ff0000',
                            'padding' => '10',
                        ],
                    ],
                ],
            ],
        ];

        return $jason;
    }
}
