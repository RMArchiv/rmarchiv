@extends('layouts.app')
@section('pagetitle', __('app.add_game_to_award'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.add_game_to_award')" :eyebrow="$award->title.' – '.$award->year" icon="fa-trophy">
            {!! Breadcrumbs::render('awards.gameadd', $subcatid) !!}
        </x-common.page-heading>
        <x-common.form-errors />
        <div class="card rm-editorial-form rm-award-game-form">
            <div class="card-body pb-0" id="row_game-container" hidden>
                    <div class="rm-field" id="row_game" hidden>
                        <label class="form-label" for="rm-award-game-search">{{ __('app.gametitle') }}</label>
                        <div class="searchbar"></div>
                    </div>
            </div>
        <form method="POST" action="{{ action('AwardController@gameadd_store') }}">
            @csrf
            <input name="subcatid" type="hidden" value="{{ $subcatid }}">
                <div class="card-body">

                    <x-common.field name="game" type="number" :label="__('awards.game_id')" :help="__('awards.game_help')" required min="1" step="1" />
                    <x-common.field name="place" type="number" :label="__('app.place')" required min="0" max="100000" step="1" />
                    <x-common.field name="desc" :label="__('app.description')" maxlength="255" />
                </div>
                <div class="card-footer rm-form-actions">
                    <a class="btn btn-secondary" href="{{ route('awards.show', $award->id) }}">{{ __('app.cancel') }}</a>
                    <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
                </div>
        </form>
        </div>
        <script type="module">
            createAutocomplete({
                apiPath: () => 'ac_games',
                placeholder: @json(__('app.search')),
                searchbarSelector: '#row_game .searchbar',
                noResults: @json(__('app.game_not_found')),
                type: 'list',
                action: 'findId',
                inputSelector: '#game',
                changeInputOnChange: false,
                limit: 9,
                additionalProps: {detachedMediaQuery: 'none', id: 'rm-award-game-search'}
            });
            const suggestions = document.querySelector('#row_game');
            const input = suggestions.querySelector('input');
            if (input) {
                suggestions.querySelector('label').htmlFor = input.id;
                suggestions.hidden = false;
                document.getElementById('row_game-container').hidden = false;
            }
        </script>
    </div>
@endsection
