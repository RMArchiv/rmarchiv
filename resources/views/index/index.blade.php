@extends('layouts.app')
@section('pagetitle', trans('app.home'))
@section('content')
    <div class="rm-landing">
        <section class="rm-landing-hero" aria-labelledby="rm-home-title">
            <div class="rm-landing-intro">
                <span class="rm-landing-kicker"><i class="fa fa-gamepad" aria-hidden="true"></i> RPG Maker · RMArchiv</span>
                <h1 id="rm-home-title">{{ __('home.title') }}</h1>
                <p>{{ __('home.description') }}</p>
                <div class="rm-home-actions">
                    <a class="rm-landing-primary" href="{{ url('/games') }}">{{ __('home.explore') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
                    <a class="rm-landing-secondary" href="#rm-global-term"><i class="fa fa-search" aria-hidden="true"></i> {{ __('home.search') }}</a>
                    @if($featured)
                        <a class="rm-landing-secondary" href="{{ route('home.random') }}" data-home-random-action><i class="fa fa-shuffle" aria-hidden="true"></i> {{ __('home.random_discovery') }}</a>
                    @endif
                </div>
                @if($widgets['stats'])
                    <dl class="rm-landing-stats">
                        <div><dt>{{ __('app.games') }}</dt><dd>{{ \Illuminate\Support\Number::format($stats_gamecount, locale: app()->getLocale()) }}</dd></div>
                        <div><dt>{{ __('app.gamefiles') }}</dt><dd>{{ \Illuminate\Support\Number::format($stats_filecount, locale: app()->getLocale()) }}</dd></div>
                        <div><dt>{{ __('app.games_downloaded') }}</dt><dd>{{ \Illuminate\Support\Number::format($stats_downloadcount, locale: app()->getLocale()) }}</dd></div>
                    </dl>
                    <p class="rm-landing-stats-note">{{ __('home.public_archive') }} · <a href="{{ url('/stats') }}">{{ __('home.view_statistics') }}</a></p>
                @endif
            </div>
            @if($featured)
                <section class="rm-landing-spotlight" aria-labelledby="{{ $cdc ? 'rm-home-featured' : 'rm-home-random' }}">
                    <a class="rm-landing-spotlight-image" href="{{ url('games', $featured->id) }}" aria-label="{{ $featured->title }}">
                        @include('index._partials.landing-image', ['game' => $featured, 'size' => 480, 'eager' => true])
                    </a>
                    <div class="rm-landing-spotlight-copy">
                        <span id="{{ $cdc ? 'rm-home-featured' : 'rm-home-random' }}" class="rm-landing-kicker"><i class="fa {{ $cdc ? 'fa-star' : 'fa-compass' }}" aria-hidden="true"></i> {{ $cdc ? __('app.coupdecoeur') : __('app.random_game') }}</span>
                        <h2><a href="{{ url('games', $featured->id) }}">{{ $featured->title }}</a></h2>
                        <div class="rm-landing-spotlight-meta">
                            @if($featured->maker)<span>{{ $featured->maker->title }}</span>@endif
                            @if($featured->language)<span>{{ $featured->language->name }}</span>@endif
                        </div>
                        <a class="rm-landing-text-link" href="{{ url('games', $featured->id) }}">{{ __('home.game_details') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                </section>
            @else
                <div class="rm-landing-empty-art" aria-hidden="true"><i class="fa fa-gamepad"></i></div>
            @endif
        </section>

        <nav class="rm-landing-shortcuts" aria-label="{{ __('home.explore_archive') }}">
            @foreach([
                ['path' => '/makers', 'icon' => 'fa-cubes', 'title' => 'app.makers', 'description' => 'home.makers_desc'],
                ['path' => '/resources', 'icon' => 'fa-folder-open', 'title' => 'app.resources', 'description' => 'home.resources_desc'],
                ['path' => '/developer', 'icon' => 'fa-code', 'title' => 'app.developers', 'description' => 'home.developers_desc'],
            ] as $shortcut)
                <a href="{{ url($shortcut['path']) }}">
                    <span class="rm-landing-shortcut-icon"><i class="fa {{ $shortcut['icon'] }}" aria-hidden="true"></i></span>
                    <span><strong>{{ __($shortcut['title']) }}</strong><small>{{ __($shortcut['description']) }}</small></span>
                    <i class="fa fa-chevron-right rm-landing-chevron" aria-hidden="true"></i>
                </a>
            @endforeach
        </nav>

        <div class="rm-home-discovery">
            @if($latestadded->isNotEmpty())
                <section class="rm-landing-section" aria-labelledby="rm-home-added">
                    <div class="rm-landing-heading">
                        <div><span class="rm-landing-kicker">{{ __('home.archive') }}</span><h2 id="rm-home-added">{{ __('home.new_in_archive') }}</h2></div>
                        <a class="rm-landing-text-link" href="{{ url('/games/index/created_at/desc') }}">{{ __('home.view_all') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                    <div class="rm-landing-game-grid">
                        @foreach($latestadded as $game)
                            @include('index._partials.game-card', ['game' => $game])
                        @endforeach
                    </div>
                </section>
            @endif

            @if($latestreleased->isNotEmpty() || $topalltime->isNotEmpty() || $hiddenGems->isNotEmpty() || $historical)
                <div class="rm-landing-pair">
                    @if($latestreleased->isNotEmpty())
                        @include('index._partials.landing-list', ['games' => $latestreleased, 'sectionId' => 'rm-home-releases', 'heading' => __('home.latest_releases'), 'browseUrl' => url('/games/index/release_date/desc'), 'icon' => 'fa-calendar'])
                    @endif
                    @if($topalltime->isNotEmpty())
                        @include('index._partials.landing-list', ['games' => $topalltime, 'sectionId' => 'rm-home-classics', 'heading' => __('home.popular'), 'browseUrl' => url('/games/index/avg/desc'), 'icon' => 'fa-star'])
                    @endif
                    @if($hiddenGems->isNotEmpty())
                        <section class="rm-landing-panel" aria-labelledby="rm-home-hidden-gems">
                            <div class="rm-landing-panel-heading">
                                <h2 id="rm-home-hidden-gems"><i class="fa fa-compass" aria-hidden="true"></i> {{ __('home.hidden_gems') }}</h2>
                            </div>
                            <p class="small text-muted">{{ __('home.hidden_gems_description') }}</p>
                            <ul class="rm-landing-rows">
                                @foreach($hiddenGems as $game)
                                    <li><a class="rm-landing-row-link" href="{{ url('games', $game->id) }}" data-home-hidden-gem>
                                        <span class="rm-landing-thumb">@include('index._partials.landing-image', ['game' => $game, 'size' => 240, 'eager' => false])</span>
                                        <span><strong>{{ $game->title }}</strong><small>{{ $game->maker?->title }} · +{{ $game->voteup }} / −{{ $game->votedown ?? 0 }}</small></span>
                                        <i class="fa fa-chevron-right" aria-hidden="true"></i>
                                    </a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                    @if($historical)
                        @include('index._partials.historical-release')
                    @endif
                </div>
            @endif
        </div>

        <section class="rm-home-community rm-landing-section" aria-labelledby="rm-home-community-title">
            <div class="rm-landing-heading">
                <div><span class="rm-landing-kicker">{{ __('home.community_kicker') }}</span><h2 id="rm-home-community-title">{{ __('home.community_title') }}</h2></div>
                <a class="rm-landing-text-link" href="{{ url('/board') }}">{{ __('app.board') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
            </div>
            @if($news->isNotEmpty() || $threads->isNotEmpty())
                <div class="rm-landing-pair">
                    @if($news->isNotEmpty())
                        @include('index._partials.news')
                    @endif
                    @if($threads->isNotEmpty())
                        <section class="rm-landing-panel" aria-labelledby="rm-home-forum">
                            <div class="rm-landing-panel-heading"><h3 id="rm-home-forum"><i class="fa fa-comments" aria-hidden="true"></i> {{ __('home.forum_activity') }}</h3><a href="{{ url('/board') }}">{{ __('home.view_all') }}</a></div>
                            <ul class="rm-landing-rows">
                                @foreach($threads as $thread)
                                    <li><a href="{{ isset($firstUnreadPosts[$thread->id]) ? \App\Models\BoardPost::permalink($thread->id, $firstUnreadPosts[$thread->id]) : route('board.thread.show', $thread->id) }}" @class(['rm-landing-row-link', 'fw-bold' => in_array($thread->id, $unreadThreadIds, true)])>
                                        <span><strong>{{ $thread->title }}</strong><small>{{ $thread->cat?->title }} @if($thread->last_user) · {{ $thread->last_user->name }} @endif @isset($firstUnreadPosts[$thread->id]) · {{ __('forum_read.first') }} @endisset</small></span>
                                        <i class="fa fa-chevron-right" aria-hidden="true"></i>
                                    </a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </div>
            @endif
            @can('viewAny', \App\Models\Event::class)
                <section class="rm-landing-panel mb-3" aria-labelledby="rm-home-events">
                    <div class="rm-landing-panel-heading">
                        <h3 id="rm-home-events"><i class="fa fa-calendar" aria-hidden="true"></i> {{ __('events.title') }}</h3>
                        <a href="{{ route('events') }}">{{ __('home.view_all') }}</a>
                    </div>
                    <ul class="rm-landing-rows">
                        @forelse($upcomingEvents as $event)
                            <li><a class="rm-landing-row-link" href="{{ route('events.show', $event->id) }}">
                                <span><strong>{{ $event->title }}</strong><small>{{ \Carbon\Carbon::parse($event->start_date)->locale(app()->getLocale())->isoFormat('LLL') }} · {{ __('events.registration_'.$event->registrationStatus()) }}</small></span>
                                <i class="fa fa-chevron-right" aria-hidden="true"></i>
                            </a></li>
                        @empty
                            <li class="p-3 text-muted">{{ __('events.no_upcoming') }} <a href="{{ route('events.create') }}">{{ __('events.create') }}</a></li>
                        @endforelse
                    </ul>
                </section>
            @endcan
            <div class="rm-landing-community-actions">
                <a href="{{ url('/shoutbox') }}"><i class="fa fa-comment" aria-hidden="true"></i> {{ __('app.shoutbox_widget_title') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
                <a href="{{ url('/cdc') }}"><i class="fa fa-heart" aria-hidden="true"></i> {{ __('app.coupdecoeur') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
                <a href="{{ url('/awards') }}"><i class="fa fa-trophy" aria-hidden="true"></i> {{ __('app.awards') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
                @guest
                    <a href="{{ url('/register') }}"><i class="fa fa-user-plus" aria-hidden="true"></i> {{ __('home.join') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></a>
                @endguest
            </div>
            @if($widgets['shoutbox'])
                <details class="rm-landing-disclosure" @if($errors->has('shout')) open @endif>
                    <summary>{{ __('home.open_shoutbox') }}</summary>
                    @include('index._partials.shoutbox')
                </details>
            @endif
            <details class="rm-landing-disclosure">
                <summary>Discord</summary>
                <x-common.external-embed provider="Discord" :url="\App\Support\ExternalEmbed::DISCORD" />
            </details>
        </section>
    </div>
@endsection
