@extends('layouts.app')
@section('pagetitle', __('staff_archive.title'))
@section('content')
    <div class="container" data-staff-archive>
        <x-common.page-heading :title="__('staff_archive.title')" :eyebrow="__('navigation.administration')" icon="fa-lock" />
        <p>{{ __('staff_archive.description') }}</p>
        <form method="GET" action="{{ route('staff.archive') }}" class="mb-3">
            <label for="staff-archive-query" class="form-label">{{ __('app.search') }}</label>
            <div class="d-flex flex-wrap gap-2">
                <input id="staff-archive-query" class="form-control" type="search" name="q" value="{{ $term }}" maxlength="255">
                <button class="btn btn-primary" type="submit">{{ __('app.search') }}</button>
                <a class="btn btn-secondary" href="{{ route('staff.archive') }}">{{ __('catalog_ui.reset') }}</a>
            </div>
        </form>
        <section class="card mb-3" aria-labelledby="staff-games">
            <div class="card-header"><h2 class="h5 mb-0" id="staff-games">{{ __('app.games') }}</h2></div>
            <ul class="list-group list-group-flush">
                @forelse($games as $game)
                    <li class="list-group-item text-break"><a data-staff-game="{{ $game->id }}" href="{{ route('games.show', $game->id) }}">{{ $game->title }} @if($game->subtitle) — {{ $game->subtitle }} @endif</a></li>
                @empty
                    <li class="list-group-item">{{ __('app.search_nothing_found') }}</li>
                @endforelse
            </ul>
            @if($games->hasPages())<div class="card-footer">{{ $games->links('vendor.pagination.bootstrap-4') }}</div>@endif
        </section>
        <section class="card mb-3" aria-labelledby="staff-developers">
            <div class="card-header"><h2 class="h5 mb-0" id="staff-developers">{{ __('app.developers') }}</h2></div>
            <ul class="list-group list-group-flush">
                @forelse($developers as $developer)
                    <li class="list-group-item text-break"><a data-staff-developer="{{ $developer->id }}" href="{{ route('developer.show', $developer->id) }}">{{ $developer->name }}</a></li>
                @empty
                    <li class="list-group-item">{{ __('app.search_nothing_found') }}</li>
                @endforelse
            </ul>
            @if($developers->hasPages())<div class="card-footer">{{ $developers->links('vendor.pagination.bootstrap-4') }}</div>@endif
        </section>
    </div>
@endsection
