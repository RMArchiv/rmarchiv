@if($randomgame)
    <section class="rm-home-section" aria-labelledby="rm-home-random">
        <div class="rm-home-section-heading">
            <h2 id="rm-home-random">{{ __('app.random_game') }}</h2>
        </div>
        @include('index._partials.game-card', ['game' => $randomgame, 'featured' => true])
    </section>
@endif
