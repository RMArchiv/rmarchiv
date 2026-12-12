@extends('layouts.app')
@section('pagetitle', __($heading))
@section('content')
<div class="container">
    <x-common.page-heading :title="__($heading)" :eyebrow="__('contribute.gaps')" :description="__('contribute.'.$kind.'_desc')" icon="fa-archive">
        <x-slot:actions>@auth<a class="btn btn-secondary" href="{{ url('submit') }}">{{ __('contribute.title') }}</a>@if(\App\Support\GameVisibility::allowsInternalQa(Auth::user())) <a class="btn btn-secondary" href="{{ route('preservation.queue') }}">{{ __('preservation_queue.title') }}</a>@endif @endauth</x-slot:actions>
        {!! Breadcrumbs::render($breadcrumb) !!}
    </x-common.page-heading>
    <nav class="rm-gap-navigation" aria-label="{{ __('contribute.gaps') }}">
        @foreach(['all'=>'contribute.all_gaps','gamescreens'=>'app.missing_screenshots','gamefiles'=>'app.missing_gamefiles','gamedesc'=>'app.missing_gamedescriptions','notags'=>'app.games_without_tags'] as $key=>$label)
            <a href="{{ $key === 'all' ? route('missing.index') : url('missing/'.$key) }}" @if($key === $kind) aria-current="page" @endif>{{ __($label) }} @if(isset($counts[$key])) ({{ $counts[$key] }}) @endif</a>
        @endforeach
    </nav>
    @if(config('preservation.lost_game_register_enabled') === true)
        <p><a class="btn btn-secondary" href="{{ route('missing.lost-games') }}">{{ __('lost_games.title') }}</a></p>
    @endif
    @if($kind === 'all')
        <p class="text-muted">{{ __('contribute.gap_count_help') }}</p>
    @endif
    <p class="text-muted" role="status">{{ trans_choice('contribute.results', $games->total(), ['count'=>$games->total()]) }}</p>
    <div class="row">
        @include('_partials.tables.game_table', ['games'=>$games,'orderby'=>$orderby,'direction'=>$direction])
    </div>
</div>
@endsection
