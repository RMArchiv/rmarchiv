@extends('errors.layout')
@php
    $prefix=$collection?'resource_collections.':'resource_favorites.';
    $index=$collection?'resource-collections.index':'resource-favorites.index';
@endphp
@section('title', __($prefix.'error_title'))
@section('kicker', (string)$status)
@section('description', __($prefix.'error_'.(in_array($status,[401,403,404,405,409,419,422,429],true)?$status:'other')))
@section('actions')
    <p @if($collection) data-resource-collection-error="{{ $status }}" @else data-resource-favorite-error="{{ $status }}" @endif>
        @if($status===401)
            <a class="rm-error-action" href="{{ url('/login') }}">{{ __($prefix.'sign_in') }}</a>
        @elseif($status===403 || $status===404)
            <a class="rm-error-action" href="{{ route('resources',[],false) }}">{{ __('app.resources_overview') }}</a>
        @else
            <a class="rm-error-action" href="{{ route($index,[],false) }}">{{ __($prefix.'manage') }}</a>
        @endif
    </p>
@endsection
