@include('index._partials.game-grid', ['games' => $latestadded, 'heading' => __('app.latest_added_games'), 'sectionId' => 'rm-home-added', 'browseUrl' => url('/games/index/created_at/desc')])
