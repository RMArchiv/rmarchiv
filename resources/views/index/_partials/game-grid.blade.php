<section class="rm-home-section" aria-labelledby="{{ $sectionId }}">
    <div class="rm-home-section-heading">
        <h2 id="{{ $sectionId }}">{{ $heading }}</h2>
        @isset($browseUrl)
            <a href="{{ $browseUrl }}">{{ __('home.view_all') }}</a>
        @endisset
    </div>
    <div class="rm-home-card-grid">
        @foreach($games as $game)
            @include('index._partials.game-card', ['game' => $game, 'featured' => false])
        @endforeach
    </div>
</section>
