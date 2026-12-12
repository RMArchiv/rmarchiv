@extends('layouts.app')
@section('pagetitle', __('preservation.title'))
@section('content')
<div class="container" data-archive-status>
    <x-common.page-heading :title="__('preservation.title')" :description="$title" icon="fa-archive">
        <x-slot:actions>
            @if($lost_game_moderation_available ?? false)
                <a class="btn btn-secondary" href="{{ route('preservation.lost-games.show', $game_id) }}">{{ __('lost_games.moderation_title') }}</a>
            @endif
            <a class="btn btn-secondary" href="{{ route('preservation.queue') }}">{{ __('preservation_queue.title') }}</a>
            <a class="btn btn-secondary" href="{{ route('preservation.duplicates') }}">{{ __('preservation.duplicates_title') }}</a>
            <a class="btn btn-primary" data-provenance-link href="{{ route('preservation.sources',$game_id) }}">{{ __('preservation.provenance') }}</a>
            <a class="btn btn-secondary" href="{{ route('games.show',$game_id) }}">{{ __('preservation.back') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('preservation.internal') }}</p>
    <div class="row g-3 mb-3">
        <div class="col-md-6"><section class="card card-body h-100"><h2 class="h5">{{ __('preservation.score') }}</h2><strong class="h3" data-archive-score>{{ $fulfilled }} / {{ $applicable }}</strong><p class="mb-0">{{ __('preservation.score_help') }}</p></section></div>
        <div class="col-md-6"><section class="card card-body h-100"><h2 class="h5">{{ __('preservation.availability') }}</h2><strong class="h3" data-archive-available>{{ $available_files }}</strong><p class="mb-0">{{ __('preservation.availability_help') }}</p></section></div>
    </div>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('preservation.criteria') }}</h2>
        <dl class="row mb-0">
            @foreach($criteria as $key=>$state)
                <dt class="col-sm-8">{{ __('preservation.'.$key) }}</dt>
                <dd class="col-sm-4" data-archive-criterion="{{ $key }}" data-state="{{ $state }}">{{ __('preservation.state_'.$state) }}</dd>
            @endforeach
        </dl>
        <p class="small mb-0">{{ __('preservation.assessed') }} <time datetime="{{ $assessed_at }}">{{ $assessed_at }}</time></p>
    </section>
    <section class="card card-body mb-3" data-archive-fixity>
        <h2 class="h5">{{ __('preservation.fixity_title') }}</h2>
        <p>{{ __('preservation.fixity_help') }}</p>
        @forelse($checks as $check)
            <div class="d-flex flex-wrap gap-2 justify-content-between border-top py-2" data-fixity-state="{{ $check['state'] }}">
                <span>{{ __('preservation.file') }} #{{ $check['file_id'] }}</span>
                <span>{{ __('preservation.fixity_'.$check['state']) }}</span>
                <span class="text-break">{{ $check['checked_at'] ?? __('preservation.unspecified') }}</span>
            </div>
        @empty
            <p class="mb-0">{{ __('preservation.fixity_empty') }}</p>
        @endforelse
    </section>
</div>
@endsection
