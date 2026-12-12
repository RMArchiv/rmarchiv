@extends('layouts.app')
@section('pagetitle', __('lost_games.hints_title'))
@section('content')
<div class="container" data-lost-game-hints>
    <x-common.page-heading :title="__('lost_games.hints_title')" :description="$entry->title" icon="fa-search">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('preservation.lost-games.reviews', $entry->id) }}">{{ __('lost_games.reviews_title') }}</a><a class="btn btn-secondary" href="{{ route('preservation.lost-games.show', $entry->id) }}">{{ __('lost_games.moderation_title') }}</a></x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('lost_games.hints_help') }}</p>
    @forelse($hints as $hint)
        <article class="card card-body mb-3">
            <h2 class="h5">{{ __('lost_games.hint_number', ['id'=>$hint->id]) }}</h2>
            <p class="small">{{ __('lost_games.hint_revision', ['revision'=>$hint->revision]) }} · {{ $hint->created_at }}</p>
            <p class="text-break mb-0" style="white-space:pre-wrap">{{ $hint->hint }}</p>
        </article>
    @empty
        <p>{{ __('lost_games.hints_empty') }}</p>
    @endforelse
    {{ $hints->links('vendor.pagination.bootstrap-4') }}
</div>
@endsection
