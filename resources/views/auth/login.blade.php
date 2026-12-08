@extends('layouts.app')
@section('pagetitle', trans('app.login'))
@section('content')
<div class="container">
    <h1>{{ __('app.login') }}</h1>
    {!! Breadcrumbs::render('login') !!}
    <form method="POST" action="{{ url('/login') }}" class="rm-auth-form">
        @csrf
        <x-common.form-errors />
        <div class="card">
            <h2 class="h5 card-header">{{ __('app.login') }}</h2>
            <div class="card-body">
                @if(config('oidc.enabled'))
                    <div class="mb-3"><a class="btn btn-secondary" href="{{ route('oidc.redirect') }}">{{ __('design.sso_login') }}</a></div>
                    <hr>
                @endif
                <x-common.field name="email" type="email" :label="__('app.email_address')" autocomplete="username" required />
                <x-common.field name="password" type="password" :label="__('app.password')" autocomplete="current-password" required />
                <div class="form-check">
                    <input class="form-check-input" id="remember-login" type="checkbox" name="remember" @checked(old('remember'))>
                    <label class="form-check-label" for="remember-login">{{ __('app.remember_login') }}</label>
                </div>
            </div>
            <div class="card-footer rm-form-actions">
                <button type="submit" class="btn btn-primary">{{ __('app.login') }}</button>
                <a href="{{ url('/password/reset') }}">{{ __('app.password_reset') }}</a>
                <a href="{{ url('/register') }}">{{ __('app.register') }}</a>
                @if(\App\Services\PrivacyDeliveryStore::enabled())
                    <a href="{{ route('privacy-delivery.login') }}">{{ __('privacy_delivery.title') }}</a>
                @endif
            </div>
        </div>
    </form>
</div>
@endsection
