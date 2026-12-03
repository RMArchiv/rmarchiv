@extends('layouts.app')
@section('pagetitle', trans('app.games'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.games')" :eyebrow="__('home.archive')" icon="fa-gamepad">
            {!! Breadcrumbs::render('games') !!}
        </x-common.page-heading>
        {{-- filter --}}
        <x-games.filter :makers="$makers" :languages="$languages" :tags="$tags" :filters="$filters" :file-types="$fileTypes" :more-tags="$moreTags" :genres="$genres" :more-genres="$moreGenres" />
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
        <p class="rm-catalog-result-count" data-catalog-total="{{ $games->total() }}">{{ trans_choice('catalog_ui.results', $games->total(), ['count'=>$games->total()]) }}</p>
        <div class="row">
            @include('_partials.tables.game_table', [
                'games' => $games,
                'orderby' => $orderby,
                'direction' => $direction,
            ])
        </div>
    </div>
@endsection
