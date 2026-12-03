@extends('errors.layout')
@section('title', __('error_ui.title_501'))
@section('kicker', '501')
@section('description', __('error_ui.description_501'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
