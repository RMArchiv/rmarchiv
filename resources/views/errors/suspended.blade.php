@extends('errors.layout')
@section('title', __('app.account_suspended'))
@section('kicker', '403')
@section('description', __('app.account_suspended_description'))
@section('actions')
    <p data-p04-suspended-contact>{{ __('p04privacy.suspended') }}</p>
    <form method="POST" action="{{ url('/logout') }}">@csrf<button class="rm-error-action" type="submit">{{ __('app.logout') }}</button></form>
@endsection
