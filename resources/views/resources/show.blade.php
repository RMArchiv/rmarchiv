@extends('layouts.app')
@section('pagetitle', $resource->title)
@section('content')
@php
    $up = (int) ($resource->voteup ?? 0);
    $down = (int) ($resource->votedown ?? 0);
    $average = (float) ($resource->voteavg ?? 0);
    $canComment = Gate::allows('create', [\App\Models\Comment::class, 'resource']);
    $popularity = \App\Helpers\MiscHelper::getPopularity($resource->commentcount, \App\Helpers\DatabaseHelper::getCommentsMax('resource'));
    $resourceUrl = route('resources.show', [$resource->type, $resource->cat, $resource->id]);
    $resourceFilename = \App\Services\ResourceRasterPreview::filename($resource->content_path);
    $resourceFileUrl = $resourceFilename === null ? null : url('/storage/resources').'/'.rawurlencode($resourceFilename);
@endphp
<div class="container rm-resource-detail">
    <x-common.page-heading :title="$resource->title" :eyebrow="__('app.resources_overview')" icon="fa-folder-open">
        <x-slot:actions>
            <a class="btn btn-secondary" href="#resource-comments">{{ __('app.comments') }} ({{ $resource->commentcount }})</a>
            @if($favoriteState ?? null)
                @include('resources._partials.favorite-form',['favoriteId'=>$resource->id,'favoriteTitle'=>$resource->title,'favoriteSelected'=>$favoriteState['selected'],'favoriteGeneration'=>$favoriteState['generation']])
                <a class="btn btn-secondary" data-resource-favorites-link href="{{ route('resource-favorites.index') }}">{{ __('resource_favorites.title') }}</a>
            @endif
        </x-slot:actions>
        {{ Breadcrumbs::render('ressource', $resource) }}
    </x-common.page-heading>
    @include('resources._partials.nav')
    @if($collectionState ?? null)
        @include('resources.collections._resource-membership')
    @endif
    <div class="rm-resource-detail-grid mt-3">
        <section class="card card-body rm-resource-main">
            @if($resourceFileUrl && in_array($resource->content_type, ['image','imagefile'], true))
                <figure class="mb-3">
                    @if($resource->type === 'gfx' && in_array($resource->cat, ['tiles','chipset','autotiles'], true))
                        @include('resources._partials.tileset-preview')
                    @elseif($resource->type === 'gfx' && $resource->cat === 'charset')
                        @include('resources._partials.charset-preview')
                    @else
                        <img data-resource-preview src="{{ route('storage.resource.preview', [$resource->id, 480]) }}" class="img-fluid align-self-start" style="max-height:400px" alt="{{ __('resource_ui.preview_alt', ['title' => $resource->title]) }}" decoding="async" />
                    @endif
                    <figcaption class="small text-muted">{{ __('resource_ui.preview_hint') }}</figcaption>
                    <a href="{{ route('storage.resource.preview', [$resource->id, 960]) }}" rel="noreferrer">{{ __('resource_ui.larger_preview') }}</a>
                </figure>
            @endif
            @if($resource->content_type === 'audio')
                <section id="resource-audio-preview" class="mb-3">
                    <h2 class="h5">{{ __('resource_ui.audio_preview') }}</h2>
                    @if($audioAvailable)
                        <audio data-resource-audio controls preload="none" style="max-width:100%" aria-label="{{ __('resource_ui.audio_preview') }}" src="{{ route('storage.resource.audio', $resource->id) }}">
                            {{ __('resource_ui.audio_unavailable') }}
                        </audio>
                        <p class="small text-muted">{{ __('resource_ui.audio_hint') }}</p>
                        <a href="{{ $resourceUrl }}#resource-audio-preview">{{ __('resource_ui.audio_close') }}</a>
                    @elseif($audioCandidate && !$audioRequested)
                        <p class="small text-muted">{{ __('resource_ui.audio_hint') }}</p>
                        <a class="btn btn-secondary" data-resource-audio-enable href="{{ $resourceUrl }}?audio_preview=1#resource-audio-preview">{{ __('resource_ui.audio_open') }}</a>
                    @else
                        <p data-resource-audio-unavailable>{{ __('resource_ui.audio_unavailable') }}</p>
                    @endif
                </section>
            @endif
            @if($resource->type === 'scripts')
                <section id="resource-source-preview" class="mb-3" style="min-width:0;max-width:100%">
                    <h2 class="h5">{{ __('resource_ui.source_preview') }}</h2>
                    @if($sourcePreview !== null)
                        <p class="small text-muted">{{ __('resource_ui.source_hint') }}</p>
                        <pre class="border rounded p-2" tabindex="0" aria-label="{{ __('resource_ui.source_preview') }}" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:30rem;overflow:auto"><code data-resource-source>@php
                            foreach ($sourcePreview['tokens'] as $token) {
                                echo $token['keyword'] ? '<strong class="text-primary">'.e($token['text']).'</strong>' : e($token['text']);
                            }
                        @endphp</code></pre>
                        <a href="{{ $resourceUrl }}#resource-source-preview">{{ __('resource_ui.source_close') }}</a>
                    @elseif($sourceCandidate && !$sourceRequested)
                        <a class="btn btn-secondary" data-resource-source-enable href="{{ $resourceUrl }}?source_preview=1#resource-source-preview">{{ __('resource_ui.source_open') }}</a>
                    @else
                        <p data-resource-source-unavailable>{{ __('resource_ui.source_unavailable') }}</p>
                    @endif
                </section>
            @endif
            <h2 class="h5">{{ __('app.description') }}</h2>
            <dl class="row mb-3">
                <dt class="col-sm-4">{{ __('app.type') }}</dt><dd class="col-sm-8">{{ $resource->type }}</dd>
                <dt class="col-sm-4">{{ __('app.category') }}</dt><dd class="col-sm-8">{{ $resource->cat }}</dd>
                <dt class="col-sm-4">{{ __('resource_ui.maker') }}</dt><dd class="col-sm-8" data-resource-maker="{{ $resourceMetadata['makers'] ? 'recorded' : 'unknown' }}">{{ $resourceMetadata['makers'] ? implode(', ', array_column($resourceMetadata['makers'], 'title')) : __('resource_ui.metadata_unknown') }}</dd>
                <dt class="col-sm-4">{{ __('resource_ui.creator') }}</dt><dd class="col-sm-8" data-resource-creator="{{ $resourceMetadata['creator'] === null ? 'unknown' : 'recorded' }}">{{ $resourceMetadata['creator'] ?? __('resource_ui.metadata_unknown') }}</dd>
                <dt class="col-sm-4">{{ __('resource_ui.license') }}</dt><dd class="col-sm-8" data-resource-license="{{ $resourceMetadata['license'] === null ? 'unknown' : 'recorded' }}">{{ $resourceMetadata['license'] ?? __('resource_ui.metadata_unknown') }}</dd>
                @if($resource->type === 'tools')
                    @foreach(['tool_version','tool_compatibility'] as $field)
                        <dt class="col-sm-4">{{ __('resource_ui.'.$field) }}</dt>
                        <dd class="col-sm-8" data-resource-{{ str_replace('_','-',$field) }}="{{ $resourceMetadata[$field] === null ? 'unknown' : 'recorded' }}">{{ $resourceMetadata[$field] ?? __('resource_ui.metadata_unknown') }}</dd>
                    @endforeach
                @endif
            </dl>
            <div class="rm-editorial-prose">{!! \App\Helpers\InlineBoxHelper::markdownHtml($resource->desc_md, $resource->desc_html) !!}</div>
            @if($resource->type === 'tools')
                <p class="small text-muted" data-resource-tool-hint>{{ __('resource_ui.tool_metadata_hint') }}</p>
            @endif
            <p class="small text-muted" data-resource-rights-hint>{{ __('resource_ui.rights_hint') }}</p>
            <p class="text-muted mt-3">{{ __('app.created_at') }} <time datetime="{{ $resource->created_at }}">{{ \Carbon\Carbon::parse($resource->created_at)->diffForHumans() }}</time> · {{ __('resource_ui.author') }}:
                @if($resource->userid && $resource->username)
                    <a href="{{ url('users', $resource->userid) }}">{{ $resource->username }}</a>
                @else
                    {{ __('info_ui.unknown_user') }}
                @endif
            </p>
            <div>
                @if($resource->content_type === 'url')
                    @if(filter_var($resource->content_path, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($resource->content_path, PHP_URL_SCHEME) ?? ''), ['http','https'], true))
                        <a class="btn btn-primary" href="{{ $resource->content_path }}" rel="noopener noreferrer"><i class="fa fa-external-link-alt" aria-hidden="true"></i> {{ __('app.website') }}</a>
                    @else
                        <x-common.state state="disabled" :title="__('info_ui.unsafe_url')" />
                    @endif
                @elseif($resourceFileUrl)
                    <a class="btn btn-primary" href="{{ $resourceFileUrl }}" download><i class="fa fa-download" aria-hidden="true"></i> {{ __('app.download') }}</a>
                @else
                    <x-common.state state="disabled" :title="__('resource_ui.file_unavailable')" />
                @endif
            </div>
        </section>
        <aside class="rm-resource-aside d-grid gap-3">
            <section class="card card-body">
                <h2 class="h5">{{ __('app.statistics.title') }}</h2>
                <dl class="row mb-2">
                    <dt class="col-8">{{ __('app.rate_up') }}</dt><dd class="col-4 text-end" data-resource-up>{{ $up }}</dd>
                    <dt class="col-8">{{ __('app.rate_down') }}</dt><dd class="col-4 text-end" data-resource-down>{{ $down }}</dd>
                    <dt class="col-8">{{ __('info_ui.average_rating') }}</dt><dd class="col-4 text-end" data-resource-average>{{ number_format($average, 2) }}</dd>
                    <dt class="col-8">{{ __('app.comments') }}</dt><dd class="col-4 text-end">{{ $resource->commentcount }}</dd>
                    <dt class="col-8">{{ __('app.popularity') }}</dt><dd class="col-4 text-end">{{ number_format($popularity, 2) }}%</dd>
                </dl>
                <x-common.progressbar :percent="$popularity" :label="__('app.popularity')" />
            </section>
            <section class="card card-body">
                <h2 class="h5">{{ __('app.popularity_helper') }}</h2>
                <x-common.field name="resource-link" :label="__('app.popularity_helper')" :value="$resourceUrl" :restore="false" :help="__('app.use_the_popularity_helper')" readonly />
            </section>
        </aside>
    </div>
    <section class="card card-body mt-3" id="resource-comments">
        <h2 class="h5">{{ __('app.comments') }} ({{ $resource->commentcount }})</h2>
        @forelse($comments as $comment)
            <article id="c{{ $comment->id }}" class="border-bottom py-3" data-resource-comment>
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    @if($comment->name)
                        <a href="{{ url('users', $comment->user_id) }}" class="fw-semibold">{{ $comment->name }}</a>
                    @else
                        <span>{{ __('info_ui.unknown_user') }}</span>
                    @endif
                    <time class="text-muted" datetime="{{ $comment->created_at }}">{{ $comment->created_at }}</time>
                    @if($comment->vote_up == 1 && $comment->vote_down == 0)
                        <span class="badge bg-success">{{ __('app.rate_up') }}</span>
                    @elseif($comment->vote_down == 1 && $comment->vote_up == 0)
                        <span class="badge bg-danger">{{ __('app.rate_down') }}</span>
                    @endif
                    @include('reports._partials.report-button', ['reportType'=>'comment','reportId'=>$comment->id,'reportLabel'=>$resource->title])
                </div>
                <div class="rm-editorial-prose">{!! \App\Helpers\InlineBoxHelper::renderMarkdown($comment->comment_md, $comment->comment_html) !!}</div>
            </article>
        @empty
            <x-common.state state="empty" :title="__('app.no_comments_available')" />
        @endforelse
    </section>
    <section class="card card-body mt-3">
        <h2 class="h5">{{ __('app.comment_rules') }}</h2>
        <ul class="mb-0">
            @foreach(range(1,4) as $rule)
                <li>{{ __('app.comment_rule_'.$rule) }}</li>
            @endforeach
        </ul>
    </section>
    @if($canComment)
        <section class="card card-body mt-3 rm-editorial-form" id="resource-reply">
            <h2 class="h5">{{ __('app.post_a_reply') }}</h2>
            <x-common.form-errors />
            <form method="POST" action="{{ action('CommentController@add') }}">
                @csrf
                <input type="hidden" name="content_id" value="{{ $resource->id }}">
                <input type="hidden" name="content_type" value="resource">
                @if(\App\Helpers\CheckRateableHelper::checkRateable('resource', $resource->id, Auth::id()))
                    <fieldset class="mb-3">
                        <legend class="h6">{{ __('app.rate_this_resource') }}</legend>
                        @foreach(['up','neut','down'] as $rating)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="rating" id="rating-{{ $rating }}" value="{{ $rating }}" @checked(old('rating','neut') === $rating)>
                                <label class="form-check-label" for="rating-{{ $rating }}">{{ __('app.rate_'.$rating) }}</label>
                            </div>
                        @endforeach
                    </fieldset>
                @endif
                <label class="form-label" for="msg">{{ __('app.message') }}</label>
                @include('_partials.markdown_editor', ['uploadUrl'=>route('attachment.content',['context'=>'comment'],false),'editorError'=>$errors->first('msg')])
                @error('msg')<p class="text-danger" id="msg-error">{{ $message }}</p>@enderror
                <p class="form-text">{{ __('content_media.comment_help') }}</p>
                <p><a href="{{ url('/faq') }}#markdown">{{ __('app.markdown_is_usable_here') }}</a></p>
                <button type="submit" class="btn btn-primary" id="submit">{{ __('app.submit') }}</button>
            </form>
        </section>
    @endif
</div>
@endsection
