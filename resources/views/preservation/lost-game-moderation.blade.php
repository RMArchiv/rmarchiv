@extends('layouts.app')
@section('pagetitle', __('lost_games.moderation_title'))
@section('content')
<div class="container" data-lost-game-moderation>
    <x-common.page-heading :title="__('lost_games.moderation_title')" :description="$entry->title" icon="fa-search">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('preservation.lost-games.reviews', $entry->id) }}">{{ __('lost_games.reviews_title') }}</a>
            <a class="btn btn-secondary" href="{{ route('preservation.lost-games') }}">{{ __('lost_games.moderation_title') }}</a>
            <a class="btn btn-secondary" href="{{ route('preservation.lost-games.hints', $entry->id) }}">{{ __('lost_games.hints_title') }}</a>
            <a class="btn btn-secondary" href="{{ route('preservation.status', $entry->id) }}">{{ __('preservation.title') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('lost_games.moderation_help') }}</p>
    @if(session('lost_game_saved'))
        <p class="alert alert-success" role="status">{{ __('lost_games.saved') }}</p>
    @endif
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('lost_games.state') }}</h2>
        <p data-current-state="{{ $state }}">{{ __('lost_games.'.$state) }}</p>
        <form method="POST" action="{{ route('preservation.lost-games.transition', $entry->id) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <label class="form-label" for="lost-game-next">{{ __('lost_games.action') }}</label>
            <select class="form-select mb-3" id="lost-game-next" name="state" required>
                <option value="" selected disabled>{{ __('lost_games.choose') }}</option>
                @foreach($actions as $action)
                    <option value="{{ $action }}">{{ __('lost_games.action_'.$action) }}</option>
                @endforeach
            </select>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="confirm" value="1" id="lost-game-confirm" required>
                <label class="form-check-label" for="lost-game-confirm">{{ __('lost_games.confirm') }}</label>
            </div>
            <button type="submit" class="btn btn-primary">{{ __('lost_games.save') }}</button>
        </form>
    </section>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('lost_games.history') }}</h2>
        <ul class="list-group list-group-flush">
            @forelse($history as $event)
                <li class="list-group-item text-break">#{{ $event->revision }} · {{ __('lost_games.'.$event->state) }} · {{ $event->created_at }}</li>
            @empty
                <li class="list-group-item">{{ __('lost_games.none') }}</li>
            @endforelse
        </ul>
        {{ $history->links('vendor.pagination.bootstrap-4') }}
    </section>
</div>
@endsection
