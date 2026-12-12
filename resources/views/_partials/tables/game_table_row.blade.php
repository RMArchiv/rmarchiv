<li class="list-group-item rm-catalog-row" data-catalog-game="{{ $game->id }}">
    <a class="rm-catalog-cover" href="{{ url('games', $game->id) }}" aria-label="{{ $game->title }}">
        <img width="100" height="75" loading="lazy" decoding="async" class="rm-list-preview" src="{{ route('screenshot.preview', [$game->id, 1, 240]) }}" alt="">
    </a>
    <div class="rm-catalog-main">
        <div class="rm-catalog-title">
            <a href="{{ url('games', $game->id) }}">{{ $game->title }}@if($game->subtitle)<small> – {{ $game->subtitle }}</small>@endif</a>
            @if($game->cdcs->count() > 0)
                <i class="fa fa-star rm-catalog-featured" title="{{ __('app.coupdecoeur') }}" aria-label="{{ __('app.coupdecoeur') }}" role="img"></i>
            @endif
        </div>
        <div class="rm-catalog-meta">
            @if($game->maker)<a href="{{ route('maker.show', $game->maker->id) }}">{{ $game->maker->title }}</a>@endif
            @if($game->gamefiles->first()?->gamefiletype)<span>{{ $game->gamefiles->first()->gamefiletype->title }}</span>@endif
            @if($game->language)<span>{{ $game->language->name }}</span>@endif
            @if($game->catalogDevelopers->isNotEmpty())<span><x-util.devlinks :developers="$game->catalogDevelopers" /></span>@endif
        </div>
        <div class="rm-catalog-meta">
            @isset($awardEntry)
                <span class="rm-cdc-awarded">{{ __('app.place') }} {{ $awardEntry->place }}</span>
                @if($awardEntry->description)<span>{{ $awardEntry->description }}</span>@endif
            @endisset
            @isset($awardedAt)
                <span class="rm-cdc-awarded"><i class="fa fa-calendar" aria-hidden="true"></i> {{ __('cdc.awarded') }} <time datetime="{{ $awardedAt->toAtomString() }}">{{ $awardedAt->copy()->locale(app()->getLocale())->isoFormat('LL') }}</time></span>
            @endisset
            <span>{{ __('app.release_date') }}: {{ $game->catalogReleaseDate() }}</span>
            <span>{{ __('app.addition_date') }} {{ \Carbon\Carbon::parse($game->created_at)->diffForHumans() }}</span>
            <span><i class="fa fa-thumbs-up" aria-hidden="true"></i> <span class="visually-hidden">{{ __('app.rate_up') }}</span>{{ $game->voteup ?? 0 }}</span>
            <span><i class="fa fa-thumbs-down" aria-hidden="true"></i> <span class="visually-hidden">{{ __('app.rate_down') }}</span>{{ $game->votedown ?? 0 }}</span>
            <span>{{ __('app.avg') }}: {{ number_format(floatval($game->avg), 2) }}</span>
        </div>
        @if($game->tags->contains(fn ($tag) => $tag->tag !== null))
            <div class="rm-catalog-tags">
                @foreach($game->tags as $tag)
                    @if($tag->tag)<a href="{{ action('TaggingController@showGames', [$tag->tag_id]) }}">{{ $tag->tag->title }}</a>@endif
                @endforeach
            </div>
        @endif
        @if(isset($gapKinds[$game->id]))
            <div class="rm-catalog-meta" data-archive-gaps>
                <span class="fw-bold">{{ __('contribute.gaps') }}:</span>
                @foreach($gapKinds[$game->id] as $gapKind)
                    <span data-archive-gap="{{ $gapKind }}">{{ __('contribute.gap_'.$gapKind) }}</span>
                @endforeach
            </div>
        @endif
        @if(isset($libraryMarkers))
            @include('library._markers')
        @endif
    </div>
    <div class="rm-catalog-actions"><a class="rm-catalog-comments" href="{{ url('games', $game->id) }}" aria-label="{{ __('app.comments') }}: {{ $game->comments }}"><i class="fa fa-comment" aria-hidden="true"></i> {{ $game->comments }}</a>
    @isset($editableList)
        @can('update', $editableList)
            @isset($collectionMove)
                <div class="d-flex flex-wrap gap-1">
                    @foreach(['up','down'] as $moveDirection)
                        @if($collectionMove[$moveDirection])
                            <form method="POST" action="{{ route('lists.move',[$editableList->id,$game->id]) }}" class="m-0">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $orderRevision }}">
                                <input type="hidden" name="direction" value="{{ $moveDirection }}">
                                <button type="submit" class="btn btn-secondary" style="min-height:44px" data-collection-move="{{ $moveDirection }}" aria-label="{{ __('collections.move_'.$moveDirection) }}: {{ $game->title }}"><i class="fa fa-arrow-{{ $moveDirection }}" aria-hidden="true"></i> {{ __('collections.move_'.$moveDirection) }}</button>
                            </form>
                        @endif
                    @endforeach
                </div>
            @endisset
            <form method="POST" action="{{ route('lists.delete_game', [$editableList->id, $game->id]) }}" class="m-0">
                @csrf
                <x-common.iconbutton icon="fa fa-minus" type="submit">{{ __('app.delete_game') }}</x-common.iconbutton>
            </form>
        @endcan
    @endisset
    </div>
</li>
