<article class="rm-home-game-card">
    <a class="rm-home-game-link" href="{{ url('games', $game->id) }}">
        <img class="rm-home-game-image" src="{{ route('screenshot.preview', [$game->id, 1, ($featured ?? false) ? 480 : 240]) }}"
            width="{{ ($featured ?? false) ? 480 : 240 }}" height="{{ ($featured ?? false) ? 360 : 180 }}"
            @unless($featured ?? false) loading="lazy" @endunless decoding="async" alt="">
        <span class="rm-home-game-name">
            {{ $game->title }}
            @if($game->subtitle)
                <small>{{ $game->subtitle }}</small>
            @endif
        </span>
    </a>
    <div class="rm-home-game-meta">
        @if($game->maker)
            <a href="{{ route('maker.show', $game->maker->id) }}">{{ $game->maker->title }}</a>
        @endif
        @if($game->language)
            <span>{{ $game->language->name }}</span>
        @endif
        @if($type = $game->gamefiles->first()?->gamefiletype)
            <span>{{ $type->title }}</span>
        @endif
        @if($game->catalogDevelopers->isNotEmpty())
            <span><x-util.devlinks :developers="$game->catalogDevelopers" /></span>
        @endif
    </div>
</article>
