@extends('layouts.app')
@section('pagetitle', __('events.create'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('events.create')" :eyebrow="__('events.title')" icon="fa-calendar">{!! Breadcrumbs::render('events.create') !!}</x-common.page-heading>
    @include('events._form')
</div>
@endsection
