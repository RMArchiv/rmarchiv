@extends('layouts.app')
@section('pagetitle', __('design.reference'))
@section('content')
<div class="container py-3">
    <header class="mb-4">
        <h1>{{ __('design.reference') }}</h1>
        <p>{{ __('design.preview_help') }}</p>
        <x-common.theme-control id="rm-theme-preview" />
    </header>
    <div class="row g-3">
        <section class="col-lg-6">
            <div class="card h-100">
                <h2 class="h5 card-header">{{ __('design.typography') }}</h2>
                <div class="card-body">
                    <h3 class="h3">{{ __('design.preview') }}</h3>
                    <p>{{ __('design.preview_help') }}</p>
                    <p><a href="#design-controls">{{ __('design.controls') }}</a> · <small class="rm-muted">{{ __('design.example') }}</small></p>
                    <h4 class="h6">{{ __('design.colors') }}</h4>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach(['bg', 'surface', 'raised', 'accent', 'fg', 'success', 'warning', 'error'] as $token)
                        <div class="rm-token-swatch" style="--swatch: var(--rm-{{ $token }})"><span aria-hidden="true"></span><code>{{ $token }}</code></div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
        <section class="col-lg-6" id="design-controls">
            <div class="card h-100">
                <h2 class="h5 card-header">{{ __('design.controls') }}</h2>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <x-common.iconbutton icon="fa fa-check" class="btn-primary">{{ __('design.primary') }}</x-common.iconbutton>
                        <x-common.iconbutton icon="fa fa-arrow-right" href="#design-states">{{ __('design.secondary') }}</x-common.iconbutton>
                        <button class="btn btn-secondary" type="button" disabled>{{ __('design.disabled') }}</button>
                    </div>
                    <x-common.field name="design-field" :label="__('design.field')" :help="__('design.preview_help')" :placeholder="__('design.placeholder')" :restore="false" />
                    <x-common.field name="design-invalid" :label="__('design.field_error')" :error="__('design.error_help')" :restore="false" />
                    <div class="mb-3">
                        <label for="design-select" class="form-label">{{ __('design.select') }}</label>
                        <select id="design-select" class="form-select"><option>{{ __('design.example') }}</option><option>{{ __('design.secondary') }}</option></select>
                    </div>
                    <div class="form-check mb-3"><input class="form-check-input" id="design-checkbox" type="checkbox"><label class="form-check-label" for="design-checkbox">{{ __('design.checkbox') }}</label></div>
                    <div class="mb-3"><label for="design-disabled" class="form-label">{{ __('design.disabled') }}</label><input id="design-disabled" class="form-control" disabled value="{{ __('design.example') }}"></div>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @foreach(['success','warning','error','info','disabled','forbidden'] as $state)
                            <x-common.status-badge :state="$state" />
                        @endforeach
                    </div>
                    <x-common.progressbar :percent="64" :has-text="true" />
                </div>
            </div>
        </section>
        <section class="col-12" id="design-states">
            <h2 class="h4 mt-2">{{ __('design.states') }}</h2>
            <div class="row g-3">
                @foreach(['empty', 'loading', 'error', 'forbidden', 'disabled', 'success', 'info'] as $state)
                    <div class="col-md-6"><x-common.state :state="$state">{{ __('design.'.$state.'_help') }}</x-common.state></div>
                @endforeach
            </div>
        </section>
    </div>
</div>
@endsection
