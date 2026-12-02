@extends('layouts.app')
@section('pagetitle', trans('app.resources_overview'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.resources_overview')" :eyebrow="__('home.archive')" icon="fa-folder-open">
            {!! Breadcrumbs::render('ressources') !!}
        </x-common.page-heading>
        @include('resources._partials.nav')
        <div class="row">
            <div class="col-md-12">
                <x-resource.table :title="$title" :resources="$resources" :commentsmax="$commentsmax" />
            </div>
        </div>
    </div>

@endsection
