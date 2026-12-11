@extends('errors.layout')
@section('title', __('resource_collections.error_title'))
@section('kicker', (string)$status)
@section('description', __('resource_collections.error_'.(in_array($status,[401,403,404,405,409,419,422,429],true)?$status:'other')))
@section('actions')
    <p data-resource-collection-error="{{ $status }}">
        @if($status===401)
            <a class="rm-error-action" href="{{ url('/login') }}">{{ __('resource_collections.sign_in') }}</a>
        @elseif($status===403 || $status===404)
            <a class="rm-error-action" href="{{ route('resources',[],false) }}">{{ __('app.resources_overview') }}</a>
        @else
            <a class="rm-error-action" href="{{ route('resource-collections.index',[],false) }}">{{ __('resource_collections.manage') }}</a>
        @endif
    </p>
@endsection
