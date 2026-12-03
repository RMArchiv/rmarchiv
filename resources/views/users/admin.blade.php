@extends('layouts.app')
@section('pagetitle', __('app.user_administration'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.administration_of').': '.$user->name" :eyebrow="__('navigation.administration')" :description="__('permissions_ui.replace_role_help')" icon="fa-user-shield">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('user.perm.user.edit', $user) }}">{{ __('permissions_ui.edit_user') }}</a></x-slot:actions>
    </x-common.page-heading>
    <x-common.form-errors />
    <form class="card rm-logo-submit" method="POST" action="{{ url('users/admin', $user->id) }}">
        @csrf
        <div class="card-body">
            <x-common.select-field name="perm" :label="__('permissions_ui.replace_role')" required>
                <option value="">{{ __('permissions_ui.choose') }}</option>
                @foreach($perms as $perm)
                    <option value="{{ $perm->id }}" @selected(old('perm', $user->roles->first()?->id) == $perm->id)>{{ $perm->name }} – {{ $perm->display_name }}</option>
                @endforeach
            </x-common.select-field>
        </div>
        <div class="card-footer rm-form-actions"><a class="btn btn-secondary" href="{{ route('users.show', $user->id) }}">{{ __('app.cancel') }}</a><button class="btn btn-primary" type="submit">{{ __('permissions_ui.save') }}</button></div>
    </form>
</div>
@endsection
