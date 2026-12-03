@extends('errors.layout')
@section('title', __('error_ui.title_503'))
@section('kicker', '503')
@section('description', __('error_ui.description_503'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
