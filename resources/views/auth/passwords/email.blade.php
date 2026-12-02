@extends('layouts.app')
@section('pagetitle', __('design.reset_request'))
@section('content')
<div class="container">
    <h1>{{ __('design.reset_request') }}</h1>
    <div class="rm-auth-form">
        @if(session('status'))
            <x-common.state state="success" :announce="true" class="mb-3">{{ session('status') }}</x-common.state>
        @endif
        <x-common.form-errors />
        <form method="POST" action="{{ url('/password/email') }}" class="card">
            @csrf
            <div class="card-body">
                <x-common.field name="email" type="email" :label="__('app.email_address')" autocomplete="email" required />
            </div>
            <div class="card-footer rm-form-actions">
                <button type="submit" class="btn btn-primary">{{ __('design.send_reset_link') }}</button>
                <a href="{{ url('/login') }}">{{ __('app.login') }}</a>
            </div>
        </form>
    </div>
</div>
@endsection
