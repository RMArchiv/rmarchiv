@extends('layouts.app')
@section('pagetitle', __('permissions_ui.permissions'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('permissions_ui.permissions')" :eyebrow="__('navigation.administration')" :description="__('permissions_ui.permissions_intro')" icon="fa-shield-alt" />
    @include('users.entrust.partials.nav')
    <x-common.form-errors />
    <div class="row g-3">
        <section class="col-lg-7" aria-labelledby="rm-existing">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5" id="rm-existing">{{ __('permissions_ui.existing') }} ({{ $perms->count() }})</h2>
                    <div class="d-grid gap-2">
                        @forelse($perms as $item)
                            <article class="border rounded p-3 text-break" data-permission-item>
                                <h3 class="h6 mb-1">{{ $item->display_name ?: $item->name }}</h3>
                                <p class="text-muted mb-1">{{ $item->name }}</p>
                                @if($item->description)<p class="mb-0">{{ $item->description }}</p>@endif
                            </article>
                        @empty
                            <x-common.state state="empty" :title="__('permissions_ui.empty')" />
                        @endforelse
                    </div>
                </div>
            </div>
        </section>
        <section class="col-lg-5" aria-labelledby="rm-create">
            <form method="POST" action="{{ route('user.perm.perm.store') }}" class="card">
                @csrf
                <div class="card-body d-grid gap-3">
                    <h2 class="h5 mb-0" id="rm-create">{{ __('permissions_ui.permissions_create') }}</h2>
                    @include('users.entrust.partials.definition-fields')
                </div>
                <div class="card-footer rm-form-actions">
                    <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
