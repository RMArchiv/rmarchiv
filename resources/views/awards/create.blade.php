@extends('layouts.app')
@section('pagetitle', __('app.add_award'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.add_award')" :eyebrow="__('app.awards')" icon="fa-trophy">
            {!! Breadcrumbs::render('awards.catadd') !!}
        </x-common.page-heading>
        <x-common.form-errors />
        <div class="rm-award-sections">
            <div class="card rm-editorial-form">
                <h2 class="card-header h5 mb-0">{{ __('app.add_award_website') }}</h2>
                <div id="row_awardpage-container" class="card-body pb-0" hidden>
                    <div class="rm-field rm-award-suggestion" id="row_awardpage" hidden>
                        <label class="form-label">{{ __('app.search') }}</label><div class="searchbar"></div>
                    </div>
                </div>
                <form action="{{ action('AwardController@store_page') }}" method="POST">
                @csrf
                <input type="hidden" name="award_form" value="page">
                <div class="card-body">

                    <x-common.field name="awardpage" id="awardpage-title" :label="__('app.award_website')" :restore="old('award_form') === 'page'" :error="old('award_form') === 'category' ? '' : null" required maxlength="255" />
                    <x-common.field name="awardpageurl" type="url" :label="__('app.website_url')" maxlength="255" />
                </div>
                <div class="card-footer rm-form-actions"><button class="btn btn-primary" type="submit">{{ __('app.add_award_website') }}</button></div>
                </form>
            </div>
            <div class="card rm-editorial-form">
                <h2 class="card-header h5 mb-0">{{ __('app.add_award') }}</h2>
                <div id="row_awardname-container" class="card-body pb-0" hidden>
                    <div class="rm-field rm-award-suggestion" id="row_awardname" hidden>
                        <label class="form-label">{{ __('app.search') }}</label><div class="searchbar"></div>
                    </div>
                </div>
                <form action="{{ action('AwardController@store_cat') }}" method="POST">
                @csrf
                <input type="hidden" name="award_form" value="category">
                <div class="card-body">
                    <x-common.select-field name="awardpage" id="awardpage-id" :label="__('app.award_website')" :error="old('award_form') === 'page' ? '' : null" required>
                        <option value="">{{ __('app.choose_award_website') }}</option>
                        @foreach($pages as $page)
                            <option value="{{ $page->id }}" @selected(old('award_form') === 'category' && (string) old('awardpage') === (string) $page->id)>{{ $page->title }}</option>
                        @endforeach
                    </x-common.select-field>

                    <x-common.field name="awardname" :label="__('app.award_title')" required maxlength="255" />
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <x-common.select-field name="awarddate_year" :label="__('app.created_at_year')" required>
                                <option value="">{{ __('app.created_at_year') }}</option>
                                @for($year = 1900; $year <= 2100; $year++)
                                    <option value="{{ $year }}" @selected((string) old('awarddate_year') === (string) $year)>{{ $year }}</option>
                                @endfor
                            </x-common.select-field>
                        </div>
                        <div class="col-sm-6">
                            <x-common.select-field name="awarddate_month" :label="__('app.created_at_month')" aria-describedby="award-month-help">
                                <option value="0">{{ __('awards.no_month') }}</option>
                                @for($month = 1; $month <= 12; $month++)
                                    <option value="{{ $month }}" @selected((string) old('awarddate_month') === (string) $month)>{{ __('app.month.'.$month) }}</option>
                                @endfor
                            </x-common.select-field>
                            <div id="award-month-help" class="form-text">{{ __('app.award_month_optional') }}</div>
                        </div>
                    </div>
                </div>
                <div class="card-footer rm-form-actions"><button class="btn btn-primary" type="submit">{{ __('app.add_award') }}</button></div>
                </form>
            </div>
            <form action="{{ action('AwardController@store_subcat') }}" method="POST" class="card rm-editorial-form">
                @csrf
                <input type="hidden" name="award_form" value="subcategory">
                <h2 class="card-header h5 mb-0">{{ __('app.add_award_category') }}</h2>
                <div class="card-body">
                    <x-common.select-field name="award" :label="__('app.award_category')" required>
                        <option value="">{{ __('app.choose_award_category') }}</option>
                        @foreach($awards as $entry)
                            @php($key = $entry->pageid.'-'.$entry->catid)
                            <option value="{{ $key }}" @selected(old('award') === $key)>{{ $entry->year }} – {{ $entry->pagetitle }} – {{ $entry->cattitle }}@if($entry->month >= 1 && $entry->month <= 12) – {{ __('app.month.'.$entry->month) }}@endif</option>
                        @endforeach
                    </x-common.select-field>
                    <x-common.field name="awardsubcat" :label="__('app.award_category_title')" required maxlength="255" />
                </div>
                <div class="card-footer rm-form-actions"><button class="btn btn-primary" type="submit">{{ __('app.add_award_category') }}</button></div>
            </form>
        </div>
        <a class="btn btn-secondary mt-3" href="{{ route('awards.index') }}">{{ __('app.cancel') }}</a>
        <script type="module">
            for (const [rowId, inputId, api, empty, id] of [
                ['row_awardpage', 'awardpage-title', 'ac_award_page', @json(__('app.award_website_not_found')), 'rm-award-page-search'],
                ['row_awardname', 'awardname', 'ac_award_cat', @json(__('app.award_not_found')), 'rm-award-title-search']
            ]) {
                createAutocomplete({
                    apiPath: () => api, placeholder: @json(__('app.search')),
                    searchbarSelector: '#' + rowId + ' .searchbar',
                    noResults: empty, type: 'list', action: 'find',
                    inputSelector: '#' + inputId, changeInputOnChange: false,
                    limit: 9, additionalProps: {detachedMediaQuery: 'none', id}
                });
                const row = document.getElementById(rowId);
                const input = row.querySelector('input');
                if (input) {
                    row.querySelector('label').htmlFor = input.id;
                    row.hidden = false;
                    document.getElementById(rowId + '-container').hidden = false;
                }
            }
        </script>
    </div>
@endsection
