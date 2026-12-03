@props(['game'])
<section id="game-compatibility" class="card mt-4 rm-detail-section" aria-labelledby="rm-compatibility-heading" tabindex="-1">
    <h2 class="card-header h5 mb-0" id="rm-compatibility-heading">{{ __('game_context.compatibility') }}</h2>
    <div class="card-body">
        <p class="small text-muted">{{ __('game_context.compatibility_intro') }}</p>
        <dl class="rm-compatibility-meta mb-0">
            <div><dt>{{ __('game_context.recorded_engine') }}</dt><dd data-compatibility-engine>{{ $game->maker?->title ?? __('game_context.unknown') }}</dd></div>
            <div><dt>{{ __('game_context.os') }}</dt><dd data-compatibility-status="unknown">{{ __('game_context.unknown') }}</dd></div>
            <div><dt>{{ __('game_context.rtp') }}</dt><dd data-compatibility-status="unknown">{{ __('game_context.unknown') }}</dd></div>
            <div><dt>{{ __('game_context.browser') }}</dt><dd data-compatibility-status="unknown">{{ __('game_context.unknown') }}</dd></div>
        </dl>
    </div>
</section>
