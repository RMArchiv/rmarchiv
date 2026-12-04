@extends('layouts.app')
@section('pagetitle', __('playtime.overview'))
@section('content')
<div class="container" data-playtime-overview>
    <x-common.page-heading :title="__('playtime.overview')" :description="__('playtime.overview_help')" icon="fa-clock-o">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('library.index') }}">{{ __('library.title') }}</a>
            <a class="btn btn-secondary" href="{{ route('playtime.privacy') }}">{{ __('playtime.privacy_title') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @php($duration = fn($seconds) => __('playtime.duration',['hours'=>intdiv((int)$seconds,3600),'minutes'=>intdiv((int)$seconds%3600,60),'seconds'=>(int)$seconds%60]))
    <div class="row g-3 mb-3">
        <div class="col-md-4"><section class="card card-body h-100"><h2 class="h5">{{ __('playtime.recorded_games') }}</h2><strong class="h4" data-playtime-games="{{ $summary->games }}">{{ $summary->games }}</strong></section></div>
        <div class="col-md-4"><section class="card card-body h-100"><h2 class="h5">{{ __('playtime.manual') }}</h2><strong class="h4 text-break" data-manual-total="{{ $summary->manual_seconds }}">{{ $duration($summary->manual_seconds) }}</strong></section></div>
        <div class="col-md-4"><section class="card card-body h-100"><h2 class="h5">{{ __('playtime.automatic') }}</h2><strong class="h4 text-break" data-automatic-total="{{ $summary->automatic_seconds }}">{{ $duration($summary->automatic_seconds) }}</strong></section></div>
    </div>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('library.filter') }}</h2>
        <form method="GET" action="{{ route('playtime.index') }}" class="row g-3 align-items-end">
            <div class="col-md-6"><label class="form-label" for="playtime-q">{{ __('app.search') }}</label><input id="playtime-q" name="q" type="search" maxlength="100" class="form-control" value="{{ $filters['q'] ?? '' }}"></div>
            <div class="col-md-6"><label class="form-label" for="playtime-sort">{{ __('library.sort') }}</label><select class="form-select" name="sort" id="playtime-sort">
                @foreach(['automatic','manual','title'] as $sort)
                    <option value="{{ $sort }}" @selected(($filters['sort'] ?? 'automatic')===$sort)>{{ __('playtime.sort_'.$sort) }}</option>
                @endforeach
            </select></div>
            <div class="col-12 d-flex flex-wrap gap-2"><button type="submit" class="btn btn-primary">{{ __('library.filter') }}</button><a class="btn btn-secondary" href="{{ route('playtime.index') }}">{{ __('library.reset') }}</a></div>
        </form>
    </section>
    <p class="small text-muted" data-playtime-results="{{ $entries->total() }}">{{ __('library.results',['count'=>$entries->total()]) }}</p>
    @forelse($entries as $entry)
        <article class="card card-body mb-3" data-playtime-game="{{ $entry->id }}">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div class="text-break"><h2 class="h5"><a href="{{ route('games.show',$entry->id) }}">{{ $entry->title }}</a></h2>@if($entry->subtitle)<p class="small mb-2">{{ $entry->subtitle }}</p>@endif</div>
                <a class="btn btn-secondary" href="{{ route('playtime.show',$entry->id) }}">{{ __('playtime.details') }}</a>
            </div>
            <dl class="row mb-0 mt-2">
                <dt class="col-sm-6">{{ __('playtime.manual') }}</dt><dd class="col-sm-6 text-break" data-row-manual="{{ $entry->manual_seconds }}">{{ $duration($entry->manual_seconds) }}</dd>
                <dt class="col-sm-6">{{ __('playtime.automatic') }}</dt><dd class="col-sm-6 text-break" data-row-automatic="{{ $entry->automatic_seconds }}">{{ $duration($entry->automatic_seconds) }}</dd>
            </dl>
        </article>
    @empty
        <div class="card card-body" data-playtime-empty><p>{{ __('playtime.overview_empty') }}</p><a class="btn btn-secondary align-self-start" href="{{ route('library.index') }}">{{ __('library.title') }}</a></div>
    @endforelse
    {{ $entries->links() }}
</div>
@endsection
