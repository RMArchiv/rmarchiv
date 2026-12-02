@extends('layouts.app')
@section('pagetitle', $maker->title)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$maker->title" :eyebrow="__('app.maker')" icon="fa-code">
            {!! Breadcrumbs::render('maker.show', $maker) !!}
        </x-common.page-heading>
        <div class="row">
            @include('_partials.tables.game_table', ['games' => $games, 'orderby' => $orderby, 'direction' => $direction])
        </div>
    </div>
@endsection
