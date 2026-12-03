@extends('errors.layout')
@section('title', __('error_ui.title_401'))
@section('kicker', '401')
@section('description', __('error_ui.description_401'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
