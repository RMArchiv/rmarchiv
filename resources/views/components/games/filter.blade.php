@props(['makers','languages','tags','filters','fileTypes'])
<div class="rm-catalog-filter">
    <form method="GET" action="{{ \App\Support\SiteEnvironment::canonical(request()) ?? url()->current() }}" aria-label="{{ __('catalog_ui.filters') }}">
        <div class="rm-catalog-filter-fields">
            @foreach ([
                'maker'=>[__('app.maker'),$makers,'title'],
                'language'=>[__('app.language'),$languages,'name'],
                'tag'=>[__('app.tags'),$tags,'title'],
            ] as $key=>[$label,$choices,$field])
                <div>
                    <label class="form-label" for="{{ $key }}-select">{{ $label }}</label>
                    <select id="{{ $key }}-select" class="form-select" name="{{ $key }}">
                        <option value="">{{ __('app.filter.all') }}</option>
                        @if(isset($filters[$key]) && !$choices->contains('id',$filters[$key]))
                            <option value="{{ $filters[$key] }}" selected>{{ __('catalog_ui.unavailable_option') }}</option>
                        @endif
                        @foreach($choices as $choice)
                            <option value="{{ $choice->id }}" @selected(($filters[$key] ?? null)==(int)$choice->id)>{{ $choice->$field }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>
        <details class="mt-3" @if(array_intersect_key($filters,array_flip(['year_from','year_to','file_type','file_available','min_rating']))) open @endif>
            <summary class="fw-semibold">{{ __('catalog_ui.more_filters') }}</summary>
            <div class="rm-catalog-filter-fields mt-3">
                @foreach(['year_from','year_to'] as $key)
                    <div>
                        <label class="form-label" for="catalog-{{ $key }}">{{ __('catalog_ui.'.$key) }}</label>
                        <input id="catalog-{{ $key }}" class="form-control" name="{{ $key }}" type="number" min="1900" max="9999" value="{{ $filters[$key] ?? '' }}" inputmode="numeric">
                    </div>
                @endforeach
                <div>
                    <label class="form-label" for="catalog-file-type">{{ __('catalog_ui.file_type') }}</label>
                    <select class="form-select" id="catalog-file-type" name="file_type">
                        <option value="">{{ __('app.filter.all') }}</option>
                        @if(isset($filters['file_type']) && !$fileTypes->contains('id',$filters['file_type']))
                            <option value="{{ $filters['file_type'] }}" selected>{{ __('catalog_ui.unavailable_option') }}</option>
                        @endif
                        @foreach($fileTypes as $type)
                            <option value="{{ $type->id }}" @selected(($filters['file_type'] ?? null)==(int)$type->id)>{{ $type->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="catalog-file-available">{{ __('catalog_ui.file_available') }}</label>
                    <select class="form-select" id="catalog-file-available" name="file_available">
                        <option value="">{{ __('app.filter.all') }}</option>
                        <option value="1" @selected(($filters['file_available'] ?? null)===1)>{{ __('catalog_ui.available') }}</option>
                        <option value="0" @selected(($filters['file_available'] ?? null)===0)>{{ __('catalog_ui.unavailable') }}</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="catalog-min-rating">{{ __('catalog_ui.min_rating') }}</label>
                    <input class="form-control" id="catalog-min-rating" name="min_rating" type="number" min="0" max="100" value="{{ $filters['min_rating'] ?? '' }}" inputmode="numeric" aria-describedby="catalog-rating-help">
                    <div class="form-text" id="catalog-rating-help">{{ __('catalog_ui.rating_help') }}</div>
                </div>
            </div>
            <p class="form-text mt-2">{{ __('catalog_ui.metadata_help') }}</p>
        </details>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <button class="btn btn-primary" type="submit"><i class="fa fa-filter" aria-hidden="true"></i> {{ __('design.apply_filters') }}</button>
            <a class="btn btn-secondary" href="{{ route('games.index') }}">{{ __('catalog_ui.reset') }}</a>
        </div>
    </form>
</div>
