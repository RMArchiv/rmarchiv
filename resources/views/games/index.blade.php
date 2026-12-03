@extends('layouts.app')
@section('pagetitle', trans('app.games'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.games')" :eyebrow="__('home.archive')" icon="fa-gamepad">
            {!! Breadcrumbs::render('games') !!}
        </x-common.page-heading>
        {{-- filter --}}
        <x-games.filter :makers="$makers" :languages="$languages" :tags="$tags" :filters="$filters" :file-types="$fileTypes" />
        <p class="rm-catalog-result-count" data-catalog-total="{{ $games->total() }}">{{ trans_choice('catalog_ui.results', $games->total(), ['count'=>$games->total()]) }}</p>
        <div class="row">
            @include('_partials.tables.game_table', [
                'games' => $games,
                'orderby' => $orderby,
                'direction' => $direction,
            ])
        </div>
    </div>
@endsection
