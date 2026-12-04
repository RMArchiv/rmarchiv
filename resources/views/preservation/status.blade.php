@extends('layouts.app')
@section('pagetitle', __('preservation.title'))
@section('content')
<div class="container" data-archive-status>
    <x-common.page-heading :title="__('preservation.title')" :description="$title" icon="fa-archive">
        <x-slot:actions>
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
</div>
@endsection
