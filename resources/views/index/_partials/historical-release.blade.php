<section class="rm-landing-panel" aria-labelledby="rm-home-history">
    <div class="rm-landing-panel-heading">
        <h2 id="rm-home-history"><i class="fa fa-clock-rotate-left" aria-hidden="true"></i> {{ $historical['anniversary'] ? trans_choice('home.anniversary', $historical['years'], ['count' => $historical['years']]) : __('home.historical_find') }}</h2>
        <a href="{{ url('/games/index/release_date/asc') }}">{{ __('home.view_all') }}</a>
    </div>
    @php
        $game = $historical['game'];
        $date = \Carbon\Carbon::parse($game->release_date);
    @endphp
    <ul class="rm-landing-rows">
        <li><a class="rm-landing-row-link" href="{{ url('games', $game->id) }}">
            <span class="rm-landing-thumb">@include('index._partials.landing-image', ['game' => $game, 'size' => 240, 'eager' => false])</span>
            <span>
                <strong>{{ $game->title }}</strong>
                <small>{{ __('home.recorded_release') }} <time datetime="{{ $date->toDateString() }}">{{ $date->locale(app()->getLocale())->isoFormat('LL') }}</time></small>
            </span>
            <i class="fa fa-chevron-right" aria-hidden="true"></i>
        </a></li>
    </ul>
</section>
