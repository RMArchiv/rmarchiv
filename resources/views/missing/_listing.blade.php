@extends('layouts.app')
@section('pagetitle', __($heading))
@section('content')
<div class="container">
    <x-common.page-heading :title="__($heading)" :eyebrow="__('contribute.gaps')" :description="__('contribute.'.$kind.'_desc')" icon="fa-archive">
        <x-slot:actions>@auth<a class="btn btn-secondary" href="{{ url('submit') }}">{{ __('contribute.title') }}</a>@endauth</x-slot:actions>
        {!! Breadcrumbs::render($breadcrumb) !!}
    </x-common.page-heading>
    <nav class="rm-gap-navigation" aria-label="{{ __('contribute.gaps') }}">
        @foreach(['gamescreens'=>'app.missing_screenshots','gamefiles'=>'app.missing_gamefiles','gamedesc'=>'app.missing_gamedescriptions','notags'=>'app.games_without_tags'] as $key=>$label)
            <a href="{{ url('missing/'.$key) }}" @if($key === $kind) aria-current="page" @endif>{{ __($label) }}</a>
        @endforeach
    </nav>
    <p class="text-muted" role="status">{{ trans_choice('contribute.results', $games->total(), ['count'=>$games->total()]) }}</p>
    <div class="row">
        @include('_partials.tables.game_table', ['games'=>$games,'orderby'=>$orderby,'direction'=>$direction])
    </div>
</div>
@endsection
