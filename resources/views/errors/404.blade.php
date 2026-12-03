@extends('errors.layout')
@section('title', __('app.404_error'))
@section('kicker', '404')
@section('description', __('app.404_description'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
