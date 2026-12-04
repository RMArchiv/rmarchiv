@extends('layouts.app')
@section('pagetitle', __('library.title'))
@section('content')
<div class="container" data-library-index>
    <x-common.page-heading :title="__('library.title')" :description="__('library.private')" icon="fa-bookmark">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ action('SavegameManagerController@index') }}"><i class="fa fa-save" aria-hidden="true"></i> {{ __('app.savegame_manager') }}</a>
            <a class="btn btn-secondary" href="{{ route('library.export') }}" data-library-export><i class="fa fa-download" aria-hidden="true"></i> {{ __('library.export') }}</a>
            @if(config('playtime.enabled') === true)<a class="btn btn-secondary" href="{{ route('playtime.index') }}" data-playtime-overview-link>{{ __('playtime.overview') }}</a>@endif
            <a class="btn btn-secondary" href="{{ route('library.year') }}" data-library-year-link>{{ __('library.year_title') }}</a>
            <a class="btn btn-secondary" href="{{ route('playtime.privacy') }}">{{ __('playtime.privacy_title') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('library_removed'))<p role="status" class="alert alert-success">{{ __('library.removed') }}</p>@endif
    <div class="row g-2 mb-3">
        @foreach(\App\Models\UserGameState::STATUSES as $status)
            <div class="col-6 col-md-4 col-xl"><div class="card card-body p-3 h-100"><span class="small">{{ __('library.statuses.'.$status) }}</span><strong class="h4 mb-0">{{ $counts[$status] ?? 0 }}</strong></div></div>
        @endforeach
        <div class="col-6 col-md-4 col-xl"><div class="card card-body p-3 h-100"><span class="small">{{ __('library.favorite') }}</span><strong class="h4 mb-0">{{ $favorites }}</strong></div></div>
    </div>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('library.filter') }}</h2>
        <x-common.form-errors />
        <form method="GET" action="{{ route('library.index') }}" class="row g-3 align-items-end" data-library-filter>
            <div class="col-md-4"><label for="library-q" class="form-label">{{ __('app.search') }}</label><input id="library-q" name="q" type="search" maxlength="100" class="form-control" value="{{ $filters['q'] ?? '' }}"></div>
            <div class="col-md-3"><label for="library-status" class="form-label">{{ __('library.status') }}</label><select class="form-select" id="library-status" name="status"><option value="">{{ __('library.all') }}</option><option value="none" @selected(($filters['status'] ?? '')==='none')>{{ __('library.statuses.none') }}</option>@foreach(\App\Models\UserGameState::STATUSES as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '')===$status)>{{ __('library.statuses.'.$status) }}</option>@endforeach</select></div>
            <div class="col-md-3"><label for="library-sort" class="form-label">{{ __('library.sort') }}</label><select class="form-select" name="sort" id="library-sort"><option value="recent">{{ __('library.recent') }}</option><option value="oldest" @selected(($filters['sort'] ?? '')==='oldest')>{{ __('library.oldest') }}</option></select></div>
            <div class="col-md-2"><label class="form-check-label d-flex align-items-center gap-2"><input class="form-check-input" type="checkbox" name="favorite" value="1" @checked(!empty($filters['favorite']))>{{ __('library.favorite') }}</label></div>
            <div class="col-12 d-flex flex-wrap gap-2"><button type="submit" class="btn btn-primary">{{ __('library.filter') }}</button><a href="{{ route('library.index') }}" class="btn btn-secondary">{{ __('library.reset') }}</a></div>
        </form>
    </section>
    <p class="small text-muted" data-library-total="{{ $entries->total() }}">{{ __('library.results',['count'=>$entries->total()]) }}</p>
    @forelse($entries as $state)
        <article class="card card-body mb-3" data-library-game="{{ $state->game_id }}">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div class="text-break">
                    <h2 class="h5">@if($state->game)<a href="{{ route('games.show',$state->game_id) }}">{{ $state->game->title }}</a>@else{{ __('library.hidden',['id'=>$state->game_id]) }}@endif</h2>
                    <p class="mb-1">{{ __('library.statuses.'.($state->status ?? 'none')) }} @if($state->favorite)<span class="ms-2"><i class="fa fa-star" aria-hidden="true"></i> {{ __('library.favorite') }}</span>@endif</p>
                </div>
                @if($state->game)<div class="d-flex flex-wrap gap-2"><a class="btn btn-secondary" href="{{ route('library.edit',$state->game_id) }}">{{ __('library.edit') }}</a>@if(config('playtime.enabled') === true)<a class="btn btn-secondary" data-playtime-link href="{{ route('playtime.show',$state->game_id) }}">{{ __('playtime.title') }}</a>@endif</div>@endif
            </div>
            @if($state->note !== null)<p class="mt-2 mb-2 text-break" style="white-space:pre-wrap" data-library-note>{{ $state->note }}</p>@endif
            @if($state->game)
                @include('library._save-summary')
            @endif
            <details class="mt-2">
                <summary>{{ __('library.remove') }}</summary>
                <form method="POST" action="{{ route('library.remove',$state->game_id) }}" class="mt-2">
                    @csrf
                    <label class="form-check-label"><input type="checkbox" class="form-check-input" name="confirm" value="1" required> {{ __('library.confirm') }}</label>
                    <button class="btn btn-danger mt-2 d-block" type="submit">{{ __('library.remove') }}</button>
                </form>
            </details>
        </article>
    @empty
        <div class="card card-body" data-library-empty><p>{{ __('library.empty') }}</p><a class="btn btn-primary align-self-start" href="{{ url('/games') }}">{{ __('app.games') }}</a></div>
    @endforelse
    {{ $entries->links() }}
</div>
@endsection
