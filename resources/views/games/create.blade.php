@extends('layouts.app')
@section('pagetitle', __('app.add_game'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.add_game')" :eyebrow="__('contribute.title')" :description="__('game_submission.intro')" icon="fa-gamepad">
        {!! Breadcrumbs::render('game-add') !!}
        <x-slot:actions><a class="btn btn-secondary" href="{{ url('submit') }}">{{ __('contribute.title') }}</a></x-slot:actions>
    </x-common.page-heading>
    <x-common.form-errors />
    <div class="rm-game-submission">
        <aside class="card rm-game-submission-guide" aria-labelledby="rm-game-submission-guide">
            <h2 class="card-header h5 mb-0" id="rm-game-submission-guide">{{ __('game_submission.checklist') }}</h2>
            <div class="card-body">
                <p>{{ __('game_submission.check_existing') }} <a href="{{ url('games') }}">{{ __('app.games') }}</a></p>
                <ol class="mb-0">
                    <li>{{ __('app.information') }}</li>
                    <li>{{ __('app.developer') }}</li>
                    <li>{{ __('app.description') }}</li>
                    <li>{{ __('app.links') }}</li>
                </ol>
                <p class="form-text mb-0 mt-3">{{ __('game_submission.after_save') }}</p>
            </div>
        </aside>
        <div class="rm-game-submission-main">
            <section id="row_developer" class="card rm-editorial-form mb-3" hidden aria-labelledby="rm-developer-search-heading">
                <h2 class="card-header h5 mb-0" id="rm-developer-search-heading">{{ __('game_submission.developer_search') }}</h2>
                <div class="card-body">
                    <label class="form-label" for="rm-game-developer-search">{{ __('game_submission.search_label') }}</label>
                    <div class="searchbar"></div>
                    <p class="form-text mb-0">{{ __('game_submission.search_help') }}</p>
                </div>
            </section>
            <form method="POST" action="{{ action('GameController@store') }}" class="rm-game-create-form">
                @csrf
                <section class="card rm-editorial-form mb-3" aria-labelledby="rm-game-basics">
                    <h2 class="card-header h5 mb-0" id="rm-game-basics">{{ __('app.information') }}</h2>
                    <div class="card-body">
                        <p class="form-text mt-0">{{ __('game_submission.required_help') }}</p>
                        <x-common.field name="title" :label="__('app.gametitle').' *'" required maxlength="255" />
                        <x-common.field name="subtitle" :label="__('app.gamesubtitle')" maxlength="255" />
                        <div class="row g-3">
                            <div class="col-md-6">
                                <x-common.select-field name="maker" :label="__('app.maker').' *'" required>
                                    <option value="">{{ __('app.choose_maker') }}</option>
                                    @foreach($makers as $maker)
                                        <option value="{{ $maker->id }}" @selected(is_scalar(old('maker')) && (string) $maker->id === (string) old('maker'))>{{ $maker->title }}</option>
                                    @endforeach
                                </x-common.select-field>
                            </div>
                            <div class="col-md-6">
                                <x-common.select-field name="language" :label="__('app.language').' *'" required>
                                    <option value="">{{ __('app.choose_language') }}</option>
                                    @foreach($langs as $lang)
                                        <option value="{{ $lang->short }}" @selected(is_scalar(old('language')) && (string) $lang->short === (string) old('language'))>{{ $lang->name }}</option>
                                    @endforeach
                                </x-common.select-field>
                            </div>
                            <div class="col-md-6">
                                <x-common.select-field name="license" :label="__('app.license')">
                                    <option value="0">{{ __('app.choose_license') }}</option>
                                    @foreach($licenses as $license)
                                        <option value="{{ $license->id }}" @selected(is_scalar(old('license')) && (string) $license->id === (string) old('license'))>{{ $license->title }}</option>
                                    @endforeach
                                </x-common.select-field>
                            </div>
                            <div class="col-md-6"><x-common.field name="atelier_id" :label="__('app.atelier_id')" /></div>
                        </div>
                    </div>
                </section>
                <section class="card rm-editorial-form mb-3" aria-labelledby="rm-game-developer">
                    <h2 class="card-header h5 mb-0" id="rm-game-developer">{{ __('app.connections') }}</h2>
                    <div class="card-body">
                        <x-common.field name="developer" :label="__('app.developer').' *'" :help="__('game_submission.developer_help')" required maxlength="255" autocomplete="off" />
                    </div>
                </section>
                <section class="card rm-editorial-form mb-3" aria-labelledby="rm-game-description">
                    <h2 class="card-header h5 mb-0" id="rm-game-description">{{ __('app.description') }}</h2>
                    <div class="card-body">
                        <label class="form-label" for="msg">{{ __('app.description') }}</label>
                        @include('_partials.markdown_editor', ['editorError'=>$errors->has('msg'),'uploadUrl'=>route('attachment.content', ['context'=>'game'], false)])
                        @error('msg')<div class="invalid-feedback d-block" id="msg-error">{{ $message }}</div>@enderror
                        <p class="form-text">{{ __('content_media.game_help') }}</p>
                    </div>
                </section>
                <section class="card rm-editorial-form" aria-labelledby="rm-game-links">
                    <h2 class="card-header h5 mb-0" id="rm-game-links">{{ __('app.links') }}</h2>
                    <div class="card-body">
                        <x-common.field name="websiteurl" :label="__('app.website')" inputmode="url" />
                        <x-common.field name="youtube" :label="__('app.trailer')" inputmode="url" />
                    </div>
                    <div class="card-footer rm-form-actions">
                        <a class="btn btn-secondary" href="{{ url('submit') }}">{{ __('app.cancel') }}</a>
                        <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
                    </div>
                </section>
            </form>
        </div>
    </div>
    <script type="module">
        createAutocomplete({
            apiPath: () => 'ac_developer',
            placeholder: @json(__('app.search')),
            searchbarSelector: '#row_developer .searchbar',
            noResults: @json(__('app.developer_not_found')),
            type: 'list',
            action: 'find',
            inputSelector: '#developer',
            changeInputOnChange: false,
            limit: 5,
            additionalProps: {detachedMediaQuery: 'none', id: 'rm-game-developer-search'}
        });
        const suggestions = document.getElementById('row_developer');
        const search = suggestions.querySelector('input');
        if (search) {
            suggestions.querySelector('label').htmlFor = search.id;
            suggestions.hidden = false;
        }
    </script>
</div>
@endsection
