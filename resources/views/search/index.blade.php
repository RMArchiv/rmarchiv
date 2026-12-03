@extends('layouts.app')
@section('pagetitle', __('app.search'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.search')" :eyebrow="__('home.archive')" :description="__('discovery_ui.archive_search_intro')" icon="fa-search">
        {!! Breadcrumbs::render('search') !!}
    </x-common.page-heading>
    <div class="card card-body mb-3">
        <x-common.form-errors />
        <form method="POST" action="{{ action('SearchController@search') }}" class="position-relative" role="search" aria-label="{{ __('discovery_ui.archive_search_label') }}"
            data-rm-page-search data-suggest-category="{{ $category }}" data-labelgames="{{ __('discovery_ui.category_games') }}" data-labeldevelopers="{{ __('discovery_ui.category_developers') }}" data-labelresources="{{ __('discovery_ui.category_resources') }}" data-labelforum="{{ __('discovery_ui.category_forum') }}" data-suggest-url="{{ url('/ac_search_new') }}" data-no-results="{{ __('app.search_nothing_found') }}" data-unavailable="{{ __('navigation.suggestions_unavailable') }}">
            @csrf
            <input type="hidden" name="category" value="{{ $category }}">
            <label class="form-label" for="rm-page-term">{{ __('discovery_ui.archive_search_label') }}</label>
            <div class="d-flex flex-wrap gap-2">
                <input id="rm-page-term" type="search" name="term" class="form-control flex-grow-1 w-auto" maxlength="255" autocomplete="off" value="{{ is_string(old('term', $term ?? '')) ? old('term', $term ?? '') : '' }}" placeholder="{{ __('app.search') }}" @error('term') aria-invalid="true" aria-describedby="rm-page-term-error" @enderror>
                <button class="btn btn-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i> {{ __('app.search') }}</button>
            </div>
            @error('term')<p id="rm-page-term-error" class="text-danger mt-2 mb-0">{{ $message }}</p>@enderror
            <ul id="rm-page-results" class="rm-search-results" role="listbox" aria-label="{{ __('navigation.suggestions') }}" hidden></ul>
            <span class="visually-hidden" data-rm-search-status role="status"></span>
        </form>
    </div>
    @include('search._history')
    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="{{ __('discovery_ui.categories') }}">
        @foreach(\App\Support\ArchiveSearch::CATEGORIES as $mode)
            <a class="btn {{ $category === $mode ? 'btn-primary' : 'btn-secondary' }}" data-search-category="{{ $mode }}"
                @if($category === $mode) aria-current="true" @endif
                href="{{ isset($term) ? route('search.index.sorted', array_merge(['relevance','asc',$term], $mode === 'games' ? [] : ['category'=>$mode])) : url('/search').($mode === 'games' ? '' : '?category='.$mode) }}">
                {{ __('discovery_ui.category_'.$mode) }}
            </a>
        @endforeach
    </nav>
    @if(($fuzzy ?? false) && (($games ?? $results)->total() > 0))
        <p class="small text-muted mb-3" data-search-fuzzy>{{ __('discovery_ui.fuzzy_results') }}</p>
    @endif
    @isset($games)
        <h2 class="h5 text-break" data-search-count>{{ __('discovery_ui.results_for', ['term'=>$term]) }} · {{ trans_choice('discovery_ui.games', $games->total(), ['count'=>$games->total()]) }}</h2>
        <div class="row">
            @include('_partials.tables.game_table', ['games'=>$games,'orderby'=>$orderby,'direction'=>$direction])
        </div>
    @elseif(isset($results))
        <h2 class="h5 text-break" data-search-count>{{ __('discovery_ui.results_for', ['term'=>$term]) }} · {{ trans_choice('discovery_ui.matches', $results->total(), ['count'=>$results->total()]) }}</h2>
        @include('search._category-results')
    @else
        <div class="card card-body">
            <x-common.state state="info" :title="__('discovery_ui.category_search_hint')">
                <a href="{{ url('/games') }}">{{ __('home.explore') }}</a> · <a href="{{ url('/tags') }}">{{ __('discovery_ui.tags') }}</a>
            </x-common.state>
        </div>
    @endisset
</div>
@endsection
