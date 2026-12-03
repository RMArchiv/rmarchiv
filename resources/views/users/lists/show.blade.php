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
                        {!! \App\Helpers\InlineBoxHelper::renderMarkdown($list->desc_md,$list->desc_html,false) !!}
                    </div>
                </div>
            </div>
        </div>
        @can('update',$list)
            <section class="card card-body mb-3">
                <h2 class="h5">{{ __('collections.visibility') }}</h2>
                <p data-list-visibility="{{ $list->is_public ? 'public' : 'private' }}">{{ __('collections.'.($list->is_public ? 'public' : 'private')) }}</p>
                <form method="POST" action="{{ route('lists.visibility',$list->id) }}" data-list-visibility-form>
                    @csrf
                    <input type="hidden" name="visibility" value="{{ $list->is_public ? 'private' : 'public' }}">
                    @unless($list->is_public)
                        <p>{{ __('collections.publish_warning') }}</p>
                        <label class="form-check-label d-block mb-2"><input class="form-check-input" type="checkbox" name="confirm" value="1" required> {{ __('collections.confirm_publish') }}</label>
                    @endunless
                    <button class="btn btn-primary" type="submit">{{ __('collections.'.($list->is_public ? 'make_private' : 'publish')) }}</button>
                </form>
            </section>
        @endcan
        <ul class="list-group rm-user-list-games">
            @forelse($games as $game)
                @include('_partials.tables.game_table_row', ['game' => $game, 'editableList' => $list])
            @empty
                <li class="list-group-item">{{ __('design.empty_game_list') }}</li>
            @endforelse
        </ul>
    </div>
@endsection