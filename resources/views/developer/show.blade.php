@extends('layouts.app')
@section('pagetitle', __('app.developer').': '.$developer->name)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$developer->name" :eyebrow="__('app.developer_profile')" icon="fa-user">
            {!! Breadcrumbs::render('developer', $developer) !!}
        </x-common.page-heading>
        <div class="row">
            @include('_partials.tables.game_table', ['games' => $games, 'orderby' => $orderby, 'direction' => $direction])
        </div>
    </div>
@endsection
