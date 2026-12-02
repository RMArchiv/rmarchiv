<li class="list-group-item media" style="margin-top: 0px;">
    <a class="float-end" href="{{ url('games', $game->id) }}">
        <span class="badge">{{ trans('app.comments') }}: {{ $game->comments }}</span>
    </a>
    <a class="float-start" href="{{ url('games', $game->id) }}">
        <img width="100px" class="me-3" src='{{ route('screenshot.show', [$game->id, 1]) }}'
            alt='{{ trans('app.titlescreen') }}' title='{{ trans('app.titlescreen') }}' />
    </a>
    <div class="thread-info">
        <div class="media-heading d-flex align-items-center">
            @if ($game->gamefiles->first()?->gamefiletype)
                <span class='typeiconlist'>
                    <span class='typei type_{{ $game->gamefiles->first()->gamefiletype->short }}'
                        title='{{ $game->gamefiles->first()->gamefiletype->title }}'>{{ $game->gamefiles->first()->gamefiletype->title }}</span>
                </span>
            @endif
            @if($game->maker)
                <span class="platformiconlist me-1">
                    <a href="{{ route('maker.show', $game->maker->id) }}">
                        <span class="typei type_{{ $game->maker->short }}" title="{{ $game->maker->title }}">{{ $game->maker->title }}</span>
                    </a>
                </span>
            @endif
            <a href='{{ url('games', $game->id) }}'>
                {{ $game->title }}
                @if ($game->subtitle)
                    <small> - {{ $game->subtitle }}</small>
                @endif
                @if($game->language)
                    <span><img src="/assets/lng/16/{{ strtoupper($game->language->short) }}.png"
                            title="{{ $game->language->name }}" alt="{{ $game->language->name }}"></span>
                @endif
            </a>
            @if ($game->cdcs->count() > 0)
                <div class="cdcstack">
                    <img src="/assets/cdc.png" title="{{ trans('app.coupdecoeur') }}"
                        alt="{{ trans('app.coupdecoeur') }}">
                </div>
            @endif
        </div>
        <div class="media-body" style="font-size: 12px;">
            <x-util.devlinks :gameid="$game->id" /><br>
            {{ trans('app.release_date') }}:
            @if (\Carbon\Carbon::parse($game->release_date)->year != -1)
                {{ $game->release_date }}
            @else
                {{ \Carbon\Carbon::parse(\App\Helpers\DatabaseHelper::getReleaseDateFromGameId($game->id))->toDateString() }}
            @endif
            <span> • </span>
            {{ trans('app.addition_date') }} {{ \Carbon\Carbon::parse($game->created_at)->diffForHumans() }}
            <span> • </span>
            <img src='/assets/rate_up.gif' alt='{{ trans('app.rate_up') }}' /> {{ $game->voteup ?? 0 }} -
            <img src='/assets/rate_down.gif' alt='{{ trans('app.rate_down') }}' /> {{ $game->votedown ?? 0 }}
            <span> • </span>
            AVG: {{ number_format(floatval($game->avg), 2) }}&nbsp;
            @if ($game->avg > 0)
                <img src='/assets/rate_up.gif' alt='{{ trans('app.rate_up') }}' />
            @elseif($game->avg == 0)
                <img src='/assets/rate_neut.gif' alt='{{ trans('app.rate_neut') }}' />
            @elseif($game->avg < 0)
                <img src='/assets/rate_down.gif' alt='{{ trans('app.rate_down') }}' />
            @endif
            <div class="float-end">
                @foreach ($game->tags as $tag)
                    @if($tag->tag)
                        <a class="badge rounded-pill text-bg-warning"
                            href="{{ action('TaggingController@showGames', [$tag->tag_id]) }}">{{ $tag->tag->title }}</a>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</li>
