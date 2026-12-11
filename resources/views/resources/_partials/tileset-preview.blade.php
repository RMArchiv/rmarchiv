@php
    $query = request()->query->all();
    $zoom = in_array($query['preview_zoom'] ?? null, ['1', '2', '4'], true) ? $query['preview_zoom'] : '1';
    $backgrounds = [
        'light' => '#f4f4f4',
        'dark' => '#242424',
        'checker' => 'repeating-conic-gradient(#aaa 0% 25%, #eee 0% 50%) 0 0 / 24px 24px',
    ];
    $background = in_array($query['preview_background'] ?? null, array_keys($backgrounds), true)
        ? $query['preview_background'] : 'checker';
@endphp
<form method="GET" action="{{ $resourceUrl }}#tileset-preview" class="d-flex flex-wrap gap-2 align-items-end mb-2" data-tileset-controls>
    <div>
        <label for="preview-zoom" class="form-label">{{ __('resource_ui.preview_zoom') }}</label>
        <select id="preview-zoom" name="preview_zoom" class="form-select">
            @foreach(['1','2','4'] as $factor)
                <option value="{{ $factor }}" @selected($zoom === $factor)>{{ $factor }}×</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="preview-background" class="form-label">{{ __('resource_ui.preview_background') }}</label>
        <select id="preview-background" name="preview_background" class="form-select">
            @foreach(array_keys($backgrounds) as $choice)
                <option value="{{ $choice }}" @selected($background === $choice)>{{ __('resource_ui.preview_background_'.$choice) }}</option>
            @endforeach
        </select>
    </div>
    <button class="btn btn-secondary" type="submit">{{ __('resource_ui.apply') }}</button>
</form>
<p class="small text-muted" id="tileset-preview-help">{{ __('resource_ui.tileset_hint') }}</p>
<div id="tileset-preview" role="region" aria-label="{{ __('resource_ui.tileset_region') }}" aria-describedby="tileset-preview-help"
    tabindex="0" data-tileset-zoom="{{ $zoom }}" data-tileset-background="{{ $background }}"
    class="border rounded mb-2" style="max-width:100%;max-height:400px;overflow:auto;background:{{ $backgrounds[$background] }}">
    <img data-resource-preview src="{{ route('storage.resource.preview', [$resource->id, 480]) }}" alt="{{ __('resource_ui.preview_alt', ['title' => $resource->title]) }}"
        decoding="async" style="display:block;width:auto;max-width:none;max-height:none;border-radius:0;image-rendering:pixelated;zoom:{{ $zoom }}" />
</div>
