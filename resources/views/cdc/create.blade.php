@extends('layouts.app')
@section('pagetitle', __('app.add_coupdecoeur'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.add_coupdecoeur')" :eyebrow="__('app.coupdecoeur')" icon="fa-star">
            {!! Breadcrumbs::render('cdc.create') !!}
        </x-common.page-heading>
        <x-common.form-errors />
        <div class="card rm-editorial-form rm-cdc-form">
            <div class="card-body pb-0" id="row_game-container" hidden>
                    <div class="rm-field" id="row_game" hidden>
                        <label class="form-label" for="rm-cdc-suggestion">{{ __('cdc.search') }}</label>
                        <div class="searchbar"></div>
                    </div>
            </div>
        <form action="{{ route('cdc.store') }}" method="POST">
            @csrf
                <div class="card-body">

                    <x-common.field name="gamename" :label="__('app.game')" :help="__('cdc.exact_title')" required maxlength="511" />
                </div>
                <div class="card-footer rm-form-actions">
                    <a class="btn btn-secondary" href="{{ route('cdc.index') }}">{{ __('app.cancel') }}</a>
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
                action: 'find',
                inputSelector: '#gamename',
                changeInputOnChange: false,
                limit: 5,
                additionalProps: { detachedMediaQuery: 'none', id: 'rm-cdc-suggestion' }
            });
            const suggestions = document.querySelector('#row_game');
            const suggestionInput = suggestions.querySelector('input');
            if (suggestionInput) {
                suggestions.querySelector('label').htmlFor = suggestionInput.id;
                suggestions.hidden = false;
                document.getElementById('row_game-container').hidden = false;
            }
        </script>
    </div>
@endsection
