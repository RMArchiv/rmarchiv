<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\AwardCat;
use App\Models\AwardSubcat;
use Illuminate\Http\Request;

class AwardController extends Controller
{
    private function authorizeEditor(): void
    {
        $this->authorize('create', \App\Models\Game::class);
    }

    public function index()
    {
        $awards = AwardCat::whereNull('deleted_at')->with('awardpage:id,title')->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get();

        return view('awards.index', [
            'awards' => $awards,
        ]);
    }

    public function show($awardid)
    {
        $award = AwardCat::whereNull('deleted_at')->with(['subcats.game_awards' => fn ($query) => $query->whereHas('game', fn ($game) => $game->catalogVisible(\App\Support\GameVisibility::allowsNsfw(\Auth::user())))->with(['game' => fn ($game) => $game->withCatalogRows()]), 'awardpage:id,title'])->findOrFail($awardid);

        return view('awards.show', [
            'award' => $award,
        ]);
    }

    public function create()
    {
        $this->authorizeEditor();
        $pages = \DB::table('award_pages')
            ->orderBy('title')
            ->get();

        $awards = \DB::table('award_cats')
            ->leftJoin('award_pages', 'award_pages.id', '=', 'award_cats.award_page_id')
            ->select([
                'award_cats.id as catid',
                'award_pages.id as pageid',
                'award_pages.title as pagetitle',
                'award_cats.title as cattitle',
                'award_cats.year as year',
                'award_cats.month as month',
            ])
            ->orderBy('award_cats.year')
            ->orderBy('award_cats.month')
            ->orderBy('award_cats.title')
            ->get();

        return view('awards.create', [
            'pages'  => $pages,
            'awards' => $awards,
        ]);
    }

    public function gameadd($subcatid)
    {
        $this->authorizeEditor();
        $subcat = AwardSubcat::findOrFail($subcatid);
        // Get award model from catid.
        $award = AwardCat::whereNull('deleted_at')->where('award_page_id', $subcat->page_id)->findOrFail($subcat->cat_id);

        return view('awards.gameadd', [
            'subcatid' => $subcatid,
            'award'    => $award,
        ]);
    }

    public function gameadd_store(Request $request)
    {
        $this->authorizeEditor();
        $this->validate($request, [
            'game'     => 'required|integer|exists:games,id',
            'place'    => 'required|integer|min:0|max:100000',
            'desc' => 'nullable|string|max:255',
            'subcatid' => 'required|integer|exists:award_subcats,id',
        ]);

        $subcat = \DB::table('award_subcats')
            ->where('id', '=', $request->get('subcatid'))
            ->first();

        \App\Models\Game::findOrFail($request->input('game'));
        AwardCat::whereNull('deleted_at')->where('award_page_id', $subcat->page_id)->findOrFail($subcat->cat_id);
        abort_unless(\DB::table('award_pages')->whereNull('deleted_at')->where('id', $subcat->page_id)->exists(), 404);
        $check = \DB::table('games_awards')
            ->where('award_subcat_id', '=', $request->get('subcatid'))
            ->where('game_id', '=', $request->get('game'))
            ->get();

        //dd($check);

        if ($check->count() == 0) {
            \DB::table('games_awards')->insert([
                'game_id'         => $request->get('game'),
                'developer_id'    => 0,
                'award_cat_id'    => $subcat->cat_id,
                'award_page_id'   => $subcat->page_id,
                'user_id'         => \Auth::id(),
                'created_at'      => Carbon::now(),
                'place'           => $request->get('place'),
                'description'     => $request->get('desc'),
                'award_subcat_id' => $request->get('subcatid'),
            ]);
        }

        return redirect()->action('AwardController@show', $subcat->cat_id);
    }

    public function store_page(Request $request)
    {
        $this->authorizeEditor();
        $this->validate($request, [
            'awardpage' => 'required|string|max:255',
            'awardpageurl' => 'nullable|url:http,https|max:255',
        ]);

        $check = \DB::table('award_pages')
            ->where('title', '=', $request->get('awardpage'))
            ->get();

        if ($check->count() == 0) {
            \DB::table('award_pages')->insert([
                'title'       => $request->get('awardpage'),
                'website_url' => $request->input('awardpageurl') ?? '',
                'short' => '',
                'user_id'     => \Auth::id(),
                'created_at'  => Carbon::now(),
            ]);
        }

        return redirect()->action('AwardController@create');
    }

    public function store_cat(Request $request)
    {
        $this->authorizeEditor();
        $this->validate($request, [
            'awardpage'      => 'required|integer|exists:award_pages,id',
            'awardname'      => 'required|string|max:255',
            'awarddate_year' => 'required|integer|between:1900,2100',
            'awarddate_month' => 'required|integer|between:0,12',
        ]);

        abort_unless(\DB::table('award_pages')->whereNull('deleted_at')->where('id', $request->input('awardpage'))->exists(), 404);
        $check = \DB::table('award_cats')
            ->where('title', '=', $request->get('awardname'))
            ->where('year', '=', $request->get('awarddate_year'))
            ->where('month', '=', $request->get('awarddate_month'))
            ->where('award_page_id', '=', $request->get('awardpage'))
            ->get();

        if ($check->count() == 0) {
            \DB::table('award_cats')->insert([
                'title'         => $request->get('awardname'),
                'award_page_id' => $request->get('awardpage'),
                'year'          => $request->get('awarddate_year'),
                'month'         => $request->get('awarddate_month'),
                'user_id'       => \Auth::id(),
                'created_at'    => Carbon::now(),
            ]);
        }

        return redirect()->action('AwardController@create');
    }

    public function store_subcat(Request $request)
    {
        $this->authorizeEditor();
        $this->validate($request, [
            'award'       => 'required|string|regex:/\A[1-9][0-9]*-[1-9][0-9]*\z/',
            'awardsubcat' => 'required|string|max:255',
        ]);

        $aw = explode('-', $request->get('award'));
        AwardCat::whereNull('deleted_at')->where('award_page_id', $aw[0])->findOrFail($aw[1]);
        abort_unless(\DB::table('award_pages')->whereNull('deleted_at')->where('id', $aw[0])->exists(), 404);

        $check = \DB::table('award_subcats')
            ->where('cat_id', '=', $aw[1])
            ->where('page_id', '=', $aw[0])
            ->where('title', '=', $request->get('awardsubcat'))
            ->get();

        if ($check->count() == 0) {
            \DB::table('award_subcats')->insert([
                'title'      => $request->get('awardsubcat'),
                'desc_md' => '', 'desc_html' => '',
                'created_at' => Carbon::now(),

                'cat_id'  => $aw[1],
                'page_id' => $aw[0],
            ]);
        }

        return redirect()->action('AwardController@create');
    }
}
