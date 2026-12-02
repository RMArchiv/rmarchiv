@extends('layouts.app')
@section('pagetitle', trans('app.games'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.games')" :eyebrow="__('home.archive')" icon="fa-gamepad">
            {!! Breadcrumbs::render('games') !!}
        </x-common.page-heading>
        {{-- filter --}}
        <x-games.filter :makers="$makers" :languages="$languages" :tags="$tags" />
        <div class="row">
            @include('_partials.tables.game_table', [
                'games' => $games,
                'orderby' => $orderby,
                'direction' => $direction,
            ])
        </div>
    </div>
@endsection
