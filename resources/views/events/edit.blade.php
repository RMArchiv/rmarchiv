@extends('layouts.app')
@section('pagetitle', __('events.edit'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('events.edit')" :eyebrow="$event->title" icon="fa-calendar">{!! Breadcrumbs::render('events.edit', $event) !!}</x-common.page-heading>
    @include('events._form')
</div>
@endsection
