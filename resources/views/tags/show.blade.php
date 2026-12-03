@extends('layouts.app')
@section('pagetitle', __('discovery_ui.tags').': '.$tag->title)
@section('content')
<div class="container">
    <x-common.page-heading :title="$tag->title" :eyebrow="__('discovery_ui.tags')" icon="fa-tag">
        {!! Breadcrumbs::render('tag', $tag) !!}
        <x-slot:actions><a class="btn btn-secondary" href="{{ url('/tags') }}">{{ __('discovery_ui.all_tags') }}</a></x-slot:actions>
    </x-common.page-heading>
    <p class="text-muted" data-tag-count>{{ trans_choice('discovery_ui.games', $games->total(), ['count'=>$games->total()]) }}</p>
    <div class="row">
        @include('_partials.tables.game_table', ['id'=>$tag->id,'games'=>$games,'orderby'=>$orderby,'direction'=>$direction])
    </div>
</div>
@endsection
