@php
    $savedParams = array_replace($filters, ['view'=>$catalogView]);
    unset($savedParams['tag_q']);
    $savedPath = route('games.index.sorted', array_merge([$orderby,$direction],$savedParams), false);
@endphp
<details class="rm-catalog-filter mb-3" data-catalog-presets
    data-current-path="{{ $savedPath }}"
    data-empty="{{ __('catalog_ui.presets_empty') }}"
    data-saved="{{ __('catalog_ui.preset_saved') }}"
    data-removed="{{ __('catalog_ui.preset_removed') }}"
    data-duplicate="{{ __('catalog_ui.preset_duplicate') }}"
    data-limit="{{ __('catalog_ui.preset_limit') }}"
    data-invalid="{{ __('catalog_ui.preset_invalid') }}"
    data-error="{{ __('catalog_ui.preset_error') }}"
    data-remove="{{ __('catalog_ui.preset_remove') }}"
    data-confirm="{{ __('catalog_ui.preset_confirm') }}">
    <summary class="fw-semibold">{{ __('catalog_ui.saved_filters') }}</summary>
    <p class="form-text mt-2">{{ __('catalog_ui.presets_local') }}</p>
    <p data-preset-fallback>{{ __('catalog_ui.presets_bookmark') }} <a href="{{ $savedPath }}">{{ __('catalog_ui.current_filter_link') }}</a></p>
    <div data-preset-controls hidden>
        <form data-preset-form class="mb-3">
            <label class="form-label" for="catalog-preset-name">{{ __('catalog_ui.preset_name') }}</label>
            <div class="d-flex flex-wrap gap-2">
                <input type="text" class="form-control" id="catalog-preset-name" required maxlength="60" autocomplete="off">
                <button type="submit" class="btn btn-primary">{{ __('catalog_ui.preset_save') }}</button>
            </div>
            <p class="form-text">{{ __('catalog_ui.preset_save_help') }}</p>
        </form>
        <ul class="list-group" data-preset-list aria-label="{{ __('catalog_ui.saved_filters') }}"></ul>
        <p data-preset-empty class="text-muted mb-0"></p>
        <p class="mt-2 mb-0" data-preset-status role="status" aria-live="polite"></p>
    </div>
</details>
