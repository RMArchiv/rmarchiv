@props(['id' => 'rm-theme-footer'])
<div data-rm-theme-control class="rm-theme-control" hidden>
    <label for="{{ $id }}">{{ __('design.appearance') }}</label>
    <select id="{{ $id }}" data-rm-theme-select class="form-select form-select-sm" aria-describedby="{{ $id }}-help">
        <option value="classic">{{ __('design.classic') }}</option>
        <option value="modern" selected>{{ __('design.modern') }}</option>
    </select>
    <span id="{{ $id }}-help" class="small">{{ __('design.local') }}</span>
    <span data-rm-theme-note role="status" class="small" hidden>{{ __('design.temporary') }}</span>
</div>
