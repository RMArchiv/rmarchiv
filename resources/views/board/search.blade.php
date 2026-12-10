@extends('layouts.app')
@section('pagetitle', __('forum_search.title'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('forum_search.title')" :eyebrow="__('app.board_overview')" icon="fa-search">
        <a href="{{ route('board.show') }}">{{ __('app.board_overview') }}</a>
        @if($cat) · <a href="{{ route('board.cat.show', $cat->id) }}">{{ $cat->title }}</a>@endif
    </x-common.page-heading>
    @include('board._partials.search_form', ['searchCategory' => $cat, 'searchTerm' => $term])
    @if($referenceGame)
        <section class="card card-body mb-3" data-forum-game-reference>
            <h2 class="h5 text-break">{{ __('forum_game_reference.title', ['game' => $referenceGame->title]) }}</h2>
            <p>{{ __('forum_game_reference.help') }}</p>
            <a class="align-self-start" href="{{ route('games.show', $referenceGame->id) }}">{{ __('forum_game_reference.back') }}</a>
        </section>
    @endif
    @if($results !== null)
        <h2 class="h5 text-break" data-forum-search-count>{{ $referenceGame ? __('forum_game_reference.results') : __('discovery_ui.results_for', ['term' => $term]) }} · {{ trans_choice('discovery_ui.matches', $results->total(), ['count' => $results->total()]) }}</h2>
        @if($fuzzy && $results->total() > 0)
            <p class="small text-muted">{{ __('discovery_ui.fuzzy_results') }}</p>
        @endif
        @include('search._category-results')
    @else
        <x-common.state state="info" :title="__('forum_search.hint')" />
    @endif
</div>
@endsection
