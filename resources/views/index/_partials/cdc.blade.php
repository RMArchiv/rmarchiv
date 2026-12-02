<section class="rm-home-section" aria-labelledby="rm-home-featured">
    <div class="rm-home-section-heading">
        <h2 id="rm-home-featured">{{ __('app.coupdecoeur') }}</h2>
        <a href="{{ action('CDCController@index') }}">{{ __('home.view_all') }}</a>
    </div>
    @include('index._partials.game-card', ['game' => $cdc->game, 'featured' => true])
</section>
