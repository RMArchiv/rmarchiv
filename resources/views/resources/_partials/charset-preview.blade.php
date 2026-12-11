<div data-charset-preview>
    <img data-resource-preview src="{{ route('storage.resource.preview', [$resource->id, 480]) }}" class="img-fluid align-self-start" style="max-height:400px" alt="{{ __('resource_ui.preview_alt', ['title' => $resource->title]) }}" decoding="async" />
    <section data-charset-controls hidden class="mt-3" aria-labelledby="charset-heading">
        <h2 id="charset-heading" class="h5">{{ __('resource_ui.charset_preview') }}</h2>
        <p class="small text-muted" id="charset-help">{{ __('resource_ui.charset_help') }}</p>
        <div class="d-flex flex-wrap gap-2 mb-2">
            <div>
                <label for="charset-layout" class="form-label">{{ __('resource_ui.charset_layout') }}</label>
                <select id="charset-layout" data-charset-layout class="form-select" aria-describedby="charset-help">
                    <option value="">{{ __('resource_ui.charset_choose') }}</option>
                    <option value="single3">{{ __('resource_ui.charset_single3') }}</option>
                    <option value="sheet8">{{ __('resource_ui.charset_sheet8') }}</option>
                    <option value="single4">{{ __('resource_ui.charset_single4') }}</option>
                </select>
            </div>
            <div>
                <label for="charset-character" class="form-label">{{ __('resource_ui.charset_character') }}</label>
                <select id="charset-character" data-charset-character class="form-select" disabled>
                    @foreach(range(0,7) as $character)
                        <option value="{{ $character }}">{{ $character+1 }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="charset-direction" class="form-label">{{ __('resource_ui.charset_row') }}</label>
                <select id="charset-direction" data-charset-direction class="form-select">
                    @foreach(range(0,3) as $direction)
                        <option value="{{ $direction }}">{{ $direction+1 }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <canvas data-charset-frame hidden role="img" aria-label="{{ __('resource_ui.charset_frame') }}" style="width:auto;height:auto;max-width:100%;image-rendering:pixelated;zoom:2"></canvas>
        <div class="d-flex flex-wrap gap-2 my-2">
            <button type="button" class="btn btn-secondary" data-charset-play disabled>{{ __('resource_ui.charset_play') }}</button>
            <button type="button" class="btn btn-secondary" data-charset-pause disabled>{{ __('resource_ui.charset_pause') }}</button>
            <button type="button" class="btn btn-secondary" data-charset-next disabled>{{ __('resource_ui.charset_next') }}</button>
        </div>
        <p data-charset-status role="status" class="small text-muted"
            data-choose="{{ __('resource_ui.charset_choose') }}" data-invalid="{{ __('resource_ui.charset_invalid') }}" data-reduced="{{ __('resource_ui.charset_reduced') }}"></p>
    </section>
    <noscript><p class="small text-muted">{{ __('resource_ui.charset_nojs') }}</p></noscript>
</div>
