@extends('errors.layout')
@section('title', __('error_ui.title_408'))
@section('kicker', '408')
@section('description', __('error_ui.description_408'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
