<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Resource;
use Carbon\Carbon;
use App\Events\Obyx;
use Illuminate\Http\Request;
use App\Helpers\DatabaseHelper;

class ResourceController extends Controller
{
    public function index(Request $request)
    {
        return view('resources.index', [
            'resources'   => $this->getResourceListing($request),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
            'title'       => trans('app.resources_overview'),
        ]);
    }

    public function index_gfx(Request $request)
    {
        return view('resources.gfx.index', [
            'resources'   => $this->getResourceListing($request, 'gfx'),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
        ]);
    }

    public function index_sfx(Request $request)
    {
        return view('resources.sfx.index', [
            'resources'   => $this->getResourceListing($request, 'sfx'),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
        ]);
    }

    public function index_scripts(Request $request)
    {
        return view('resources.scripts.index', [
            'resources'   => $this->getResourceListing($request, 'scripts'),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
        ]);
    }

    public function index_tools(Request $request)
    {
        return view('resources.tools.index', [
            'resources'   => $this->getResourceListing($request, 'tools'),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
        ]);
    }

    public function index_gfx_cat(Request $request, $cat)
    {
        return view('resources.gfx.index_cat', [
            'resources'   => $this->getResourceListing($request, 'gfx', $cat),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
        ]);
    }

    public function index_sfx_cat(Request $request, $cat)
    {
        return view('resources.sfx.index_cat', [
            'resources'   => $this->getResourceListing($request, 'sfx', $cat),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
        ]);
    }

    public function index_scripts_cat(Request $request, $cat)
    {
        return view('resources.scripts.index_cat', [
            'resources'   => $this->getResourceListing($request, 'scripts', $cat),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
        ]);
    }

    public function index_tools_cat(Request $request, $cat)
    {
        return view('resources.tools.index_cat', [
            'resources'   => $this->getResourceListing($request, 'tools', $cat),
            'commentsmax' => DatabaseHelper::getCommentsMax('resource'),
        ]);
    }

    public const CONTENT_TYPES = ['url', 'audio', 'video', 'image', 'archive'];

    public const LIST_SORTS = [
        'type' => 'resources.type', 'category' => 'resources.cat', 'author' => 'users.name',
        'created_at' => 'resources.created_at', 'title' => 'resources.title', 'content_type' => 'resources.content_type',
        'upvotes' => 'voteup', 'downvotes' => 'votedown', 'rating' => 'voteavg',
        'popularity' => 'commentcount', 'comments' => 'commentcount',
    ];

    private function getResourceListing(Request $request, ?string $type = null, ?string $category = null)
    {
        $parameters = $request->query->all();
        $contentType = $parameters['content_type'] ?? '';
        $contributor = $parameters['contributor'] ?? '';
        abort_unless(is_string($contentType) && ($contentType === '' || in_array($contentType, self::CONTENT_TYPES, true))
            && is_string($contributor), 422);
        $contributor = \App\Support\GameSearch::term($contributor);
        $metadataFilters = app(\App\Services\ResourceMetadataFilters::class);
        $metadataParameters = $metadataFilters->parameters($parameters);
        $request->attributes->set('resource_listing_filters', ['content_type' => $contentType, 'contributor' => $contributor]);
        $request->attributes->set('resource_metadata_filters', $metadataParameters);
        $request->attributes->set('resource_metadata_makers', $metadataFilters->makerOptions());

        $sort = $parameters['sort'] ?? 'created_at';
        $sort = is_string($sort) ? $sort : 'created_at';
        $requestedDirection = $request->query->all()['direction'] ?? 'desc';
        $direction = is_string($requestedDirection) && strtolower($requestedDirection) === 'asc' ? 'asc' : 'desc';

        $sortMap = self::LIST_SORTS;

        if (! array_key_exists($sort, $sortMap)) {
            $sort = 'created_at';
        }

        $query = \DB::table('resources')
            ->leftJoin('users', 'users.id', '=', 'resources.user_id')
            ->leftJoin('comments', function ($join) {
                $join->on('comments.content_id', '=', 'resources.id');
                $join->on('comments.content_type', '=', \DB::raw("'resource'"));
                $join->where('comments.deleted', 0)->whereNull('comments.deleted_at');
            })
            ->select([
                'resources.id as resid',
                'resources.type as restype',
                'resources.cat as rescat',
                'resources.user_id as userid',
                'users.name as username',
                'resources.title as restitle',
                'resources.created_at as rescreatedat',
                'resources.content_type as contenttype',
            ])
            ->selectRaw('COUNT(comments.id) AS commentcount')
            ->selectRaw('COALESCE(SUM(comments.vote_up), 0) AS voteup')
            ->selectRaw('COALESCE(SUM(comments.vote_down), 0) AS votedown')
            ->selectRaw('(COALESCE(SUM(comments.vote_up), 0) - COALESCE(SUM(comments.vote_down), 0)) / NULLIF((COALESCE(SUM(comments.vote_up), 0) + COALESCE(SUM(comments.vote_down), 0)), 0) AS voteavg')
            ->groupBy([
                'resources.id',
                'resources.type',
                'resources.cat',
                'resources.user_id',
                'users.name',
                'resources.title',
                'resources.created_at',
                'resources.content_type',
            ]);

        if ($type !== null) {
            $query->where('resources.type', '=', $type);
        }

        if ($category !== null) {
            $query->where('resources.cat', '=', $category);
        }

        if ($contentType !== '') {
            $query->where('resources.content_type', $contentType);
        }
        // This is the recorded submitting account, not a verified creator or rights holder.
        if ($contributor !== '') {
            $query->whereRaw('LOCATE(?, users.name) > 0', [$contributor]);
        }

        $metadataSnapshot = $metadataFilters->apply($query, $metadataParameters);
        $query->orderBy($sortMap[$sort], $direction);
        if ($sort !== 'created_at') {
            $query->orderBy('resources.created_at', 'desc');
        }

        $query->orderBy('resources.id', $direction);

        $page = $query->paginate(25)->withQueryString();
        $metadata = $metadataSnapshot ?? app(\App\Services\ResourceMetadataProjection::class)->forIds(
            $page->getCollection()->pluck('resid')->map(fn ($id) => (int)$id)->all()
        );
        foreach ($page as $row) {
            $row->resourceMetadata = $metadata[(int)$row->resid] ?? \App\Services\ResourceMetadataProjection::unknown();
        }
        return $page;
    }

    public function show($type, $cat, $id)
    {
        Resource::where('type', $type)->where('cat', $cat)->findOrFail($id);
        $resource = \DB::table('resources')
            ->leftJoin('users', 'resources.user_id', '=', 'users.id')
            ->leftJoin('comments', function ($join) {
                $join->on('comments.content_id', '=', 'resources.id');
                $join->on('comments.content_type', '=', \DB::raw("'resource'"));
                $join->where('comments.deleted', 0)->whereNull('comments.deleted_at');
            })
            ->select([
                'resources.id as id',
                'resources.type as type',
                'resources.cat as cat',
                'resources.title as title',
                'resources.desc_md as desc_md',
                'resources.desc_html as desc_html',
                'resources.created_at as created_at',
                'resources.content_type as content_type',
                'resources.content_path as content_path',
                'users.name as username',
                'users.id as userid',
            ])
            ->selectRaw('COUNT(comments.id) AS commentcount')
            ->selectRaw('SUM(comments.vote_up) AS voteup')
            ->selectRaw('SUM(comments.vote_down) AS votedown')
            ->selectRaw('(COALESCE(SUM(comments.vote_up), 0) - COALESCE(SUM(comments.vote_down), 0)) / NULLIF((COALESCE(SUM(comments.vote_up), 0) + COALESCE(SUM(comments.vote_down), 0)), 0) AS voteavg')
            ->where('resources.id', '=', $id)
            ->where('resources.cat', '=', $cat)
            ->where('resources.type', '=', $type)
            ->first();

        $comments = \DB::table('comments')
            ->leftJoin('users', 'comments.user_id', '=', 'users.id')
            ->select(['comments.id', 'comments.user_id', 'comments.comment_md', 'comments.comment_html', 'comments.created_at', 'users.name',
                'comments.vote_up', 'comments.vote_down', ])
            ->where('content_type', '=', \DB::raw("'resource'"))
            ->where('comments.deleted', 0)->whereNull('comments.deleted_at')
            ->where('content_id', '=', $id)
            ->orderBy('created_at', 'asc')->get();

        $audioRequested = (request()->query->all()['audio_preview'] ?? null) === '1';
        $audioCandidate = \App\Services\ResourceAudioPreview::candidate($resource->content_path, $resource->content_type);
        $audioAvailable = $audioRequested && $audioCandidate
            && app(\App\Services\ResourceAudioPreview::class)->available((string) $resource->id);

        $sourceRequested = (request()->query->all()['source_preview'] ?? null) === '1';
        $sourceCandidate = \App\Services\ResourceSourcePreview::candidate($resource->content_path, $resource->type, $resource->content_type);
        $sourcePreview = $sourceRequested && $sourceCandidate
            ? app(\App\Services\ResourceSourcePreview::class)->preview((string) $resource->id) : null;

        $favoriteState=null;
        $favorites=app(\App\Services\ResourceFavorites::class);
        if (($actor=request()->user()) && $favorites->enabledFor($actor) && \App\Support\ResourceFavoriteVisibility::linkable($resource)
            && (string)$resource->type===(string)$type && (string)$resource->cat===(string)$cat
            && (string)$resource->id===(string)$id
            && !$actor->isBanned()) {
            $generation=app(\App\Services\PlaytimeGeneration::class)->current($actor);
            $favoriteState=['generation'=>$generation,'selected'=>$favorites->contains($actor,(int)$resource->id)];
        }
        $collectionState=null;
        $collections=app(\App\Services\ResourceCollections::class);
        if (($actor=request()->user()) && $collections->enabledFor($actor) && \App\Support\ResourceFavoriteVisibility::linkable($resource)
            && (string)$resource->type===(string)$type && (string)$resource->cat===(string)$cat
            && (string)$resource->id===(string)$id
            && !$actor->isBanned()) {
            $generation=app(\App\Services\PlaytimeGeneration::class)->current($actor);
            $collectionState=['generation'=>$generation,'choices'=>$collections->choices($actor,(int)$resource->id)];
        }
        $view = view('resources.show', [
            'collectionState'=>$collectionState,
            'favoriteState'=>$favoriteState,
            'resource' => $resource,
            'comments' => $comments,
            'audioRequested' => $audioRequested,
            'audioCandidate' => $audioCandidate,
            'audioAvailable' => $audioAvailable,
            'sourceRequested' => $sourceRequested,
            'sourceCandidate' => $sourceCandidate,
            'sourcePreview' => $sourcePreview,
            'resourceMetadata' => app(\App\Services\ResourceMetadataProjection::class)->forIds([(int)$resource->id])[(int)$resource->id]
                ?? \App\Services\ResourceMetadataProjection::unknown(),
        ]);
        return ($audioRequested || $sourceRequested || $favoriteState!==null || $collectionState!==null) ? response($view, 200, [
            'Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer',
            'X-Content-Type-Options'=>'nosniff',
        ]) : $view;
    }

    public function create()
    {
        $this->authorize('create', Resource::class);
        return view('resources.create');
    }

    public function create_steps(Request $request)
    {
        $this->authorize('create', Resource::class);
        $request->validate(['step' => 'required|integer|between:2,4', 'type' => 'required|in:gfx,sfx,scripts,tools', 'cat' => 'required_if:step,3,4|nullable|string|max:255', 'title' => 'required_if:step,4|nullable|string|max:255', 'desc' => 'required_if:step,4|nullable|string|max:4000', 'content_type' => 'required_if:step,4|nullable|in:url,audio,video,image,archive']);
        return view('resources.create', [
            'request' => $request,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Resource::class);
        $this->validate($request, [
            'step'         => 'required|in:5',
            'type'         => 'required|in:gfx,sfx,scripts,tools',
            'cat'          => 'required|string|max:255|not_in:0',
            'title'        => 'required|string|max:255',
            'desc'         => 'required|string|max:4000',
            'msg'          => 'nullable|string|max:4000',
            'content_type' => 'required|in:url,audio,video,image,archive',
        ]);

        $description = $request->input('msg') ?? $request->input('desc');
        $html = (string) \Markdown::convert($description);
        abort_if(mb_strlen($html) > 6000, 422);
        if ($request->get('content_type') == 'url') {
            $request->validate(['url' => 'required|url:http,https|max:1000']);
            if (filter_var($request->get('url'), FILTER_VALIDATE_URL)) {
                $content_path = $request->get('url');
            } else {
                return back()->withInput();
            }
        }

        $res = new Resource();
        $res->type = $request->get('type');
        $res->cat = $request->get('cat');
        $res->user_id = \Auth::id();
        $res->title = $request->get('title');
        $res->desc_md = $description;
        $res->desc_html = $html;
        $res->content_type = $request->get('content_type');
        if ($res->content_type === 'url') {
            $res->content_path = $content_path;
            $res->save();
        } else {
            app(\App\Services\StagedUpload::class)->publish($request, null, function ($upload) use ($res) {
                $res->content_path = $upload['filename'];
                return $res->save();
            });
        }

        event(new Obyx('resource-add', \Auth::id()));

        return redirect()->route('resources');
    }
}
