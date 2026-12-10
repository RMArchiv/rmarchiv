@php
    $file = $game->gamefiles->first(fn ($file) => !$file->trashed() && (int) $file->forbidden === 0);
    $title = $game->title.($game->subtitle ? ' – '.$game->subtitle : '');
    $release = $game->catalogReleaseDate();
@endphp
<span class="rm-inline-game card d-block my-2" data-inline-game="{{ $game->id }}">
    <span class="card-body d-block p-2">
        <a class="rm-inline-game-main d-flex flex-wrap align-items-start gap-2 text-decoration-none" href="{{ route('games.show', $game->id) }}">
            <img class="rm-inline-game-cover rounded" width="100" height="75" loading="lazy" decoding="async" src="{{ route('screenshot.preview', [$game->id, 1, 240]) }}" alt="">
            <span class="rm-inline-game-text d-block">
                <strong class="d-block">{{ $title }}</strong>
                @if($file?->gamefiletype)
                    <span class="d-inline-block small">{{ $file->gamefiletype->title }}</span>
                @endif
                @if($game->language)
                    <span class="d-inline-block small">{{ $game->language->name }}</span>
                @endif
                @if($game->cdcs->isNotEmpty())
                    <span class="d-inline-block small"><img src="/assets/cdc.png" alt=""> {{ __('app.coupdecoeur') }}</span>
                @endif
                @if($game->desc_md)
                    <span class="d-block small mt-1">{{ \Illuminate\Support\Str::limit($game->desc_md, 320) }}</span>
                @endif
            </span>
        </a>
        <span class="d-flex flex-wrap gap-2 small mt-2">
            @if($game->maker)
                <a href="{{ route('maker.show', $game->maker->id) }}">{{ $game->maker->title }}</a>
            @endif
            @foreach($game->catalogDevelopers->unique('id') as $developer)
                <a href="{{ url('developer', $developer->id) }}">{{ $developer->name }}</a>
            @endforeach
            @if($release)
                <span>{{ __('app.release_date') }}: {{ $release }}</span>
            @endif
            <span>{{ __('app.addition_date') }}: {{ \Carbon\Carbon::parse($game->created_at)->diffForHumans() }}</span>
            <span>{{ __('app.rate_up') }}: {{ $game->voteup ?? 0 }} · {{ __('app.rate_down') }}: {{ $game->votedown ?? 0 }}</span>
            <span>{{ __('forum_game_preview.rating') }}: {{ number_format((float) $game->avg, 2) }}</span>
            <span>{{ __('app.comments') }}: {{ $game->comments ?? 0 }}</span>
        </span>
        @if($game->tags->contains(fn ($relation) => $relation->tag !== null))
            <span class="d-flex flex-wrap gap-2 small mt-2">
                @foreach($game->tags->filter(fn ($relation) => $relation->tag !== null)->unique('tag_id') as $tag)
                    <a href="{{ action('TaggingController@showGames', [$tag->tag_id]) }}">{{ $tag->tag->title }}</a>
                @endforeach
            </span>
        @endif
    </span>
</span>
