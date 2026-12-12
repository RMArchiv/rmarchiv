@extends('layouts.app')
@section('pagetitle', __('lost_games.moderation_title'))
@section('content')
<div class="container" data-lost-game-queue>
    <x-common.page-heading :title="__('lost_games.moderation_title')" :description="__('lost_games.moderation_help')" icon="fa-search">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('missing.lost-games') }}">{{ __('lost_games.title') }}</a></x-slot:actions>
    </x-common.page-heading>
    <form method="GET" action="{{ route('preservation.lost-games') }}" class="card card-body mb-3">
        <label class="form-label" for="lost-game-state">{{ __('lost_games.state') }}</label>
        <div class="d-flex flex-wrap gap-2">
            <select class="form-select" name="state" id="lost-game-state">
                @foreach(['pending','searching','rejected','withdrawn','recovered'] as $option)
                    <option value="{{ $option }}" @selected($state === $option)>{{ __('lost_games.'.$option) }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-primary">{{ __('preservation_queue.apply') }}</button>
        </div>
    </form>
    <p role="status">{{ trans_choice('contribute.results', $games->total(), ['count'=>$games->total()]) }}</p>
    <ul class="list-group mb-3">
        @forelse($games as $game)
            <li class="list-group-item text-break" data-lost-game-review="{{ $game->id }}">
                <a href="{{ route('preservation.lost-games.show', $game->id) }}">{{ $game->title }} @if($game->subtitle) — {{ $game->subtitle }} @endif</a>
            </li>
        @empty
            <li class="list-group-item">{{ __('app.search_nothing_found') }}</li>
        @endforelse
    </ul>
    {{ $games->links('vendor.pagination.bootstrap-4') }}
</div>
@endsection
