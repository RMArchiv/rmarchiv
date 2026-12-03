@extends('layouts.app')
@section('pagetitle', $game->title.' - '.$game->subtitle)
@section('content')
    @if($game)
        @php
            $videoUrl = \App\Support\ExternalEmbed::youtube($game->youtube);
        @endphp
        <div class="container">
            <x-common.page-heading :title="$game->title" :description="$game->subtitle" :eyebrow="__('home.archive')" icon="fa-gamepad" class="rm-game-heading">
                <x-slot:actions>
                    <a class="btn {{ $releaseOverview['hasAvailable'] ? 'btn-primary' : 'btn-secondary' }}" href="#game-downloads"><i class="fa fa-download" aria-hidden="true"></i> {{ $releaseOverview['hasAvailable'] ? __('app.downloads') : __('release_overview.versions') }}</a>
                    @auth
                        <div class="dropdown">
                            <button type="button" class="btn btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fa fa-list" aria-hidden="true"></i> {{ __('app.userlist') }}
                            </button>
                            <div class="dropdown-menu dropdown-menu-end">
                                <a class="dropdown-item" href="{{ url('lists/create') }}">{{ __('app.create_userlist') }}</a>
                                @foreach(Auth::user()->userlists as $list)
                                    <form method="POST" action="{{ route('lists.add_game', [$list->id, $game->id]) }}" class="m-0">
                                        @csrf
                                        <button type="submit" class="dropdown-item">{{ $list->title }}</button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                        @can('manage-aliases')
                            <x-common.iconbutton icon="fa fa-tag" :href="route('archive-aliases.index', ['game', $game->id])">{{ __('aliases.manage') }}</x-common.iconbutton>
                        @endcan
                        @permission(('create-games'))
                            <x-common.iconbutton icon="fa fa-edit" :href="route('games.edit', ['game' => $game->id])">{{ __('app.edit') }}</x-common.iconbutton>
                        @endpermission
                    @endauth
                </x-slot:actions>
                {!! Breadcrumbs::render('game', $game) !!}
            </x-common.page-heading>
            <nav class="rm-game-section-nav" aria-label="{{ __('design.game_sections') }}">
                <a href="#game-overview">{{ __('app.information') }}</a>
                <a href="#game-downloads">{{ __('app.downloads') }}</a>
                <a href="#game-description">{{ __('app.description') }}</a>
                <a href="#game-contributions">{{ __('game_context.contributions') }}</a>
                <a href="#game-compatibility">{{ __('game_context.compatibility') }}</a>
                <a href="#game-related">{{ __('related_games.title') }}</a>
                <a href="#game-history">{{ __('history_ui.eyebrow') }}</a>
                <a href="#game-comments">{{ __('app.comments') }}</a>
            </nav>
            <div class="row">
                <div class="col-md-12">
                    <div class="row g-3 rm-game-overview rm-detail-section" id="game-overview" tabindex="-1">
                        <div class="col-lg-7">
                            <x-games.gallery :game="$game" :screenshots="$screenshots" :video-url="$videoUrl" :max-screenshot-count="$maxScreenshotCount" />

                        </div>
                        <div class="col-lg-5">
                            {{-- infos & stats --}}
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="card rm-game-information">
                                        <div class="card-header rm-game-panel-heading">
                                            {{ trans('app.information') }}

                                        </div>
                                        <x-games.information :game="$game" :votes="$gameVotes" :release-date="$releaseDate" :popularity="$popularity" />
                                    </div>
                                </div>
                                <div class="col-12 rm-detail-section" id="game-downloads" tabindex="-1">
                                    <x-games.releases :game="$game" :overview="$releaseOverview" />
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row g-3 mt-2">
                        <div class="col-lg-7 rm-detail-section" id="game-description" tabindex="-1">
                            {{-- spielbeschreibung --}}
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="card">
                                        <h2 class="card-header h5 mb-0">{{ trans('app.description') }}</h2>
                                        <div class="card-body rm-game-description">
                                            {!! Markdown::convertToHtml($game->desc_md) !!}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-5 rm-detail-section" id="game-contributions" tabindex="-1">
                            {{-- awards --}}
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="card">
                                        <h2 class="card-header h5 mb-0">{{ trans('app.awards') }}</h2>
                                        <ul class="list-group">
                                            @if(count($game?->awards ?? []) > 0)
                                                @foreach($game->awards as $aw)
                                                    <?php
                                                    if ($aw->place == 1) {
                                                        $icon = 'medal_gold.png';
                                                    } elseif ($aw->place == 2) {
                                                        $icon = 'medal_silver.png';
                                                    } elseif ($aw->place == 3) {
                                                        $icon = 'medal_bronze.png';
                                                    } else {
                                                        $icon = 'no';
                                                    }
                                                    ?>
                                                    <li class="list-group-item">
                                                        <img src="/assets/{{ $icon }}">({{ $aw->cat->year }}) {{ trans('app.place') }} {{ $aw->place }} - {{ $aw->page->title }}
                                                        <a href="{{ url('awards', $aw->award_cat_id) }}">{{ $aw->cat->title }} - {{ $aw->subcat->title }}</a>
                                                    </li>
                                                @endforeach
                                            @else
                                                <li class="list-group-item">
                                                    {{ trans('app.game_no_awards') }}
                                                </li>
                                            @endif
                                        </ul>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <div class="row">
                                        {{-- credits --}}
                                        <div class="col-md-12">
                                            <div class="card">
                                                <h2 class="card-header h5 mb-0">{{ trans('app.user_credits') }}</h2>
                                                <ul class="list-group">
                                                    @if ($game->credits->count() != 0)
                                                        @foreach ($game->credits as $cr)
                                                            <li class="list-group-item">
                                                                <a href='{{ url('users', $cr->user_id) }}' class='usera'
                                                                    title="{{ $cr->user->name }}"><img width="16px"
                                                                        src='//{{ config('app.avatar_path') }}?gender=male&id={{ $cr->user_id }}'
                                                                        alt="{{ $cr->user->name }}" class='avatar' />
                                                                </a>
                                                                <a href='{{ url('users', $cr->user_id) }}'
                                                                    class='user'>{{ $cr->user->name }}</a>
                                                                [{{ $cr->type->title }}]
                                                            </li>
                                                        @endforeach
                                                    @else
                                                        <li class="list-group-item">{{ trans('app.no_user_credits_added') }}
                                                        </li>
                                                    @endif
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>
                    <x-games.compatibility :game="$game" />
                    <x-games.related :games="$relatedGames" />
                    <x-games.history-preview :game="$game" :entries="$historyPreview" />
                    <div class="row mt-4">
                        <div class="col-md-12">
                            <div class="card">
                                <div class="card-header">{{ trans('app.popularity_helper') }}</div>
                                <div class="card-body">
                                    <p>{{ trans('app.use_the_popularity_helper') }}</p>
                                    <input class="form-control" type="text" aria-label="{{ __('app.popularity_helper') }}" value="{{ Request::fullUrl() }}" readonly>
                                </div>
                            </div>
                        </div>
                    </div>
                    <section id="game-comments" class="rm-detail-section" aria-label="{{ __('app.comments') }}" tabindex="-1">
                    @if($visibleComments->isNotEmpty())
                        <div class="row mt-4">
                            <div class="col-md-12">
                                <div class="card">
                                    <h2 class="card-header h5 mb-0">{{ trans('app.comments') }}</h2>
                                    <div class="card-body">
                                        @foreach($visibleComments as $comment)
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
                                                    <div class="media-heading d-flex gap-1">
                                                        <a href='{{ url('users', $comment->user_id) }}' title="{{ $comment->user->name }}">{{ $comment->user->name }}</a> -
                                                        {{ trans('app.posted_at') }} {{ $comment->created_at }}
                                                        <span class="float-end">
                                                            @include('reports._partials.report-button', [
                                                                'reportType' => 'comment',
                                                                'reportId' => $comment->id,
                                                                'reportLabel' => $game->title,
                                                            ])
                                                        </span>
                                                        @if($comment->vote_up == 1 and $comment->vote_down == 0)
                                                            <span class='d-flex align-items-center vote up'><img src='/assets/rate_up.gif' alt='{{ trans('app.rate_up') }}'/></span>
                                                        @elseif($comment->vote_up == 0 and $comment->vote_down == 1)
                                                            <span class='d-flex align-items-center vote down'><img src='/assets/rate_down.gif' alt='{{ trans('app.rate_down') }}'/></span>
                                                        @endif
                                                    </div>
                                                    {!! \App\Helpers\InlineBoxHelper::renderMarkdown($comment->comment_md, $comment->comment_html) !!}
                                                </div>


                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="row mt-4">
                            <div class="col-md-12">
                                <div class="card">
                                    <h2 class="card-header h5 mb-0">{{ trans('app.comments') }}</h2>
                                    <div class="card-body">
                                        {{ trans('app.no_comments_available') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                    <div class="row mt-4">
                        <div class="col-md-12">
                            <div class="card">
                                <h2 class="card-header h5 mb-0">{{ trans('app.comment_rules') }}</h2>
                                <div class="card-body">
                                    <ul class="mb-0">
                                        <li>{{ trans('app.comment_rule_1') }}</li>
                                        <li>{{ trans('app.comment_rule_2') }}</li>
                                        <li>{{ trans('app.comment_rule_3') }}</li>
                                        <li>{{ trans('app.comment_rule_4') }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-4">
                        <div class="col-md-12">
                            <div class="card">
                                <h2 class="card-header h5 mb-0">{{ trans('app.add_comment') }}</h2>
                                <div class="card-body">
                                    @can('create', [\App\Models\Comment::class, 'game'])
                                    <form method="POST" action="{{action('CommentController@add')}}">
                                        @csrf
                                    <input type="hidden" name='content_id' value="{{ $game->id }}">
                                    <input type="hidden" name='content_type' value="{{ 'game' }}">
                                    <div class='content'>
                                        @if(\App\Helpers\CheckRateableHelper::checkRateable('game', $game->id, Auth::id()) === true)
                                            <div id='prodvote' class="d-flex flex-wrap gap-3 p-3 bg-rm-back-alpha">
                                                <input type="hidden" class="d-none"/>
                                                <div class="fw-medium">{{ trans('app.rate_this_game') }} </div>
                                                <div>
                                                    <input class="form-check-input" type='radio' name='rating' id='ratingrulez' value='up'/>
                                                    <label for='ratingrulez'><img src='/assets/rate_up.gif' alt='{{ trans('app.rate_up') }}'/></label>
                                                </div>
                                                <div>
                                                    <input class="form-check-input" type='radio' name='rating' id='ratingsucks' value='down'/>
                                                    <label for='ratingsucks'><img src='/assets/rate_down.gif' alt='{{ trans('app.rate_down') }}'/></label>
                                                </div>
                                                <div>
                                                    <input class="form-check-input" type='radio' name='rating' id='ratingpig' value='neut' checked='checked'/>
                                                    <label class="w-4" for='ratingpig'>{{ trans('app.rating.dont_rate') }}</label>
                                                </div>

                                            </div>
                                        @endif

                                        @include('_partials.markdown_editor', ['uploadUrl' => route('attachment.content', ['context' => 'comment'], false)])
                                        <p class="form-text">{{ __('content_media.comment_help') }}</p>

                                        <div><a href='/?page=faq#markdown'>{{ trans('app.markdown_is_usable_here') }}</a>
                                        </div>
                                    </div>
                                    <div class='foot mt-1'>
                                        <button class="btn btn-primary" id='submit'>{{ trans('app.submit') }}</button>
                                    </div>
                                    </form>
                                    @else
                                        {{ trans('app.your_permissions_are_too_low') }}
                                    @endcan
                                </div>
                            </div>
                        </div>
                    </div>
                    </section>
                </div>
            </div>

        </div>
    @else
        <h1>{{ trans('app.game_does_not_exist') }}</h1>
    @endif
@endsection
