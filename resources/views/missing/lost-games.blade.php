@extends('layouts.app')
@section('pagetitle', __('lost_games.title'))
@section('content')
<div class="container" data-lost-game-register>
    <x-common.page-heading :title="__('lost_games.title')" :description="__('lost_games.help')" icon="fa-search">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('missing.index') }}">{{ __('contribute.all_gaps') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    <p role="status">{{ trans_choice('contribute.results', $games->total(), ['count'=>$games->total()]) }}</p>
    <ul class="list-group mb-3">
        @forelse($games as $game)
            <li class="list-group-item text-break" data-lost-game="{{ $game->id }}">
                <a href="{{ route('games.show', $game->id) }}">{{ $game->title }} @if($game->subtitle) — {{ $game->subtitle }} @endif</a>
                <span class="d-block">{{ __('lost_games.searching') }}</span>
                @auth
                    @if(!Auth::user()->isBanned())
                        <a class="btn btn-secondary mt-2" href="{{ route('preservation.lost-games.hint', $game->id) }}">{{ __('lost_games.hint_title') }}</a>
                    @endif
                @endauth
            </li>
        @empty
            <li class="list-group-item">{{ __('lost_games.empty') }}</li>
        @endforelse
    </ul>
    {{ $games->links('vendor.pagination.bootstrap-4') }}
</div>
@endsection
