@props(['share'])
<section id="game-share" class="card mt-4 rm-detail-section" aria-labelledby="rm-game-share-heading" tabindex="-1">
    <h2 class="card-header h5 mb-0" id="rm-game-share-heading">{{ __('game_share.title') }}</h2>
    <div class="card-body">
        @if($share['restricted'])
            <p class="text-muted mb-0" data-share-restricted>{{ __('game_share.restricted_description') }}</p>
        @elseif($share['url'])
            <p>{{ __('app.use_the_popularity_helper') }}</p>
            <div data-game-share data-copy-success="{{ __('game_share.copied') }}" data-copy-failure="{{ __('game_share.copy_failure') }}">
                <label for="rm-game-share-url" class="form-label">{{ __('game_share.canonical') }}</label>
                <div class="d-flex flex-wrap gap-2">
                    <input class="form-control flex-grow-1" id="rm-game-share-url" data-share-url type="url" value="{{ $share['url'] }}" readonly>
                    <button class="btn btn-secondary" type="button" data-share-copy hidden>{{ __('game_share.copy') }}</button>
                </div>
                <p class="small text-muted mb-0 mt-2" data-share-status role="status">{{ __('game_share.manual') }}</p>
            </div>
        @else
            <p class="text-muted mb-0">{{ __('game_share.unavailable') }}</p>
        @endif
    </div>
</section>
