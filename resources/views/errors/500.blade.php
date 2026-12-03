@extends('errors.layout')
@section('title', __('error_ui.title_500'))
@section('kicker', '500')
@section('description', __('error_ui.description_500'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
