@extends('layouts.app')
@section('pagetitle', __('lost_games.hint_title'))
@section('content')
<div class="container" data-lost-game-hint-form>
    <x-common.page-heading :title="__('lost_games.hint_title')" :description="$entry->title" icon="fa-search">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('missing.lost-games') }}">{{ __('lost_games.title') }}</a></x-slot:actions>
    </x-common.page-heading>
    @if($submitted)
        <p role="status" class="card card-body">{{ __('lost_games.hint_received') }}</p>
    @else
        <p>{{ __('lost_games.hint_help') }}</p>
        <form class="card card-body" method="POST" action="{{ route('preservation.lost-games.hint.store', $entry->id) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <input type="hidden" name="generation" value="{{ $generation }}">
            <label for="recovery-hint" class="form-label">{{ __('lost_games.hint_label') }}</label>
            <textarea name="hint" id="recovery-hint" class="form-control mb-3" required maxlength="1000" rows="6"></textarea>
            <div class="form-check mb-3">
                <input type="checkbox" class="form-check-input" id="hint-confirm" name="confirm" value="1" required>
                <label for="hint-confirm" class="form-check-label">{{ __('lost_games.hint_confirm') }}</label>
            </div>
            <button type="submit" class="btn btn-primary">{{ __('lost_games.hint_submit') }}</button>
        </form>
    @endif
</div>
@endsection
