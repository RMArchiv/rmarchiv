@props(['makers','languages','tags','filters','fileTypes','moreTags','genres','moreGenres','catalogView'])
@php
    $activeCount = count(array_intersect_key($filters, array_flip(['maker','language','genre','file_type','file_available','min_rating','year_from','year_to','letter','tag'])))
        + count($filters['tags'] ?? []);
@endphp
<details class="rm-catalog-filter rm-catalog-filter-shell" data-catalog-filter-drawer
    @if(isset($filters['tag_q'])) data-catalog-keep-open @endif open>
    <summary class="rm-catalog-filter-summary">
        <span class="fw-semibold"><i class="fa fa-filter" aria-hidden="true"></i> {{ __('catalog_ui.filters') }}</span>
        <span class="rm-catalog-filter-count" data-catalog-active-count="{{ $activeCount }}">{{ trans_choice('catalog_ui.active_filters',$activeCount,['count'=>$activeCount]) }}</span>
    </summary>
    <form method="GET" class="mt-3" action="{{ \App\Support\SiteEnvironment::canonical(request()) ?? url()->current() }}" aria-label="{{ __('catalog_ui.filters') }}">
        @if(isset($filters['letter']))<input type="hidden" name="letter" value="{{ $filters['letter'] }}">@endif
        @if(isset($filters['view']))<input type="hidden" name="view" value="{{ $catalogView }}">@endif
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
                        @foreach($choices as $choice)<option value="{{ $choice->id }}" @selected(($filters[$key] ?? null)==(int)$choice->id)>{{ $choice->$field }}</option>@endforeach
                    </select>
                </div>
            @endforeach
        </div>
        <details class="mt-3" @if(isset($filters['tags']) || isset($filters['tag_q']) || isset($filters['include_subtags'])) open @endif data-catalog-tags>
            <summary class="fw-semibold">{{ __('catalog_ui.more_tags') }}</summary>
            <p class="form-text">{{ __('catalog_ui.tag_help') }}</p>
            <div class="rm-catalog-filter-fields mb-3">
                <div>
                    <label class="form-label" for="catalog-tag-query">{{ __('catalog_ui.tag_search') }}</label>
                    <input class="form-control" id="catalog-tag-query" name="tag_q" maxlength="80" value="{{ $filters['tag_q'] ?? '' }}">
                </div>
                <div>
                    <label class="form-label" for="catalog-tag-mode">{{ __('catalog_ui.tag_mode') }}</label>
                    <select class="form-select" id="catalog-tag-mode" name="tag_mode">
                        <option value="all" @selected(($filters['tag_mode'] ?? 'all')==='all')>{{ __('catalog_ui.tag_all') }}</option>
                        <option value="any" @selected(($filters['tag_mode'] ?? 'all')==='any')>{{ __('catalog_ui.tag_any') }}</option>
                    </select>
                </div>
            </div>
            <label class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="include_subtags" value="1" @checked(($filters['include_subtags'] ?? 0)===1) aria-describedby="catalog-subtags-help">
                <span class="form-check-label">{{ __('catalog_ui.include_subtags') }}</span>
            </label>
            <p class="form-text" id="catalog-subtags-help">{{ __('catalog_ui.subtags_help') }}</p>
            <button type="submit" class="btn btn-secondary mb-2" data-catalog-find-tags>{{ __('catalog_ui.find_tags') }}</button>
            @if($moreTags)<p class="form-text">{{ __('catalog_ui.tag_limit') }}</p>@endif
            @if($tags->isEmpty())<p>{{ __('catalog_ui.no_tags') }}</p>@endif
            <fieldset>
                <legend class="fs-6">{{ __('catalog_ui.additional_tags') }}</legend>
                <div class="rm-catalog-filter-fields">
                    @foreach($tags as $tag)<label class="form-check mb-1"><input class="form-check-input" type="checkbox" name="tags[]" value="{{ $tag->id }}" @checked(in_array((int)$tag->id,$filters['tags'] ?? [],true))> <span class="form-check-label">{{ $tag->title }}</span></label>@endforeach
                    @foreach(array_diff($filters['tags'] ?? [],$tags->pluck('id')->all()) as $id)
                        <label class="form-check"><input class="form-check-input" type="checkbox" name="tags[]" value="{{ $id }}" checked> <span class="form-check-label">{{ __('catalog_ui.unavailable_option') }} ({{ $id }})</span></label>
                    @endforeach
                </div>
            </fieldset>
        </details>
        <details class="mt-3" @if(array_intersect_key($filters,array_flip(['year_from','year_to','file_type','file_available','min_rating','genre']))) open @endif data-catalog-advanced>
            <summary class="fw-semibold">{{ __('catalog_ui.more_filters') }}</summary>
            <div class="rm-catalog-filter-fields mt-3">
                <div>
                    <label class="form-label" for="catalog-genre">{{ __('catalog_ui.genre') }}</label>
                    @if($genres->isNotEmpty() || isset($filters['genre']))
                        <select id="catalog-genre" name="genre" class="form-select" aria-describedby="catalog-genre-help">
                            <option value="">{{ __('app.filter.all') }}</option>
                            @if(isset($filters['genre']) && !$genres->contains('id',$filters['genre']))
                                <option value="{{ $filters['genre'] }}" selected>{{ __('catalog_ui.unavailable_option') }}</option>
                            @endif
                            @foreach($genres as $genre)
                                <option value="{{ $genre->id }}" @selected(($filters['genre'] ?? null)==(int)$genre->id)>{{ $genre->title }}</option>
                            @endforeach
                        </select>
                        <p class="form-text" id="catalog-genre-help">{{ __('catalog_ui.genre_help') }} @if($moreGenres){{ __('catalog_ui.genre_limit') }}@endif</p>
                    @else
                        <select id="catalog-genre" class="form-select" disabled aria-describedby="catalog-genre-help"><option>{{ __('catalog_ui.no_genres') }}</option></select>
                        <p class="form-text" id="catalog-genre-help">{{ __('catalog_ui.no_genres_help') }}</p>
                    @endif
                </div>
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
            <button class="btn btn-primary" type="submit" data-catalog-apply><i class="fa fa-filter" aria-hidden="true"></i> {{ __('design.apply_filters') }}</button>
            <a class="btn btn-secondary" href="{{ route('games.index', $catalogView === 'grid' ? ['view'=>'grid'] : []) }}">{{ __('catalog_ui.reset') }}</a>
        </div>
    </form>
</details>
<div class="rm-catalog-mobile-actions mb-3">
    @if($activeCount > 0 || isset($filters['tag_q']))
        <a class="btn btn-secondary" href="{{ route('games.index', $catalogView === 'grid' ? ['view'=>'grid'] : []) }}" data-catalog-mobile-reset>{{ __('catalog_ui.reset') }}</a>
    @endif
    <a class="btn btn-secondary" href="#catalog-results" data-catalog-results-jump>{{ __('catalog_ui.jump_results') }}</a>
</div>
