@extends('layouts.app')
@section('pagetitle', trans('app.user').': '.$user->name)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$user->name" :eyebrow="__('app.user')" icon="fa-user">
            <x-slot:actions>
                @can('moderate', $user)
                    <x-common.iconbutton icon="fa fa-crosshairs" :href="action('UserBanController@show', $user->id)">{{ __('design.moderate_user') }}</x-common.iconbutton>
                @endcan
            </x-slot:actions>
            {!! Breadcrumbs::render('user', $user) !!}
        </x-common.page-heading>
        <div class="row">
            <div class="col-md-6">
                <div class="card mb-3">
                    <div class="card-header">
                        {{ trans('app.user_information') }}
                    </div>
                    <div class="card-body rm-profile-summary">
                        <div>
                            <img class="img-responsive img-rounded"
                                 width="160px"
                                 src="//{{ config('app.avatar_path') }}?size=160&gender=male&id={{ $user->id }}"
                                 alt="{{ $user->name }}">
                        </div>
                        <div class="rm-profile-meta">
                            <p><span class="text-muted">{{ trans('app.username') }}: </span>{{ $user->name }}</p>
                            <p>
                                <span class="text-muted">{{ trans('app.registered_since') }}: </span>{{ $user->created_at }}
                            </p>
                            <p>
                                <span class="text-muted">{{ trans('app.userlevel') }}: </span>{{ $user->roles->first()?->display_name ?? '—' }}
                            </p>
                        </div>
                    </div>
                </div>
                <div class="card mb-3">
                    <div class="card-header">
                        {{ trans('app.userlists') }}
                    </div>
                    <ul class="list-group">
                        @foreach($profileLists as $ul)
                            <li class="list-group-item">
                                <span class="badge float-end">
                                    {{ $ul->visible_games_count }} {{ trans('app.games') }}
                                </span>
                                <a href="{{ action('UserListController@show', [$user->id, $ul->id]) }}">{{ $ul->title }}</a><br>
                                <span class="text-muted">
                                    {!! Markdown::convertToHtml($ul->desc_md) !!}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card mb-3">
                    <div class="card-header">
                        {{ trans('app.obyx_overview') }}
                        <div class="float-end">
                            <span class="badge">Soon</span>
                        </div>
                    </div>
                    <ul class="list-group">
                        @foreach($obyxSummary as $ob)

                            <li class="list-group-item">
                                <span class="badge">
                                    {{ $ob->points }}
                                    </span>
                                {{ trans('app.obyx.'.$ob->reason) }} ({{ $ob->value }})
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-6">
                <div class="card mb-3">
                    <div class="card-header">
                        {{ trans('app.latest_added_games') }}
                    </div>
                    <ul class="list-group">
                        @foreach($latestGames as $g)
                            <li class="list-group-item">
                                <span class='rowprod'>
                                    <span class='prodentry'>
                                        @if($g->gamefiles->first()?->gamefiletype)
                                            <span class='typeiconlist'>
                                                <span class='typei type_{{ $g->gamefiles[0]->gamefiletype->short }}'
                                                      title='{{ $g->gamefiles[0]->gamefiletype->title }}'>{{ $g->gamefiles[0]->gamefiletype->title }}</span>
                                            </span>
                                        @endif
                                        @if($g->maker)
                                        <span class="platformiconlist">
                                            <a href="{{ route('maker.show', $g->maker->id) }}">
                                                <span class="typei type_{{ $g->maker->short }}" title="{{ $g->maker->title }}">
                                                    {{ $g->maker->title }}
                                                </span>
                                            </a>
                                        </span>
                                        @endif
                                        <span class='prod'>
                                            <a href='{{ url('games',$g->id) }}'>{{ $g->title }}
                                                @if($g->subtitle != '')
                                                    <small> - {{ $g->subtitle }}</small>
                                                @endif
                                            </a>
                                            @if($g->language)
                                            <span><img src="/assets/lng/16/{{ strtoupper($g->language->short) }}.png"
                                                       title="{{ $g->language->name }}" alt="{{ $g->language->name }}"></span>
                                            @endif
                                        </span>
                                            <br>
                                        <span class='group'>
                                            <x-util.devlinks :developers="$g->catalogDevelopers" />
                                        </span>
                                        <span class="float-end">
                                            {{ trans('app.created_at') }}: {{ \Carbon\Carbon::parse($g->created_at)->diffForHumans() }}
                                        </span>
                                    </span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card mb-3">
                    <div class="card-header">
                        {{ trans('app.latest_added_developers') }}
                    </div>
                    <ul class="list-group">
                        @foreach($latestDevelopers as $dev)
                            <li class="list-group-item">
                                <div class="float-end">
                                    {{ trans('app.created_at') }}: {{ \Carbon\Carbon::parse($dev->created_at)->diffForHumans() }}
                                </div>
                                <a href="{{ action('DeveloperController@show', $dev->id) }}">{{ $dev->name }}</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <div class="card mb-3">
                    <div class="card-header">
                        {{ trans('app.last_shoutbox_posts') }}
                    </div>
                    <div class="card-body">
                        <div class="card-body">
                            @foreach($latestShouts as $comment)
                                <div class="media">
                                    <div class="media-left">
                                        <a href='{{ url('users', $comment->user_id) }}'
                                           title="{{ $comment->user->name }}">
                                            <img
                                                    width="32px"
                                                    src='//{{ config('app.avatar_path') }}?gender=male&id={{ $comment->user_id }}'
                                                    alt="{{ $comment->user->name }}" class='media img-rounded me-2'/>
                                        </a>
                                    </div>
                                    <div class="media-body">
                                        <div class="media-heading">
                                            <a href='{{ url('users', $comment->user_id) }}' title="{{ $comment->user->name }}">{{ $comment->user->name }}</a> -
                                            {{ trans('app.posted_at') }} {{ $comment->created_at }}<br>
                                            {!! \App\Helpers\InlineBoxHelper::renderMarkdown($comment->shout_md, $comment->shout_html, false) !!}
                                        </div>
                                        <a href='{{ url('user', $comment->user_id) }}'
                                           class='user'>{{ $comment->name }}</a>

                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        {{ trans('app.last_board_posts') }}
                    </div>
                    <div class="card-body">
                        @foreach($latestPosts as $comment)
                            <div class="media">
                                <div class="media-left">
                                    <a href='{{ url('users', $comment->user_id) }}'
                                       title="{{ $comment->user->name }}">
                                        <img
                                                width="32px"
                                                src='//{{ config('app.avatar_path') }}?gender=male&id={{ $comment->user_id }}'
                                                alt="{{ $comment->user->name }}" class='media img-rounded me-2'/>
                                    </a>
                                </div>
                                <div class="media-body">
                                    <div class="media-heading">
                                        <a href='{{ url('users', $comment->user_id) }}' title="{{ $comment->user->name }}">{{ $comment->user->name }}</a> -
                                        {{ trans('app.posted_at') }} {{ $comment->created_at }}<br>
                                        <a href="{{ action('BoardController@show_cat', $comment->cat->id) }}">{{ $comment->cat->title }}</a> ->
                                        @if (isset($comment?->thread?->id))
                                            <a href="{{ action('BoardController@show_thread', $comment->thread->id) }}">{{ $comment->thread->title }}</a>
                                        @else
                                        <small>{{ trans('app.thread_is_removed')}}</small>
                                        @endif
                                    </div>
                                    <a href='{{ url('user', $comment->user_id) }}'
                                       class='user'>{{ $comment->name }}</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <span>{{ __('app.last_comments') }}</span>
                            <a href="{{ route('users.comments', $user->id) }}">{{ __('user_pages_ui.all_comments') }}</a>
                        </div>
                    </div>
                    <div class="card-body">
                        @foreach($profileComments as $comment)
                            <div class="media">
                                <div class="media-left">
                                    <a href='{{ url('users', $comment->user_id) }}'
                                       title="{{ $comment->user->name }}">
                                        <img
                                                width="32px"
                                                src='//{{ config('app.avatar_path') }}?gender=male&id={{ $comment->user_id }}'
                                                alt="{{ $comment->user->name }}" class='media img-rounded'/>
                                    </a>
                                </div>
                                <div class="media-body">
                                    <div class="media-heading">
                                        <a href='{{ url('users', $comment->user_id) }}' title="{{ $comment->user->name }}">{{ $comment->user->name }}</a> -
                                        {{ trans('app.posted_at') }} {{ $comment->created_at }}<br>
                                        <span class="text-muted">
                                            @if($comment->content_type == 'game' && $comment->game)
                                                {{ trans('app.game') }}:
                                                <a href="{{ action('GameController@show', $comment->game->id) }}">{{ $comment->game->title }}</a>
                                            @elseif($comment->content_type == 'news' && $comment->news)
                                                {{ trans('app.news') }}:
                                                <a href="{{ action('NewsController@show', $comment->news->id) }}">{{ $comment->news->title }}</a>
                                            @endif
                                        </span>
                                        @if($comment->vote_up == 1 and $comment->vote_down == 0)
                                            <span class='vote up'>{{ trans('app.rate_up') }}</span>
                                        @elseif($comment->vote_up == 0 and $comment->vote_down == 1)
                                            <span class='vote down'>{{ trans('app.rate_down') }}</span>
                                        @endif
                                    </div>
                                    <a href='{{ url('user', $comment->user_id) }}'
                                       class='user'>{{ $comment->name }}</a>
                                    {!! \App\Helpers\InlineBoxHelper::renderMarkdown($comment->comment_md, $comment->comment_html) !!}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection