@extends('layouts.app')
@section('pagetitle', __('design.reset_password'))
@section('content')
<div class="container">
    <h1>{{ __('design.reset_password') }}</h1>
    <form method="POST" action="{{ url('/password/reset') }}" class="rm-auth-form">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-common.form-errors />
        <div class="card">
            <div class="card-body">
                <x-common.field name="email" type="email" :label="__('app.email_address')" :value="$email ?? ''" autocomplete="email" required />
                <x-common.field name="password" type="password" :label="__('app.password')" autocomplete="new-password" required />
                <x-common.field name="password_confirmation" id="password-confirm" type="password" :label="__('design.password_confirmation')" autocomplete="new-password" required />
            </div>
            <div class="card-footer rm-form-actions">
                <button type="submit" class="btn btn-primary">{{ __('design.reset_password') }}</button>
                <a href="{{ url('/login') }}">{{ __('app.login') }}</a>
            </div>
        </div>
    </form>
</div>
@endsection
