@extends('layouts.app')
@section('pagetitle', trans('app.games'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.games')" :eyebrow="__('home.archive')" icon="fa-gamepad">
            {!! Breadcrumbs::render('games') !!}
        </x-common.page-heading>
        {{-- filter --}}
        <x-games.filter :makers="$makers" :languages="$languages" :tags="$tags" :filters="$filters" :file-types="$fileTypes" :more-tags="$moreTags" :genres="$genres" :more-genres="$moreGenres" :catalog-view="$catalogView" />
        @include('games._saved-filters')
        <nav class="d-flex flex-wrap gap-1 mb-3" aria-label="{{ __('catalog_ui.alphabet') }}">
            @foreach(array_merge([''],range('A','Z'),['#']) as $letter)
                @php
                    $params = $filters;
                    unset($params['letter']);
                    if ($letter !== '') $params['letter'] = $letter;
                    $current = ($filters['letter'] ?? '') === $letter;
                @endphp
                <a class="btn btn-sm {{ $current ? 'btn-primary' : 'btn-secondary' }}" href="{{ url()->current().($params ? '?'.http_build_query($params) : '') }}"
                    @if($current) aria-current="true" @endif data-catalog-letter="{{ $letter }}" @if($letter === '#') aria-label="{{ __('catalog_ui.other_initial') }}" @endif>{{ $letter === '' ? __('app.filter.all') : $letter }}</a>
            @endforeach
        </nav>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <p class="rm-catalog-result-count m-0" id="catalog-results" tabindex="-1" data-catalog-total="{{ $games->total() }}">{{ trans_choice('catalog_ui.results', $games->total(), ['count'=>$games->total()]) }}</p>
            @if($games->total() > 0)
                <a class="btn btn-secondary" data-catalog-random href="{{ route('games.random', array_merge([$orderby,$direction],$filters)) }}">
                    <i class="fa fa-random" aria-hidden="true"></i> {{ __('catalog_ui.random_filtered') }}
                </a>
            @endif
            <nav class="rm-catalog-view-switch d-flex flex-wrap gap-2" aria-label="{{ __('catalog_ui.view_mode') }}">
                @foreach(['list'=>'fa-list','grid'=>'fa-th-large'] as $mode=>$icon)
                    @php
                        $viewParams = array_replace($filters, ['view'=>$mode]);
                        if ($games->currentPage() > 1) $viewParams['page'] = $games->currentPage();
                    @endphp
                    <a class="btn {{ $catalogView === $mode ? 'btn-primary' : 'btn-secondary' }}" href="{{ url()->current().'?'.http_build_query($viewParams) }}"
                        data-catalog-view="{{ $mode }}" @if($catalogView === $mode) aria-current="true" @endif>
                        <i class="fa {{ $icon }}" aria-hidden="true"></i> {{ __('catalog_ui.view_'.$mode) }}
                    </a>
                @endforeach
            </nav>
        </div>
        <div class="row" data-catalog-layout="{{ $catalogView }}">
            @if($catalogView === 'grid')
                @include('games._catalog-grid')
            @else
                @include('_partials.tables.game_table', ['games'=>$games,'orderby'=>$orderby,'direction'=>$direction])
            @endif
        </div>
    </div>
@endsection
