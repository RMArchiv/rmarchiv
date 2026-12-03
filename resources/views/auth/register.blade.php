@extends('layouts.app')
@section('pagetitle', trans('app.register_account'))
@section('content')
<div class="container">
    <h1>{{ __('app.register_account') }}</h1>
    {!! Breadcrumbs::render('register') !!}
    @php($assisted = request()->query('method', old('registration_method', 'captcha')) === 'assisted')
    <form class="rm-auth-form" method="POST" action="{{ url('/register') }}">
        <input type="hidden" name="registration_method" value="{{ $assisted ? 'assisted' : 'captcha' }}">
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
                @if($assisted)
                    <p>{{ __('registration_ui.assisted_intro') }}</p>
                    <x-common.field name="registration_code" type="password" :label="__('registration_ui.code')" :restore="false" :help="__('registration_ui.code_help')" minlength="64" maxlength="64" autocomplete="off" spellcheck="false" required />
                    <p><a href="mailto:webmaster@rmarchiv.de?subject={{ rawurlencode(__('registration_ui.request_subject')) }}">{{ __('registration_ui.request_code') }}</a></p>
                    <p class="form-text">{{ __('registration_ui.request_help') }}</p>
                    <a href="{{ route('register', ['method'=>'captcha']) }}">{{ __('registration_ui.use_image') }}</a>
                @else
                    <x-common.field name="captcha" :label="__('design.captcha')" :restore="false" :help="__('design.captcha_help')" maxlength="255" autocomplete="off" required>
                        <x-slot:before><div class="rm-captcha mb-2">{!! captcha_img('rmarchiv', ['alt'=>__('design.captcha')]) !!}</div></x-slot:before>
                    </x-common.field>
                    <a href="{{ route('register', ['method'=>'assisted']) }}">{{ __('registration_ui.use_assisted') }}</a>
                @endif
            </div>
            <div class="card-footer rm-form-actions">
                <button type="submit" class="btn btn-primary">{{ __('app.register') }}</button>
                <a href="{{ url('/login') }}">{{ __('app.login') }}</a>
            </div>
        </div>
    </form>
</div>
@endsection
