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
    /** Owner export, independent of the public collection API. No catalog joins. */
    public function export(Request $request)
    {
        $actor = User::findOrFail($request->user()->id);
        $this->authorizeForUser($actor,'create',UserList::class);
        abort_if($request->query() !== [],422);
        $lists = UserList::query()->where('user_id',$actor->id)->lazyById(100);
        return response()->streamDownload(function () use ($lists) {
            echo '[';
            $first = true;
            foreach ($lists as $list) {
                if (!$first) echo ',';
                $first = false;
                $metadata = json_encode([
                    'id'=>(int)$list->id,'title'=>$list->title,'description'=>$list->desc_md,
                    'is_public'=>(bool)$list->is_public,'created_at'=>$list->created_at?->toAtomString(),
                    'updated_at'=>$list->updated_at?->toAtomString(),
                ],JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                echo substr($metadata,0,-1).',"items":[';
                $firstItem = true;
                // Include hidden and historical items without resolving catalog or actor data.
                $items = \App\Services\CollectionItems::ordered(\DB::table('user_list_items')->where('list_id',$list->id))
                    ->select(['id','content_id','content_type','position','created_at','updated_at'])->cursor();
                foreach ($items as $item) {
                    if (!$firstItem) echo ',';
                    $firstItem = false;
                    echo json_encode($item,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }
                echo ']}';
            }
            echo ']';
        },'rmarchiv-collections.json',['Content-Type'=>'application/json; charset=UTF-8']);
    }

    public function create()
    {
        $this->authorize('create', UserList::class);
        return view('users.lists.create');
    }

    public function store(Request $request, \App\Services\CollectionMetadata $metadata)
    {
        $this->authorize('create', UserList::class);
        $draft = $request->only(['title','desc','visibility']);
        try {
            $metadata->create($request->user(),$draft,true);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->expectsJson()) return response()->json(['message'=>__('collections.invalid_edit'),'errors'=>$e->errors()],422);
            $draft = array_map(fn ($value)=>is_string($value) && mb_check_encoding($value,'UTF-8') ? mb_substr($value,0,6000,'UTF-8') : '',$draft);
            $errors = new \Illuminate\Support\ViewErrorBag();
            $errors->put('default',new \Illuminate\Support\MessageBag($e->errors()));
            return response()->view('users.lists.create',compact('draft','errors'),422);
        }

        return \Redirect::back();
    }

    public function delete_game($listid, $itemid)
    {
        app(\App\Services\CollectionItems::class)->removeGame(\Auth::user(),(int)$listid,(int)$itemid);

        return \Redirect::back();
    }

    public function delete($listid)
    {
        app(\App\Services\CollectionItems::class)->destroy(\Auth::user(),(int)$listid);

        return \Redirect::back();
    }

    public function add_game($listid, $gameid)
    {
        app(\App\Services\CollectionItems::class)->add(\Auth::user(),(int)$listid,(int)$gameid);

        return \Redirect::action('GameController@show', $gameid);
    }

    public function show($userid, $listid)
    {
        // Private or mismatched-owner URLs are indistinguishable from missing lists.
        abort_if(\Auth::user()?->isBanned(),403);
        $list = UserList::visibleTo(\Auth::user())->whereUserId($userid)->findOrFail($listid);
        $this->authorize('view', $list);
        $arr = \App\Services\CollectionItems::ordered($list->listitems()->where('content_type','game'))->pluck('content_id')->unique()->values();
        $visible = Game::visibleTo(\Auth::user())->whereKey($arr->all())->withCatalogRows()->get()->keyBy('id');
        $games = $arr->map(fn ($id)=>$visible->get($id))->filter()->values();
        $orderRevision = \App\Services\CollectionItems::revision($games->pluck('id')->all());

        return view('users.lists.show', [
            'list' => $list, 'games' => $games, 'orderby' => '', 'direction' => '', 'orderRevision'=>$orderRevision,
        ]);
    }

    public function move(Request $request, $listid, $gameid)
    {
        $data = $request->validate(['direction'=>'required|in:up,down','revision'=>'required|string|regex:/\A[a-f0-9]{64}\z/D']);
        $list = app(\App\Services\CollectionItems::class)->move($request->user(),(int)$listid,(int)$gameid,$data['direction'],$data['revision']);
        return redirect()->route('userlist.show',[$list->user_id,$list->id])->with('collection_order_saved',true);
    }

    public function edit($listid)
    {
        $list = UserList::visibleTo(\Auth::user())->findOrFail($listid);
        $this->authorize('update',$list);
        return view('users.lists.edit',['list'=>$list,'draft'=>null]);
    }

    public function update(Request $request, $listid, \App\Services\CollectionMetadata $metadata)
    {
        $list = UserList::visibleTo(\Auth::user())->findOrFail($listid);
        $this->authorize('update',$list);
        abort_if(array_diff(array_keys($request->all()),['_token','title','desc','revision']),422);
        $revision = $request->input('revision');
        abort_unless(is_string($revision) && preg_match('/\A[a-f0-9]{64}\z/D',$revision),422);
        $draft = $request->only(['title','desc']);
        // Both fields are required in the web form (an empty description is allowed).
        abort_unless(array_key_exists('title',$draft) && array_key_exists('desc',$draft),422);
        try {
            $list = $metadata->update($request->user(),(int)$listid,$draft,$revision);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Do not flash private draft content into the session.
            if ($request->expectsJson()) return response()->json(['message'=>__('collections.invalid_edit'),'errors'=>$e->errors()],422);
            $draft = array_map(fn ($value)=>is_string($value) && mb_check_encoding($value,'UTF-8') ? mb_substr($value,0,6000,'UTF-8') : '',$draft);
            $errors = new \Illuminate\Support\ViewErrorBag();
            $errors->put('default',new \Illuminate\Support\MessageBag($e->errors()));
            return response()->view('users.lists.edit',compact('list','draft','errors','revision'),422);
        }
        return redirect()->route('userlist.show',[$list->user_id,$list->id])->with('collection_saved',true);
    }

    public function visibility(Request $request, $listid)
    {
        $data = $request->validate(['visibility'=>'required|in:private,public']);
        abort_if($data['visibility'] === 'public' && $request->input('confirm') !== '1',422);
        $list = \DB::transaction(function () use ($listid,$data) {
            $list = UserList::visibleTo(\Auth::user())->lockForUpdate()->findOrFail($listid);
            $this->authorize('update',$list);
            abort_if($data['visibility'] === 'public' && $list->isQaFixture(), 422);
            $list->is_public = $data['visibility'] === 'public';
            // Avoid adding private content to the legacy revision feed.
            if ($list->isDirty()) \DB::table('user_lists')->where('id',$list->id)->update([
                'is_public'=>$list->is_public,'updated_at'=>now(),
            ]);
            return $list;
        });
        return redirect()->route('userlist.show',[$list->user_id,$list->id]);
    }

    public function index($userid)
    {
        $owner = User::findOrFail($userid);
        $lists = UserList::query()
            ->where('user_id', '=', $owner->id)
            ->visibleTo(\Auth::user())
            ->select([
                'id',
                'title',
                'user_id',
                'is_public',
                'created_at',
            ])
            ->withCount(['listitems as count' => fn ($items) => $items->where('content_type', 'game')
                ->whereHas('game', fn ($game) => $game->visibleTo(\Auth::user()))])
            ->orderBy('user_lists.title')
            ->get();

        return view('users.lists.index', [
            'lists' => $lists, 'owner' => $owner,
        ]);
    }
}
