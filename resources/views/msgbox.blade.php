@extends('layouts.app')
@section('pagetitle', $title)
@section('content')
<div class="container">
    <x-common.page-heading :title="$title" :eyebrow="__('home.archive')" icon="fa-circle-check" />
    <section class="card card-body">
        <x-common.state state="success" :title="$msg" :announce="true">
            <a class="btn btn-primary" href="{{ $redirect_to }}">{{ $redirect }}</a>
        </x-common.state>
    </section>
</div>
@endsection
