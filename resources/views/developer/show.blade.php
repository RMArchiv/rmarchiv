@extends('layouts.app')
@section('pagetitle', __('app.developer').': '.$developer->name)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$developer->name" :eyebrow="__('app.developer_profile')" icon="fa-user">
            <x-slot:actions>
                @can('manage-aliases')
                    @if($games->total() > 0)
                        <a class="btn btn-secondary" href="{{ route('archive-aliases.index', ['developer', $developer->id]) }}">{{ __('aliases.manage') }}</a>
                    @endif
                @endcan
            </x-slot:actions>
            {!! Breadcrumbs::render('developer', $developer) !!}
        </x-common.page-heading>
        <div class="row">
            @include('_partials.tables.game_table', ['games' => $games, 'orderby' => $orderby, 'direction' => $direction])
        </div>
    </div>
@endsection
