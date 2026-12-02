@extends('layouts.app')
@section('pagetitle', trans('app.userlist_of').': '.$list->user->name.' - '.$list->title)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$list->title" :eyebrow="__('app.userlist')" icon="fa-list" :description="$list->user->name">
            {!! Breadcrumbs::render('userlist.show', $list->user, $list) !!}
        </x-common.page-heading>
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">
                        {{ $list->title }}
                    </div>
                    <div class="card-body">
                        {!! Markdown::convertToHtml($list->desc_md) !!}
                    </div>
                </div>
            </div>
        </div>
        <ul class="list-group rm-user-list-games">
            @forelse($games as $game)
                @include('_partials.tables.game_table_row', ['game' => $game, 'editableList' => $list])
            @empty
                <li class="list-group-item">{{ __('design.empty_game_list') }}</li>
            @endforelse
        </ul>
    </div>
@endsection