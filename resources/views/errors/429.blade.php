@extends('errors.layout')
@section('title', __('error_ui.title_429'))
@section('kicker', '429')
@section('description', __('error_ui.description_429'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
