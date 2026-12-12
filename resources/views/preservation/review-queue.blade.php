@extends('layouts.app')
@section('pagetitle', __('preservation_queue.title'))
@section('content')
<div class="container" data-preservation-queue>
    <x-common.page-heading :title="__('preservation_queue.title')" :description="__('preservation_queue.help')" icon="fa-archive">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('missing.index') }}">{{ __('contribute.all_gaps') }}</a>
            @if(config('preservation.lost_game_register_enabled') === true)
                <a class="btn btn-secondary" href="{{ route('preservation.lost-games') }}">{{ __('lost_games.moderation_title') }}</a>
            @endif
        </x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('preservation_queue.scope') }}</p>
    <form method="GET" action="{{ route('preservation.queue') }}" class="card card-body mb-3">
        <label for="preservation-filter" class="form-label">{{ __('preservation_queue.filter') }}</label>
        <div class="d-flex flex-wrap gap-2">
            <select id="preservation-filter" class="form-select" name="filter">
                @foreach($filters as $option)
                    <option value="{{ $option }}" @selected($filter === $option)>{{ __('preservation_queue.'.$option) }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-primary">{{ __('preservation_queue.apply') }}</button>
        </div>
    </form>
    <p role="status" data-queue-total="{{ $games->total() }}">{{ trans_choice('contribute.results', $games->total(), ['count'=>$games->total()]) }}</p>
    <ul class="list-group mb-3">
        @forelse($games as $game)
            <li class="list-group-item text-break" data-queue-game="{{ $game->id }}">
                <a href="{{ route('preservation.status', $game->id) }}">{{ $game->title }} @if($game->subtitle) — {{ $game->subtitle }} @endif</a>
            </li>
        @empty
            <li class="list-group-item">{{ __('app.search_nothing_found') }}</li>
        @endforelse
    </ul>
    {{ $games->links('vendor.pagination.bootstrap-4') }}
</div>
@endsection
