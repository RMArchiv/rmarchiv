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
                    <a class="btn btn-primary" href="#game-downloads"><i class="fa fa-download" aria-hidden="true"></i> {{ __('app.downloads') }}</a>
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
                        @permission(('create-games'))
                            <x-common.iconbutton icon="fa fa-history" :href="route('history.game.index', ['id' => $game->id])">{{ __('design.game_history') }}</x-common.iconbutton>
                            <x-common.iconbutton icon="fa fa-edit" :href="route('games.edit', ['game' => $game->id])">{{ __('app.edit') }}</x-common.iconbutton>
                        @endpermission
                    @endauth
                </x-slot:actions>
                {!! Breadcrumbs::render('game', $game) !!}
            </x-common.page-heading>
            <nav class="rm-game-section-nav" aria-label="{{ __('design.game_sections') }}">
                <a href="#game-overview">{{ __('app.information') }}</a>
                <a href="#game-description">{{ __('app.description') }}</a>
                <a href="#game-downloads">{{ __('app.downloads') }}</a>
                <a href="#game-comments">{{ __('app.comments') }}</a>
            </nav>
            <div class="row">
                <div class="col-md-12">
                    <div class="row g-3 rm-game-overview" id="game-overview">
                        <div class="col-lg-7">
                            {{-- screenshots --}}
                            @if($hasForbiddenFiles)
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="card text-white bg-danger">
                                        <div class="card-header">{{ __('design.download_unavailable') }}</div>
                                        <div class="card-body">
                                            <h2 class="h5 card-title">{{ __('design.withdrawn_files') }}</h2>
                                            <p class="card-text">{{ __('design.withdrawn_files_help') }}</p>
                                            <ul class="mb-0">
                                                @foreach($game->gamefiles as $f)
                                                    @if($f->forbidden == 1)
                                                        <li>{{ $f->gamefiletype->title }} - {{ $f->release_version }}: {{ $f->reason }}</li>
                                                    @endif
                                                @endforeach
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @endif
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="card">
                                        <div class="card-body">
                                            <div id="screenshot-carousel-fade" class="carousel w-100 h-100 slide carousel-fade">
                                                @if(count($screenshots) > 0)
                                                <div class="carousel-content-container position-relative">
                                                    <div class="carousel-inner">
                                                        @for($i = 1; $i <= count($screenshots); $i++)
                                                            <div class="{{'carousel-item ' . ($i==1 ? 'active':'')}}">
                                                                <img onerror="this.onerror=null; this.src='/assets/no_image.png'"  class="d-block w-100 rm-feature-preview" width="960" height="720" @if($i > 1) loading="lazy" @endif decoding="async" src='{{ route('screenshot.preview', [$game->id, $i, 960]) }}'
                                                                            alt="{{ __('design.gallery_image', ['number' => $i]) }}"/>
                                                            <div class="mt-2 d-flex gap-2">
                                                                <x-common.iconbutton showtextfrom="lg" icon="fa fa-expand" :href="route('screenshot.show', [$game->id, $i, $i])">{{ trans('app.show_original_size') }}</x-common.iconbutton>
                                                                @permission('create-game-screenshots')
                                                                    <x-common.iconbutton showtextfrom="lg" icon="fa fa-upload" :href="route('screenshot.create', [$game->id, $i])">{{ $i==1 ? trans('app.upload.replace.titlescreen') : trans('app.upload.replace.screenshot')}}</x-common.iconbutton>
                                                                @endpermission
                                                            </div>
                                                        </div>
                                                        @endfor
                                                    @if($videoUrl)
                                                            <div class="carousel-item w-100 h-fit">
                                                                <x-common.external-embed provider="YouTube" :url="$videoUrl" />
                                                            </div>
                                                    @endif
                                                    </div>
                                                    @if(count($screenshots) > 1 || $videoUrl)
                                                        <button class="carousel-control-prev" style="max-height: 90%" type="button" data-bs-target="#screenshot-carousel-fade" data-bs-slide="prev">
                                                            <span style="text-shadow: 0px 0px 10px rgba(0, 0, 0, 1);" class="bg-black w-auto rounded-pill p-1  fa fa-arrow-left" aria-hidden="true"></span>
                                                            <span class="visually-hidden">{{ __('design.previous_image') }}</span>
                                                        </button>
                                                        <button class="carousel-control-next" style="max-height: 90%" type="button" data-bs-target="#screenshot-carousel-fade" data-bs-slide="next">
                                                            <span style="text-shadow: 0px 0px 10px rgba(0, 0, 0, 1);" class="bg-black w-auto rounded-pill p-1  fa fa-arrow-right" aria-hidden="true"></span>
                                                            <span class="visually-hidden">{{ __('design.next_image') }}</span>
                                                        </button>
                                                    @endif
                                                </div>
                                                @else
                                                <img class="d-block w-100 rm-feature-preview" width="960" height="720" decoding="async" src='{{ route('screenshot.preview', [$game->id, 1, 960]) }}'
                                                    alt='{{ trans('app.titlescreen') }}' title='{{ trans('app.titlescreen') }}'/>
                                                    @if($videoUrl)
                                                        <x-common.external-embed provider="YouTube" :url="$videoUrl" />
                                                    @endif
                                                @endif
                                                <div class="rm-game-thumbnails">
                                                    @for($i = 1; $i <= count($screenshots); $i++)
                                                        <button type="button" data-bs-target="#screenshot-carousel-fade" data-bs-slide-to="{{$i-1}}"  class="rm-game-thumbnail carousel-control {{' ' . ($i==1 ? 'active':'')}} btn btn-link p-0">
                                                            <img  onerror="this.onerror=null; this.src='/assets/no_image.png'" class="w-100 d-block rm-gallery-preview" width="240" height="180" loading="lazy" decoding="async" src='{{ route('screenshot.preview', [$game->id, $i, 240]) }}'
                                                                        alt="{{ __('design.gallery_image', ['number' => $i]) }}"/>
                                                        </button>
                                                    @endfor
                                                    @if($videoUrl && count($screenshots) > 0)
                                                        <button type="button" aria-label="{{ trans('app.trailer') }}" data-bs-target="#screenshot-carousel-fade" data-bs-slide-to="{{count($screenshots)}}"  class="rm-game-thumbnail position-relative d-flex align-items-center justify-content-center btn btn-secondary">
                                                        <i class="fa fa-video fs-4"></i>
                                                        </button>
                                                    @endif

                                                    @if(count($screenshots) < $maxScreenshotCount)
                                                        @permission('create-game-screenshots')
                                                        <a href="{{ route('screenshot.create', [$game->id, count($screenshots)+1]) }}" aria-label="{{ __('app.upload.titlescreen') }}" class="rm-game-thumbnail position-relative d-flex align-items-center justify-content-center btn btn-secondary">
                                                            <i class="fa fa-image fs-4"></i>
                                                            <div class="w-100 h-100 position-absolute top-0">
                                                            <div style="width:12px; height:13px" class="me-1 end-0 bg-black fs-4 position-absolute">
                                                            </div>
                                                            <i style="font-size:15px !important" class="end-0 text-white fs-4 fa fa-square-plus position-absolute"></i>
                                                            </div>
                                                        </a>
                                                        @endpermission
                                                    @endif

                                                    @if(Auth::check() && !$videoUrl)
                                                        @can('update', $game)
                                                        <a href="{{ route('games.edit', ['game' => $game->id]) }}#trailer" aria-label="{{ __('app.trailer') }}" class="rm-game-thumbnail position-relative d-flex align-items-center justify-content-center btn btn-secondary">
                                                        <i class="fa fa-video fs-4"></i>
                                                            <div class="w-100 h-100 position-absolute top-0">
                                                            <div style="width:12px; height:13px" class="me-1 end-0 bg-black fs-4 position-absolute">
                                                            </div>
                                                            <i style="font-size:15px !important" class="end-0 text-white fs-4 fa fa-square-plus position-absolute"></i>
                                                            </div>
                                                        </a>
                                                        @endcan
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                        <div class="col-lg-5">
                            {{-- infos & stats --}}
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="card rm-game-information">
                                        <div class="card-header rm-game-panel-heading">
                                            {{ trans('app.information') }}

                                            {{-- Preserve the existing player entry condition; server policy remains authoritative. --}}
                                            @if(Auth::check() && $game->maker_id == 2 && $game->gamefiles->isNotEmpty() && (int) $game->gamefiles->first()->forbidden === 0)
                                                @can('play', $game->gamefiles->first())
                                                <x-common.iconbutton class="btn-primary" icon="fa fa-gamepad" :href="$game->maker_id == 6 ? action('PlayerMvController@index', $game->gamefiles->first()->id) : action('Player2kController@index', $game->gamefiles->first()->id)">{{ __('app.play_in_browser') }}</x-common.iconbutton>
                                                @endcan
                                            @endif

                                        </div>
                                        <x-games.information :game="$game" :votes="$gameVotes" :release-date="$releaseDate" :popularity="$popularity" />
                                    </div>
                                </div>
                                <div class="col-12" id="game-downloads">
                                    <div class="card rm-game-downloads">
                                        <div class="card-header">
                                            {{ trans('app.downloads') }}
                                        </div>
                                        <ul class="list-group">
                                            @forelse($game->gamefiles as $f)
                                                    <li class="list-group-item small">
                                                        @if($f->language)
                                                            <small class="me-4 position-relative">
                                                                <img class="pe-1 position-absolute top-0" src="/assets/lng/16/{{ strtoupper($f->language->short) }}.png" title="{{ $f->language->name }}">
                                                            </small>
                                                        @endif
                                                        {{-- mobile/medium/fullwidth --}}
                                                        <small class="me-1 d-inline-block d-lg-none fw-normal py-1" title="{{date("Y-m-d", mktime(0, 0, 0, $f->release_month, $f->release_day, $f->release_year))}}">{{date("Y-m-d", mktime(0, 0, 0, $f->release_month, $f->release_day, $f->release_year))}}</small>
                                                        <small class="me-1 d-none d-xxl-inline-block fw-normal py-1" title="{{date("Y-m-d", mktime(0, 0, 0, $f->release_month, $f->release_day, $f->release_year))}}">{{date("Y-m-d", mktime(0, 0, 0, $f->release_month, $f->release_day, $f->release_year))}}</small>
                                                        <small class="me-1 d-none d-xxl-none d-lg-inline-block fw-normal py-1" title="{{date("Y-m-d", mktime(0, 0, 0, $f->release_month, $f->release_day, $f->release_year))}}">{{date("Y-m", mktime(0, 0, 0, $f->release_month, $f->release_day, $f->release_year))}}</small>
                                                        <span class="badge float-end">{{ $f->downloadcount }}</span>

                                                        @if($f->forbidden == 0)
                                                            <a href="{{ url('games/download', [$f->id, time()]) }}" class="down_l rm-game-download-link"><i class="fa fa-download" aria-hidden="true"></i>
                                                                {{ $f->gamefiletype->title }} - {{ $f->release_version }}
                                                            </a>
                                                        @else
                                                            {{ $f->gamefiletype->title }} - {{ $f->release_version }} <x-common.status-badge state="forbidden" :label="__('design.download_unavailable')" />
                                                        @endif
                                                </li>
                                            @empty
                                                <li class="list-group-item">{{ __('app.no_gamefile_available') }}</li>
                                            @endforelse
                                        </ul>
                                        <div style="height: 1px" class="bg-secondary"></div>
                                        <div class="px-3 py-2">
                                            <a href="{{ action('GameFileController@create', $game->id) }}">{{ trans('app.gamefile_list_and_add') }}</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row g-3 mt-2">
                        <div class="col-lg-7" id="game-description">
                            {{-- spielbeschreibung --}}
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="card">
                                        <div class="card-header">{{ trans('app.description') }}</div>
                                        <div class="card-body rm-game-description">
                                            {!! Markdown::convertToHtml($game->desc_md) !!}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-5">
                            {{-- awards --}}
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="card">
                                        <div class="card-header">{{ trans('app.awards') }}</div>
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
                                                <div class="card-header">{{ trans('app.user_credits') }}</div>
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
                    <div id="game-comments"></div>
                    @if($visibleComments->isNotEmpty())
                        <div class="row mt-4">
                            <div class="col-md-12">
                                <div class="card">
                                    <div class="card-header">{{ trans('app.comments') }}</div>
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
                    @else
                        <div class="row mt-4">
                            <div class="col-md-12">
                                <div class="card">
                                    <div class="card-header">{{ trans('app.comments') }}</div>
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
                                <div class="card-header">{{ trans('app.comment_rules') }}</div>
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
                                <div class="card-header">{{ trans('app.add_comment') }}</div>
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
                </div>
            </div>

        </div>
    @else
        <h1>{{ trans('app.game_does_not_exist') }}</h1>
    @endif
@endsection
