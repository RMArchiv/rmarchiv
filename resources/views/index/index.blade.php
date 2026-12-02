@extends('layouts.app')
@section('pagetitle', trans('app.home'))
@section('content')
    <div class="container-fluid rm-home">
        <section class="rm-home-hero" aria-labelledby="rm-home-title">
            <div class="rm-home-intro">
                <h1 id="rm-home-title">{{ __('home.title') }}</h1>
                <p>{{ __('home.description') }}</p>
            </div>
            <div class="rm-home-actions">
                <a class="btn btn-primary" href="{{ url('/games') }}">{{ __('home.explore') }}</a>
                <a class="btn btn-secondary" href="#rm-global-term">{{ __('home.search') }}</a>
            </div>
        </section>

        <div class="rm-home-layout">
            <div class="rm-home-discovery">
                @if(($widgets['cdc'] && $cdc?->game) || $randomgame)
                    <div class="rm-home-featured">
                        @if($widgets['cdc'] && $cdc?->game)
                            @include('index._partials.cdc')
                        @endif
                        @if($randomgame)
                            @include('index._partials.randomgame')
                        @endif
                    </div>
                @endif

                @if($widgets['news'] && $news->isNotEmpty())
                    @include('index._partials.news')
                @endif

                @if($widgets['latestadded'] && $latestadded->isNotEmpty())
                    @include('index._partials.latestadded')
                @endif
                @if($widgets['latestreleased'] && $latestreleased->isNotEmpty())
                    @include('index._partials.latestreleased')
                @endif
                @if(($widgets['topmonth'] && $topmonth->isNotEmpty()) || ($widgets['topalltime'] && $topalltime->isNotEmpty()))
                    <div class="rm-home-rankings @if($widgets['topmonth'] && $topmonth->count() <= 2 && $topmonth->isNotEmpty() && $widgets['topalltime'] && $topalltime->isNotEmpty()) rm-home-rankings-compact @endif">
                        @if($widgets['topmonth'] && $topmonth->isNotEmpty())
                            @include('index._partials.game-grid', ['games' => $topmonth, 'heading' => __('app.top_of_the_month'), 'sectionId' => 'rm-home-month'])
                        @endif
                        @if($widgets['topalltime'] && $topalltime->isNotEmpty())
                            @include('index._partials.game-grid', ['games' => $topalltime, 'heading' => __('app.alltime_top_widget'), 'sectionId' => 'rm-home-classics'])
                        @endif
                    </div>
                @endif
            </div>

            <aside class="rm-home-community" aria-labelledby="rm-home-community-title">
                <h2 id="rm-home-community-title">{{ __('navigation.community') }}</h2>
                @if(($widgets['board'] && $threads->isNotEmpty()) || $widgets['shoutbox'])
                    <div class="rm-home-community-grid">
                        @if($widgets['board'] && $threads->isNotEmpty())
                            @include('index._partials.board')
                        @endif
                        @if($widgets['shoutbox'])
                            @include('index._partials.shoutbox')
                        @endif
                    </div>
                @endif

                <div class="rm-home-community-extras">
                    @if($widgets['tags'] && $tagCloudHtml)
                        @include('index._partials.tagcloud')
                    @endif
                    @if($widgets['stats'])
                        @include('index._partials.stats')
                    @endif
                    @if($widgets['obyx'] && $topusers->isNotEmpty())
                        @include('index._partials.topusers')
                    @endif
                    <div class="rm-home-community-links">
                        @include('index._partials.partner')
                        @include('index._partials.nextparty')
                        @include('index._partials.welike')
                        <div class="card">
                            <div class="card-body">
                                <x-common.external-embed provider="Discord" :url="\App\Support\ExternalEmbed::DISCORD" />
                            </div>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
@endsection
