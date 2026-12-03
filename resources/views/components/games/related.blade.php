@props(['games'])
<section class="mt-4 rm-detail-section" id="game-related" aria-labelledby="rm-related-heading" tabindex="-1">
    <div class="card">
        <h2 class="card-header h5 mb-0" id="rm-related-heading">{{ __('related_games.title') }}</h2>
        <div class="card-body">
            @if($games->isEmpty())
                <p class="text-muted mb-0" data-related-empty>{{ __('related_games.empty') }}</p>
            @else
                <p class="text-muted small" data-related-explanation>{{ __('related_games.explanation') }}</p>
                <ul class="rm-related-grid list-unstyled mb-0">
                    @foreach($games as $related)
                        <li class="card rm-catalog-tile rm-related-tile" data-related-id="{{ $related->id }}">
                            <div class="rm-catalog-tile-media" aria-hidden="true">
                                @if($related->has_title_screen)
                                    <img src="{{ route('screenshot.preview',[$related->id,1,240]) }}" width="240" height="180" alt="" loading="lazy" decoding="async">
                                @else
                                    <span class="rm-catalog-tile-placeholder"><i class="fa fa-gamepad" aria-hidden="true"></i></span>
                                @endif
                            </div>
                            <div class="card-body">
                                <h3 class="h6 mb-1"><a href="{{ route('games.show',$related->id) }}">{{ $related->title }}</a></h3>
                                @if($related->subtitle)<p class="small text-muted mb-2">{{ $related->subtitle }}</p>@endif
                                <ul class="small list-unstyled mb-0" aria-label="{{ __('related_games.reasons') }}">
                                    @if($related->shared_developers)<li>{{ trans_choice('related_games.developers',(int)$related->shared_developers) }}</li>@endif
                                    @if($related->shared_tags)<li>{{ trans_choice('related_games.tags',(int)$related->shared_tags) }}</li>@endif
                                    @if($related->same_maker)<li>{{ __('related_games.maker') }}</li>@endif
                                </ul>
                                @if($related->nsfw)<span class="badge text-bg-warning mt-2">NSFW</span>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</section>
