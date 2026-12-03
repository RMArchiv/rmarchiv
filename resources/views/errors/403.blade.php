@extends('errors.layout')
@section('title', __('app.403_error'))
@section('kicker', '403')
@section('description', __('app.403_description'))
@section('actions')
    <a class="rm-error-action" href="{{ url('/') }}">{{ __('app.return_home') }}</a>
@endsection
