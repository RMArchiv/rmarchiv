@extends('layouts.app')
@section('pagetitle', __('permissions_ui.manage_role'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('permissions_ui.manage_role').' – '.($role->display_name ?: $role->name)" :eyebrow="__('navigation.administration')" :description="$role->description" icon="fa-shield-alt" />
    @include('users.entrust.partials.nav')
    <x-common.form-errors />
    @unless($canEditRole)
        <x-common.state state="forbidden" :title="__('permissions_ui.protected_role')" class="mb-3" />
    @endunless
    <div class="row g-3">
        <section class="col-lg-7">
            <div class="card card-body">
                <h2 class="h5">{{ __('permissions_ui.assigned') }} ({{ $perms->count() }})</h2>
                <div class="d-grid gap-2">
                    @forelse($perms as $item)
                        <article class="border rounded p-3 text-break" data-assigned-permission>
                            <h3 class="h6">{{ $item->display_name ?: $item->name }}</h3>
                            <p class="text-muted mb-1">{{ $item->name }}</p>
                            @if($item->description)<p>{{ $item->description }}</p>@endif
                            @if($canEditRole && $item->id && ($isOwner || $item->name !== 'admin-user'))
                                <x-common.confirm-delete :action="route('user.perm.removefromrole', [$roleid, $item->id])" />
                            @endif
                        </article>
                    @empty
                        <x-common.state state="empty" :title="__('permissions_ui.empty')" />
                    @endforelse
                </div>
            </div>
        </section>
        @if($canEditRole)
            <section class="col-lg-5">
                <div class="card">
                    @if($permstoadd->isNotEmpty())
                        <form method="POST" action="{{ route('user.perm.permtorole', $roleid) }}">
                            @csrf
                            <div class="card-body">
                                <h2 class="h5">{{ __('permissions_ui.add_permission') }}</h2>
                                <x-common.select-field name="perm" :label="__('permissions_ui.permissions')" required>
                                    <option value="">{{ __('permissions_ui.choose') }}</option>
                                    @foreach($permstoadd as $perm)
                                        <option value="{{ $perm->id }}" @selected(old('perm') == $perm->id)>{{ $perm->name }} – {{ $perm->display_name }}</option>
                                    @endforeach
                                </x-common.select-field>
                            </div>
                            <div class="card-footer rm-form-actions"><button class="btn btn-primary" type="submit">{{ __('permissions_ui.add_permission') }}</button></div>
                        </form>
                    @else
                        <div class="card-body"><x-common.state state="empty" :title="__('permissions_ui.no_available')" /></div>
                    @endif
                </div>
            </section>
        @endif
    </div>
</div>
@endsection
