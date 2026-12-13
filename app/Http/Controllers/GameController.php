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
        [$orderby, $direction] = \App\Support\GameListOrder::normalize($orderby, $direction);
        $rows = \App\Support\GameListOrder::pageSize(\Auth::user()?->settings?->rows_per_page_games, (int) config('app.rows_per_page_games'));

        $catalogFilters = \App\Support\CatalogFilters::fromRequest($request);
        $games = $catalogFilters->visibleGames($request->user())
            ->select(['games.id','comments','title','subtitle','release_date','created_at','voteup','votedown','avg','maker_id','lang_id','views'])
            ->withCatalogRows();
        $filters = $catalogFilters->values;
        $catalogView = $filters['view'] ?? ($request->cookie('rm_catalog_view') === 'grid' ? 'grid' : 'list');
        if ($catalogView === 'grid') {
            $filters['view'] = 'grid';
            $games->withMin(['screenshots as catalog_preview_slot' => fn ($screenshots) =>
                $screenshots->whereBetween('screenshot_id', [1,16])], 'screenshot_id');
        }

        $makers = Maker::all()->sortBy('title');
        $languages = Language::all();
        $visibleTags = Tag::where('title', '!=', '');
        if (($filters['include_subtags'] ?? 0) === 1) {
            \App\Support\TagHierarchy::withVisibleAncestors($visibleTags, \Auth::user());
        } else {
            $visibleTags->whereHas('tag_relations', fn ($relations) =>
                $relations->where('content_type', 'game')
                    ->whereIn('content_id', Game::catalogVisible(\App\Support\GameVisibility::allowsNsfw($request->user()))->select('games.id')));
        }
        $tagChoices = clone $visibleTags;
        if (isset($filters['tag_q'])) {
            $tagChoices->whereRaw('LOCATE(?, tags.title) > 0', [$filters['tag_q']]);
        }
        $tags = $tagChoices->orderBy('title')->orderBy('id')->limit(61)->get(['id','title']);
        $moreTags = $tags->count() > 60;
        $tags = $tags->take(60);
        $selectedTags = array_values(array_unique(array_merge(isset($filters['tag']) ? [$filters['tag']] : [], $filters['tags'] ?? [])));
        // Selected tags already in the bounded result need no second lookup.
        $missingTags = array_values(array_diff($selectedTags, $tags->pluck('id')->all()));
        if ($missingTags) {
            $tags = $tags->merge((clone $visibleTags)->whereIn('id',$missingTags)->get(['id','title']))
                ->unique('id')->sortBy('title')->values();
        }
        $genres = \App\Support\TagHierarchy::visibleGenres(\Auth::user(), $filters['genre'] ?? null);
        $moreGenres = $genres->count() > 60;
        $genres = $genres->take(60);
        $fileTypes = \App\Models\GamesFilesType::orderBy('title')->get(['id','title']);
        $games = \App\Support\GameListOrder::apply($games, $orderby, $direction)->paginate($rows)->appends($filters);

        $libraryMarkers = app(\App\Services\PersonalLibrary::class)->markers($request->user(),$games->pluck('id')->all());
        $returnParams = array_replace($filters,['view'=>$catalogView]);
        if ($games->currentPage() > 1) $returnParams['page'] = $games->currentPage();
        $libraryReturn = $request->routeIs('games.index.sorted')
            ? route('games.index.sorted',array_merge([$orderby,$direction],$returnParams),false)
            : route('games.index',$returnParams,false);
        $response = response()->view('games.index', [
            'libraryMarkers' => $libraryMarkers,
            'libraryReturn' => $libraryReturn,
            'catalogView' => $catalogView,
            'tags'      => $tags,
            'moreTags' => $moreTags,
            'genres' => $genres,
            'moreGenres' => $moreGenres,
            'games'     => $games,
            'languages' => $languages,
            'makers'    => $makers,
            'orderby'   => $orderby,
            'direction' => $direction,
            'filters' => $filters,
            'fileTypes' => $fileTypes
        ])->header('Cache-Control', 'private, no-store');

        // A presentation-only browser preference, not an account or archive mutation.
        if ($request->isMethod('GET') && isset($catalogFilters->values['view']) && $request->cookie('rm_catalog_view') !== $catalogView) {
            $response->cookie('rm_catalog_view', $catalogView, 525600, '/games', null, true, true, false, 'lax');
        }
        return $response;
    }

    /**
     * Draw from the entire currently visible filtered catalog, not the current page.
     */
    public function random(Request $request, $orderby = 'title', $direction = 'asc')
    {
        [$orderby, $direction] = \App\Support\GameListOrder::normalize($orderby, $direction);
        $filters = \App\Support\CatalogFilters::fromRequest($request);
        $query = $filters->visibleGames($request->user());
        $count = (clone $query)->count();
        $game = $count > 0
            ? ((clone $query)->orderBy('games.id')->offset(random_int(0, $count - 1))->first(['games.id'])
                ?? $query->orderBy('games.id')->first(['games.id']))
            : null;

        return redirect()->to($game
            ? route('games.show', $game->id)
            : route('games.index.sorted', array_merge([$orderby, $direction], $filters->values)))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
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

        $newDeveloper = false;
        $g = DB::transaction(function () use ($request, &$newDeveloper) {
            $devid = DatabaseHelper::developerId_from_developerName($request->get('developer'));
            if ($devid == 0) {
                $devid = DatabaseHelper::developer_add_and_get_developerId($request->get('developer'));
                $newDeveloper = true;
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
            app(\App\Services\ContentAttachments::class)->bind($g, \Auth::user());

            $gd = new GamesDeveloper;
            $gd->user_id = \Auth::id();
            $gd->game_id = $g->id;
            $gd->developer_id = $devid;
            $gd->save();
            return $g;
        });

        if ($newDeveloper) {
            event(new Obyx('dev-add', \Auth::id()));
        }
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

        $existing = DB::table('developer')->where('name', trim($request->get('developer')))->whereNull('deleted_at')->first();
        if ($existing) {
            $this->authorize('assignToGame', \App\Models\Developer::findOrFail($existing->id));
        }
        $devid = $existing?->id ?? DatabaseHelper::developer_add_and_get_developerId($request->get('developer'));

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
        $game = \App\Support\ArchiveMetadataGaps::project(Game::with([
            'maker', 'gamefiles.language', 'license', 'tags.tag',
            'user:id,name', 'awards' => fn ($q) => $q->whereNull('games_awards.deleted_at'),
            'awards.cat' => fn ($q) => $q->whereNull('award_cats.deleted_at'),
            'awards.page' => fn ($q) => $q->whereNull('award_pages.deleted_at'), 'awards.subcat',
            'credits.user:id,name', 'credits.type',
        ])->visibleTo(\Auth::user()))->findOrFail($id);
        $game->setRelation('catalogDevelopers', $game->visibleCatalogDevelopers($game->internal_qa ? request()->user() : null));
        $visibleComments = $game->comments()->where('deleted', 0)->get();
        $gameVotes = Game::votesFromVisibleComments($visibleComments);
        $gameReviews = \App\Support\GameReviews::partition($visibleComments, \Auth::id());
        $releaseDate = $game->catalogReleaseDate();
        $popularity = \App\Helpers\MiscHelper::getPopularity($game->views, DatabaseHelper::getGameViewsMax());
        $releaseOverview = app(\App\Support\GameReleaseOverview::class)->forVisibleGame($game, \Auth::user());
        $relatedGames = app(\App\Support\RelatedGames::class)->forVisibleGame($game, \Auth::user());
        $historyPreview = \App\Support\GameHistory::preview($game);
        $screenshots = Screenshot::whereGameId($id)
            ->whereBetween('screenshot_id', [1, $this->maxScreenshotCount])
            ->orderBy('screenshot_id')->orderBy('id')
            ->get()->unique('screenshot_id')->values();

        if (request()->isMethod('GET')) {
            event(new GameView($id));
        }

        $gameShare = \App\Support\GameShareMetadata::forVisibleGame($game, $screenshots);
        $historicalLinks = \App\Support\HistoricalGameLinks::forGame($game);
        $libraryMarkers = app(\App\Services\PersonalLibrary::class)->markers(\Auth::user(),[$game->id]);
        $response = response()->view('games.show', [
            'libraryMarkers' => $libraryMarkers,
            'communityPlaytime' => app(\App\Services\CommunityPlaytime::class)->forPublicGame((int)$game->id),
            'libraryReturn' => route('games.show',$game->id,false),
            'game' => $game,
            'screenshots' => $screenshots,
            'visibleComments' => $visibleComments,
            'gameVotes' => $gameVotes,
            'gameReviews' => $gameReviews,
            'releaseDate' => $releaseDate,
            'popularity' => $popularity,
            'releaseOverview' => $releaseOverview,
            'relatedGames' => $relatedGames,
            'historyPreview' => $historyPreview,
            'archiveMetadataGaps' => \App\Support\ArchiveMetadataGaps::missing($game),
            'gameShare' => $gameShare,
            'historicalLinks' => $historicalLinks,
            'maxScreenshotCount' => $this->maxScreenshotCount,
        ]);
        if ($gameShare['restricted']) {
            $response->header('X-Robots-Tag','noindex, nofollow')->header('Cache-Control','private, no-store');
        }
        // Revocation and newer receipts must take effect on every request.
        $response->header('Cache-Control','private, no-store');
        return $response;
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
        $this->authorize('update', Game::whereNull('deleted_at')->findOrFail($id));
        $makers = Maker::get();

        $langs = \DB::table('languages')
            ->get();

        $creds = \DB::table('user_credit_types')
            ->orderBy('title')
            ->get();

        $licenses = License::get();

        $game = Game::with([
            'developers' => fn ($query) => $query->whereNull('deleted_at')->with(['developer' => fn ($developer) =>
                $developer->visibleTo(request()->user())->when(!\App\Support\DeveloperVisibility::allowsInternalQaAssignment(request()->user()),
                    fn ($visible) => $visible->where('internal_qa', 0))]),
            'tags.tag', 'credits.user:id,name', 'credits.type',
        ])->findOrFail($id);

        return view('games.edit', [
            'game'     => $game,
            'makers'   => $makers,
            //'developers'  => $developers,
            'langs'    => $langs,
            'licenses' => $licenses,
            'credittypes' => $creds,
            'registerBlocksDelete' => \Illuminate\Support\Facades\Gate::allows('delete',$game)
                && app(\App\Services\LostGameVisibilityGuard::class)->blocksHardDelete((int)$game->id),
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

        DB::transaction(function () use ($request, $id, $lang) {
            $game = Game::whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
            $this->authorize('update', $game);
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
            app(\App\Services\ContentAttachments::class)->bind($game, \Auth::user());
        });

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
        \DB::transaction(function () use ($id) {
            $game = Game::lockForUpdate()->findOrFail($id);
            $this->authorize('delete', $game);
            abort_if(app(\App\Services\LostGameVisibilityGuard::class)->blocksHardDelete((int)$id),409,__('app.delete_game_register_blocked'));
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
