@extends('layouts.app')
@section('pagetitle', trans('app.webplayer').': '.$game->title)
@section('content')
<div class="container">
    <x-common.page-heading :title="$game->title" :description="$game->subtitle" :eyebrow="__('app.webplayer')" icon="fa-gamepad">
        {!! Breadcrumbs::render('webplayer', $game, $gamefileid) !!}
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('games.show', $game) }}">{{ __('error_ui.back_game') }}</a></x-slot:actions>
    </x-common.page-heading>
    <x-common.state state="disabled" :title="__('app.player_mv_unavailable')" :announce="true" />
</div>
@endsection
