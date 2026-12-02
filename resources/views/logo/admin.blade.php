@extends('layouts.app')
@section('pagetitle', __('logo_ui.admin_title'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('logo_ui.admin_title')" :eyebrow="__('navigation.administration')" :description="__('logo_ui.admin_intro')" icon="fa-image" />
    <p class="text-muted">{{ trans_choice('logo_ui.count', $logos->total(), ['count'=>$logos->total()]) }}</p>
    <div class="row g-3">
        @forelse($logos as $logo)
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card h-100" data-logo-card="{{ $logo->id }}">
                    <div class="card-body">
                        <h2 class="h5 text-break">{{ $logo->title }}</h2>
                        <img class="img-fluid d-block mx-auto mb-3" loading="lazy" src="{{ route('logo.show', $logo->id) }}" alt="{{ $logo->title }}">
                        <div class="d-flex flex-wrap gap-3">
                            <span data-logo-up>{{ __('logo_ui.up', ['count'=>(int)$logo->votes_up]) }}</span>
                            <span data-logo-down>{{ __('logo_ui.down', ['count'=>(int)$logo->votes_down]) }}</span>
                        </div>
                    </div>
                    <div class="card-footer rm-form-actions">
                        <x-common.confirm-delete :action="action('LogoController@delete', $logo->id)" />
                    </div>
                </article>
            </div>
        @empty
            <div class="col-12"><div class="card card-body"><x-common.state state="empty" :title="__('logo_ui.admin_empty')" /></div></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $logos->onEachSide(1)->links('vendor.pagination.bootstrap-4') }}</div>
</div>
@endsection
