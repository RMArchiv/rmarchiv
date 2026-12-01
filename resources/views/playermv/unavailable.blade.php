@extends('layouts.app')
@section('pagetitle', trans('app.webplayer').': '.$game->title)
@section('content')
<div class="container">
    <div class="page-header">
        <h1>{{ $game->title }}</h1>
        {!! Breadcrumbs::render('webplayer', $game, $gamefileid) !!}
    </div>
    <div class="alert alert-warning" role="status">{{ trans('app.player_mv_unavailable') }}</div>
    <a class="btn btn-secondary" href="{{ route('games.show', $game) }}">{{ trans('app.games') }}</a>
</div>
@endsection
