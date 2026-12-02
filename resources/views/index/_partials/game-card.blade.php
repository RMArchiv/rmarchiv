<article class="rm-home-game-card rm-landing-game-card">
    <a class="rm-home-game-link" href="{{ url('games', $game->id) }}">
        @include('index._partials.landing-image', ['game' => $game, 'size' => 240, 'eager' => false])
        <span class="rm-landing-game-copy">
            <strong>{{ $game->title }}</strong>
            @if($game->subtitle)<small>{{ $game->subtitle }}</small>@endif
            @if($game->maker)<small>{{ $game->maker->title }}</small>@endif
        </span>
    </a>
</article>
