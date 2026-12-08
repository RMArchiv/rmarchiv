@extends('layouts.app')
@section('pagetitle', __('permissions_ui.edit_user'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('permissions_ui.edit_user').' – '.$user->name" :eyebrow="__('navigation.administration')" :description="__('permissions_ui.assignment_help')" icon="fa-user-shield">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('user.perm.user.index') }}">{{ __('permissions_ui.back') }}</a></x-slot:actions>
    </x-common.page-heading>
    @include('users.entrust.partials.nav')
    @if(session('status'))<x-common.state state="success" :title="session('status')" :announce="true" class="mb-3" />@endif
    <x-common.form-errors />
    @php
        $selectedRoles = session()->hasOldInput() ? (array)old('roles', []) : $assignedRoleIds;
        $selectedPermissions = session()->hasOldInput() ? (array)old('permissions', []) : $assignedPermissionIds;
    @endphp
    <form method="POST" action="{{ route('user.perm.user.update', $user) }}" class="d-grid gap-3">
        @csrf
        <p class="text-break mb-0">{{ $user->email }}</p>
        <x-common.state state="info" :title="__('permissions_ui.replace_help')" />
        @foreach([['roles',$roles,$selectedRoles],['permissions',$permissions,$selectedPermissions]] as [$kind,$items,$selected])
            <fieldset class="card card-body">
                <legend class="h5">{{ __('permissions_ui.'.($kind === 'roles' ? 'roles' : 'direct')) }}</legend>
                <div class="row g-3">
                    @forelse($items as $item)
                        @php($protected = $kind === 'roles' ? in_array($item->id, $protectedRoleIds) : ((!$isOwner && $item->name === 'admin-user') || (!$canManageBackup && $item->name === 'backup')))
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="form-check text-break">
                                <input class="form-check-input" type="checkbox" name="{{ $kind }}[]" id="{{ $kind }}_{{ $item->id }}" value="{{ $item->id }}" @checked((!$protected && in_array($item->id, $selected)) || ($kind === 'permissions' && $item->name === 'backup' && $protected && in_array($item->id, $assignedPermissionIds))) @disabled($protected)>
                                <label class="form-check-label" for="{{ $kind }}_{{ $item->id }}">
                                    {{ $item->name }}
                                    @if($item->display_name)<small class="text-muted d-block">{{ $item->display_name }}</small>@endif
                                    @if($protected)<small class="text-muted d-block">{{ __('permissions_ui.protected') }}</small>@endif
                                </label>
                            </div>
                        </div>
                    @empty
                        <div class="col-12"><x-common.state state="empty" :title="__('permissions_ui.empty')" /></div>
                    @endforelse
                </div>
            </fieldset>
        @endforeach
        <div class="rm-form-actions"><a class="btn btn-secondary" href="{{ route('user.perm.user.index') }}">{{ __('app.cancel') }}</a><button type="submit" class="btn btn-primary">{{ __('permissions_ui.save') }}</button></div>
    </form>
</div>
@endsection
