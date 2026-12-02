<div class="rm-catalog-filter">
    <form name="maker" action="{{ \App\Support\SiteEnvironment::canonical(request()) ?? url()->current() }}">
        <div class="rm-catalog-filter-fields">
            <div class="input-group input-group-sm">
                <label class="input-group-text" for="maker-select">{{ trans('app.maker') }}</label>

                <select id="maker-select" class="form-select" name="maker" title="{{ trans('app.maker') }}">
                    <option value="" @selected(!request()->filled('maker'))>{{ trans('app.filter.all') }}</option>
@foreach ($makers as $maker)
<option value="{{ $maker->id }}" @selected($maker->id == request()->get('maker'))>{{ $maker->title }}</option>
@endforeach
                </select>
            </div>
            <div class="input-group input-group-sm">
                <label class="input-group-text" for="language-select">{{ trans('app.language') }}</label>

                <select id="language-select" class="form-select" name="language" title="{{ trans('app.language') }}">
                    <option value="" @selected(!request()->filled('language'))>{{ trans('app.filter.all') }}</option>
@foreach ($languages as $language)
<option value="{{ $language->id }}" @selected($language->id == request()->get('language'))>{{ $language->name }}</option>
@endforeach
                </select>
            </div>

            <div class="input-group input-group-sm">
                <label class="input-group-text" for="tag-select">{{ trans('app.tags') }}</label>

                <select id="tag-select" class="form-select" name="tag" title="{{ trans('app.tags') }}">
                    <option value="" @selected(!request()->filled('tag'))>{{ trans('app.filter.all') }}</option>
@foreach ($tags as $tag)
<option value="{{ $tag->id }}" @selected($tag->id == request()->get('tag'))>{{ $tag->title }}</option>
@endforeach
                </select>
            </div>
            <button class="btn btn-primary" type="submit"><i class="fa fa-filter" aria-hidden="true"></i> {{ __('design.apply_filters') }}</button>
        </div>

    </form>

</div>