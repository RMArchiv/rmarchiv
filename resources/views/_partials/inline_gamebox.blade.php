<div class="card">
    <div class="card-header">
        <a href='{{ url('games', $game->id) }}'>
            @if($game->gamefiles->first()?->gamefiletype)
                <span class='typeiconlist'>
                        <span class='typei type_{{ $game->gamefiles->first()->gamefiletype->short }}'
                              title='{{ $game->gamefiles->first()->gamefiletype->title }}'>{{ $game->gamefiles->first()->gamefiletype->title }}</span>
                    </span>
            @endif
            @if($game->maker)
            <span class="platformiconlist">
                    <a href="{{ route('maker.show', $game->maker->id) }}">
                        <span class="typei type_{{ $game->maker->short }}" title="{{ $game->maker->title }}">
                            {{ $game->maker->title }}
                        </span>
                    </a>
            </span>
            @endif
                <a href="{{ action('GameController@show', $game->id) }}">
                    {{ $game->title }}
                    @if($game->subtitle)
                        <small> - {{ $game->subtitle }}</small>
                    @endif
                </a>
            @if($game->language)
            <span><img src="/assets/lng/16/{{ strtoupper($game->language->short) }}.png"
                       title="{{ $game->language->name }}"></span>
            @endif
        </a>
    </div>
    <ul class="list-group">
        <li class="list-group-item media" style="margin-top: 0px;">
            <a class="float-end" href="{{ url('games', $game->id) }}"><span class="badge">{{ $game->comments }}</span></a>
            <a class="float-start" href="{{ url('games', $game->id) }}"><img width="100px" class="img-responsive img-rounded" src='{{ route('screenshot.show', [$game->id, 1]) }}' alt='{{ trans('app.titlescreen') }}' title='{{ trans('app.titlescreen') }}'/></a>
            <div class="thread-info">
                <div class="media-heading">
                    {{ \Illuminate\Support\Str::limit($game->desc_md ?? '', 320) }}
                    @if($game->cdcs->count() > 0)
                        <div class="cdcstack">
                            <img src="/assets/cdc.png" title="{{ trans('app.coupdecoeur') }}" alt="{{ trans('app.coupdecoeur') }}">
                        </div>
                    @endif
                </div>
                <div class="media-body" style="font-size: 12px;">
                    <x-util.devlinks :gameid="($game->id)" /><br>
                    {{ trans('app.release_date') }}:
                    @if(\Carbon\Carbon::parse($game->release_date)->year != -1 )
                        {{ $game->release_date }}
                    @else
                        {{ \Carbon\Carbon::parse(\App\Helpers\DatabaseHelper::getReleaseDateFromGameId($game->id))->toDateString() }}
                    @endif
                    <span> • </span>
                    {{ trans('app.addition_date') }} {{ \Carbon\Carbon::parse($game->created_at)->diffForHumans() }}
                    <span> • </span>
                    <img src='/assets/rate_up.gif' alt='{{ trans('app.rate_up') }}'/> {{ $game->voteup ?? 0 }} -
                    <img src='/assets/rate_down.gif' alt='{{ trans('app.rate_down') }}'/> {{ $game->votedown ?? 0 }}
                    <span> • </span>
                    AVG: {{ number_format(floatval($game->avg), 2) }}&nbsp;
                    @if($game->avg > 0)
                        <img src='/assets/rate_up.gif' alt='{{ trans('app.rate_up') }}'/>
                    @elseif($game->avg == 0)
                        <img src='/assets/rate_neut.gif' alt='{{ trans('app.rate_neut') }}'/>
                    @elseif($game->avg < 0)
                        <img src='/assets/rate_down.gif' alt='{{ trans('app.rate_down') }}'/>
                    @endif
                    <div class="float-end">
                        @foreach($game->tags->filter(fn ($relation) => $relation->tag !== null) as $tag)
                            <a href="{{ action('TaggingController@showGames', [$tag->tag_id]) }}"><span class="label label-primary">{{ $tag->tag->title }}</span></a>
                        @endforeach
                    </div>
                </div>
            </div>
        </li>
    </ul>
</div>