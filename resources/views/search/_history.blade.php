<section class="card card-body mb-3" data-rm-search-history hidden
    aria-labelledby="rm-history-title" data-empty="{{ __('discovery_ui.history_empty') }}"
    data-unavailable="{{ __('discovery_ui.history_unavailable') }}" data-cleared="{{ __('discovery_ui.history_cleared') }}"
    data-removed="{{ __('discovery_ui.history_removed') }}" data-remove="{{ __('discovery_ui.history_remove') }}">
    <h2 class="h5" id="rm-history-title">{{ __('discovery_ui.history_title') }}</h2>
    <p class="small text-muted mb-2" id="rm-history-help">{{ __('discovery_ui.history_help') }}</p>
    <div class="form-check mb-2">
        <input type="checkbox" class="form-check-input" id="rm-history-enable" aria-describedby="rm-history-help">
        <label class="form-check-label" for="rm-history-enable">{{ __('discovery_ui.history_enable') }}</label>
    </div>
    <div data-rm-history-content hidden>
        <ul class="list-unstyled d-grid gap-2 mb-2" data-rm-history-list></ul>
        <p class="small text-muted" data-rm-history-empty hidden>{{ __('discovery_ui.history_empty') }}</p>
        <button type="button" class="btn btn-secondary" data-rm-history-clear>{{ __('discovery_ui.history_clear') }}</button>
    </div>
    <p class="small mb-0 mt-2" role="status" data-rm-history-status></p>
</section>
