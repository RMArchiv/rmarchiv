@extends('layouts.app')
@section('pagetitle', __('permissions_ui.user_permissions'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('permissions_ui.user_permissions')" :eyebrow="__('navigation.administration')" :description="__('permissions_ui.search_help')" icon="fa-users" />
    @include('users.entrust.partials.nav')
    <div class="card card-body mb-3">
        <form method="GET" action="{{ route('user.perm.user.index') }}" class="d-grid gap-2">
            <x-common.field name="q" type="search" :label="__('permissions_ui.search_help')" :value="$search" :restore="false" maxlength="255" />
            <div class="rm-form-actions"><button class="btn btn-primary" type="submit">{{ __('permissions_ui.search') }}</button>
                @if($search !== '')<a class="btn btn-secondary" href="{{ route('user.perm.user.index') }}">{{ __('permissions_ui.reset') }}</a>@endif
            </div>
        </form>
    </div>
    <div class="row g-3">
        @forelse($users as $user)
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card h-100" data-assignment-user="{{ $user->id }}">
                    <div class="card-body text-break">
                        <h2 class="h5">{{ $user->name }}</h2>
                        <p class="text-muted">{{ $user->email }}</p>
                        <dl class="mb-0">
                            <dt>{{ __('permissions_ui.roles') }}</dt><dd>{{ $user->roles->pluck('name')->implode(', ') ?: '—' }}</dd>
                            <dt>{{ __('permissions_ui.direct') }}</dt><dd>{{ $user->permissions->pluck('name')->implode(', ') ?: '—' }}</dd>
                        </dl>
                    </div>
                    <div class="card-footer">
                        @can('assign', $user)
                            <a class="btn btn-primary btn-sm" href="{{ route('user.perm.user.edit', $user) }}">{{ __('app.edit') }}</a>
                        @else
                            <span class="text-muted">{{ __('permissions_ui.protected') }}</span>
                        @endcan
                    </div>
                </article>
            </div>
        @empty
            <div class="col-12"><div class="card card-body"><x-common.state state="empty" :title="__('permissions_ui.no_users')" /></div></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $users->onEachSide(1)->links('vendor.pagination.bootstrap-4') }}</div>
</div>
@endsection
