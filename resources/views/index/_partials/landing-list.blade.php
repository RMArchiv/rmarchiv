<section class="rm-landing-panel" aria-labelledby="{{ $sectionId }}">
    <div class="rm-landing-panel-heading">
        <h2 id="{{ $sectionId }}"><i class="fa {{ $icon }}" aria-hidden="true"></i> {{ $heading }}</h2>
        <a href="{{ $browseUrl }}">{{ __('home.view_all') }}</a>
    </div>
    <ul class="rm-landing-rows">
        @foreach($games as $game)
            <li><a class="rm-landing-row-link" href="{{ url('games', $game->id) }}">
                <span class="rm-landing-thumb">@include('index._partials.landing-image', ['game' => $game, 'size' => 240, 'eager' => false])</span>
                <span><strong>{{ $game->title }}</strong><small>{{ $game->maker?->title }} @if($game->release_date && preg_match('/^[1-9][0-9]{3}-/', $game->release_date)) · {{ substr($game->release_date, 0, 4) }} @endif</small></span>
                <i class="fa fa-chevron-right" aria-hidden="true"></i>
            </a></li>
        @endforeach
    </ul>
</section>
