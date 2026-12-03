@extends('layouts.app')
@section('pagetitle', trans('app.register_account'))
@section('content')
<div class="container">
    <h1>{{ __('app.register_account') }}</h1>
    {!! Breadcrumbs::render('register') !!}
    <form class="rm-auth-form" method="POST" action="{{ url('/register') }}">
        @csrf
        <x-common.form-errors :title="__('app.registration_failed')" />
        <div class="card">
            <h2 class="h5 card-header">{{ __('app.register_account') }}</h2>
            <div class="card-body">
                {!! Honeypot::generate('my_name', 'my_time') !!}
                <x-common.field name="name" :label="__('app.username')" maxlength="255" autocomplete="username" required />
                <x-common.field name="email" type="email" :label="__('app.email_address')" maxlength="255" autocomplete="email" required />
                <x-common.field name="password" type="password" :label="__('app.password')" minlength="8" maxlength="72" autocomplete="new-password" :help="__('design.registration_password_help')" required />
                <x-common.field name="password_confirmation" id="password-confirm" type="password" :label="__('design.password_confirmation')" minlength="8" maxlength="72" autocomplete="new-password" required />
                <x-common.field name="captcha" :label="__('design.captcha')" :restore="false" :help="__('design.captcha_help')" maxlength="255" autocomplete="off" required>
                    <x-slot:before><div class="rm-captcha mb-2">{!! captcha_img('rmarchiv', ['alt'=>__('design.captcha')]) !!}</div></x-slot:before>
                </x-common.field>
            </div>
            <div class="card-footer rm-form-actions">
                <button type="submit" class="btn btn-primary">{{ __('app.register') }}</button>
                <a href="{{ url('/login') }}">{{ __('app.login') }}</a>
            </div>
        </div>
    </form>
</div>
@endsection
