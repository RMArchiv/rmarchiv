@extends('errors.layout')
@section('title', __('error_ui.title_400'))
@section('kicker', '400')
@section('description', __('error_ui.description_400'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
