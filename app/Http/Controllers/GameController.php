<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Maker;
use Carbon\Carbon;
use App\Events\Obyx;
use App\Models\Game;
use App\Models\Comment;
use App\Models\License;
use App\Events\GameView;
use App\Models\Language;
use App\Models\GamesFile;
use App\Models\Screenshot;
use App\Models\TagRelation;
use Illuminate\Http\Request;
use App\Models\GamesDeveloper;
use App\Helpers\DatabaseHelper;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;

class GameController extends Controller
{
    /** Set max number of screenshots to be added */
    private $maxScreenshotCount = 16;

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request, $orderby = 'title', $direction = 'asc')
    {
        // Set filters
        $queryMaker = $request->query("maker");
        $queryLanguage = $request->query("language");
        $queryTags = $request->query("tag");

        $rows = (\Auth::check()) ? \Auth::user()->settings->rows_per_page_games : config('app.rows_per_page_games');
        if ($orderby == 'developer.name') {
            $games = Game::select(['games.id','comments','games.title','games.subtitle','games.release_date','games.created_at','voteup','votedown','avg', 'maker_id', 'lang_id'])
                ->with(['language','maker','gamefiles','cdcs','tags','developers'])
                ->Join('games_developer', 'games.id', '=', 'games_developer.game_id')
                ->Join('developer', 'games_developer.developer_id', '=', 'developer.id')
                ->orderBy($orderby, $direction);
        } else {
            $games = Game::select(['id','comments','title','subtitle','release_date','created_at','voteup','votedown','avg', 'maker_id', 'lang_id'])
            ->with(['language','maker','gamefiles','cdcs','tags','developers'])
            ->orderBy($orderby, $direction)
            ->orderBy('title')
            ->orderBy('subtitle');
        }
        if (!\Auth::check()) {
            $games->where('nsfw', '=', false);
        }

        // Get options for filters
        $makers = Maker::all()->sortBy('title');
        $makerAddedTitle = array();

        $languages = Language::all();
        $languageAddedName = array();
        // foreach ($games->get() as $key => $game) {
        //     if(!in_array($game->maker->title, $makerAddedTitle)) {
        //         array_push($makers, $game->maker);
        //         array_push($makerAddedTitle, $game->maker->title);
        //     }
        //     if(!in_array($game->language->name, $languageAddedName)) {
        //         array_push($languages, $game->language);
        //         array_push($languageAddedName, $game->language->name);
        //     }
        // }
        // Apply active filters using query strings
        if(isset($queryMaker) && $queryMaker !== "") {
            $games = $games->where('maker_id', '=', $queryMaker);
        }
        if(isset($queryLanguage) && $queryLanguage !== "") {
            $games = $games->where('lang_id', '=', $queryLanguage);
        }
        if(isset($queryTags) && $queryTags !== "") {
            $queryTag = Tag::whereId($queryTags)->first();

            if(isset($queryTag)) {
                $tagGames = array();
                foreach ($queryTag->tag_relations()->get() as $relation) {
                    $tagGames = array_merge($tagGames, $relation->games()->get()->toArray());
                }
                $tagGames = array_map( function($game) {
                    return $game['id'];
                }, $tagGames);
                $games->whereIn('id', $tagGames);
            }
        }

        $tags = Tag::distinct()->select(["title","tags.id"])->join('tag_relations', 'tag_relations.tag_id', '=', 'tags.id')->orderBy("title")->get();
        $letters = DatabaseHelper::getFirstLetterList("games", "title");
        $games = $games->paginate($rows)->withQueryString();

        return view('games.index', [
            'tags'      => $tags,
            'games'     => $games,
            'languages' => $languages,
            'makers'    => $makers,
            'maxviews'  => DatabaseHelper::getGameViewsMax(),
            'orderby'   => $orderby,
            'direction' => $direction,
            'letters' => $letters
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $this->authorize('create', Game::class);
        $maker = \DB::table('makers')
            ->orderBy('makers.title')
            ->get();

        $langs = \DB::table('languages')
            ->orderBy('id')
            ->get();

        $licenses = License::all();

        return view('games.create', ['makers' => $maker, 'langs' => $langs, 'licenses' => $licenses]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $this->authorize('create', Game::class);
        $this->validate($request, [
            'title'     => 'required|string|max:255',
            'maker'     => 'required|exists:makers,id',
            'language'  => 'required|exists:languages,short',
            'developer' => 'required|string|max:255',
            'subtitle'  => 'nullable|string|max:255',
            'msg'       => 'nullable|string',
        ]);

        $devid = DatabaseHelper::developerId_from_developerName($request->get('developer'));
        if ($devid == 0) {
            $devid = DatabaseHelper::developer_add_and_get_developerId($request->get('developer'));
            event(new Obyx('dev-add', \Auth::id()));
        }

        $langid = DatabaseHelper::langId_from_short($request->get('language'));

        $g = new Game();
        $g->title = trim($request->get('title'));
        $g->subtitle = trim($request->get('subtitle', ''));
        $g->desc_md = $request->input('msg') ?? '';
        $g->desc_html = \Markdown::convert($g->desc_md);
        $g->website_url = $request->get('websiteurl', '');
        $g->maker_id = $request->get('maker');
        $g->lang_id = $langid;
        $g->user_id = \Auth::id();
        $g->youtube = $request->get('youtube');
        $g->atelier_id = $request->get('atelier_id');
        $g->license_id = $request->get('license');
        $g->save();

        $gd = new GamesDeveloper;
        $gd->user_id = \Auth::id();
        $gd->game_id = $g->id;
        $gd->developer_id = $devid;
        $gd->save();

        event(new Obyx('game-add', \Auth::id()));

        return redirect()->action('MsgBoxController@game_add', [$g->id]);
    }

    /**
     * Add developer to game.
     *
     * @param Request $request
     * @param $id
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store_developer(Request $request, $id)
    {
        $this->authorize('update', Game::findOrFail($id));
        $this->validate($request, [
            'developer' => 'required|string|max:255',
        ]);

        $devid = DatabaseHelper::developerId_from_developerName($request->get('developer'));
        if ($devid == 0) {
            $devid = DatabaseHelper::developer_add_and_get_developerId($request->get('developer'));
        }

        \DB::table('games_developer')->updateOrInsert([
            'game_id' => $id, 'developer_id' => $devid,
        ], fn ($exists) => $exists ? [] : ['user_id' => \Auth::id(), 'created_at' => Carbon::now()]);

        return redirect()->action('GameController@edit', [$id]);
    }

    /**
     * Display the specified resource.
     *
     * @param int $id
     *
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $game = Game::with('developers')->findOrFail($id);
        $screenshots = Screenshot::whereGameId($id)
            ->orderBy('screenshot_id')
            ->get();

        if (request()->isMethod('GET')) {
            event(new GameView($id));
        }

        return view('games.show', [
            'game' => $game,
            'screenshots' => $screenshots,
            'maxScreenshotCount' => $this->maxScreenshotCount,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     *
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $this->authorize('update', Game::findOrFail($id));
        $makers = Maker::get();

        $langs = \DB::table('languages')
            ->get();

        $creds = \DB::table('user_credit_types')
            ->orderBy('title')
            ->get();

        $credittypes = [];
        foreach ($creds as $cred) {
            $credittypes[$cred->id]['title'] = $cred->title;
            $credittypes[$cred->id]['id'] = $cred->id;
        }

        $licenses = License::get();

        $game = Game::whereId($id)->first();

        return view('games.edit', [
            'game'     => $game,
            'makers'   => $makers,
            //'developers'  => $developers,
            'langs'    => $langs,
            'licenses' => $licenses,
            //'credittypes' => $credittypes,
            //'credits'     => $credits,
            //'tags' => $tags,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param int                      $id
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $this->authorize('update', $game);
        $this->validate($request, ['title' => 'required|string|max:255', 'maker' => 'required|exists:makers,id', 'language' => 'required|exists:languages,short', 'subtitle' => 'nullable|string|max:255', 'msg' => 'nullable|string']);
        $lang = Language::whereShort($request->get('language'))->first();

        $game->title = trim($request->get('title'));
        $game->subtitle = trim($request->input('subtitle') ?? '');
        $game->maker_id = $request->get('maker');
        $game->lang_id = $lang->id;
        $game->desc_md = $request->input('msg') ?? '';
        $game->desc_html = \Markdown::convert($game->desc_md);
        $game->website_url = $request->get('websiteurl');
        $game->youtube = $request->get('youtube');
        $game->atelier_id = $request->get('atelier_id');
        $game->release_date = Carbon::createFromDate($request->get('releasedate_year'), $request->get('releasedate_month'), $request->get('releasedate_day'));
        $game->license_id = $request->get('license');
        $game->makerpendium_article = $request->get('makerpendium_article');
        $game->save();

        return redirect()->action('GameController@edit', [$id]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Request $request, $id)
    {
        $game = Game::findOrFail($id);
        $this->authorize('delete', $game);
        if ($request->input('confirm') !== 'CONFIRM+'.$id) {
            return redirect()->action('GameController@edit', $id);
        }
        \DB::transaction(function () use ($game, $id) {
            GamesFile::whereGameId($id)->delete();
            Screenshot::whereGameId($id)->delete();
            GamesDeveloper::whereGameId($id)->delete();
            Comment::whereContentId($id)->where('content_type', 'game')->delete();
            TagRelation::whereContentId($id)->where('content_type', 'game')->delete();
            $game->delete();
        });
        return redirect()->route('home');
    }

    public function destroy_developer(Request $request, $id)
    {
        $this->authorize('update', Game::findOrFail($id));
        $data = $request->validate(['devid' => 'required|integer|min:1']);
        $deleted = \DB::table('games_developer')->where('game_id', $id)->where('developer_id', $data['devid'])->delete();
        abort_if($deleted === 0, 404);

        return redirect()->action('GameController@edit', [$id]);
    }

    public function change_visibility(Request $request, $id){
        $game = Game::findOrFail($id);
        $this->authorize('changeVisibility', $game);
        $this->validate($request, ['invisible' => 'required|boolean']);
        $game->invisible_on_start_page = $request->get('invisible');
        $game->save();

        return redirect()->action('GameController@edit', [$id]);
    }

}
