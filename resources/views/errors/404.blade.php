@extends('layouts.app')
@section('pagetitle', trans('app.404_error'))
@section('content')
    <div class="container py-4">
        <div class="card">
            <div class="card-body">
                <h1 class="h3">{{ trans('app.404_error') }}</h1>
                <p>{{ trans('app.404_description') }}</p>
                <a class="btn btn-primary" href="{{ route('home') }}">{{ trans('app.return_home') }}</a>
            </div>
        </div>
    </div>
@endsection
