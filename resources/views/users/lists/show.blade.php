@extends('layouts.app')
@section('pagetitle', trans('app.userlist_of').': '.$list->user->name.' - '.$list->title)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$list->title" :eyebrow="__('app.userlist')" icon="fa-list" :description="$list->user->name">
            <x-slot:actions>
                @can('update',$list)<a class="btn btn-primary" data-collection-edit-link href="{{ route('lists.edit',$list->id) }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ __('collections.edit') }}</a>@endcan
            </x-slot:actions>
            {!! Breadcrumbs::render('userlist.show', $list->user, $list) !!}
        </x-common.page-heading>
        @if(session('collection_saved'))<p role="status" class="alert alert-success" data-collection-saved>{{ __('collections.saved') }}</p>@endif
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
        @if(session('collection_order_saved'))<p role="status" class="alert alert-success" data-collection-order-saved>{{ __('collections.order_saved') }}</p>@endif
        @can('update',$list)
            @if($games->count()>1)<p class="small text-muted">{{ __('collections.order_help') }}</p>@endif
        @endcan
        <ul class="list-group rm-user-list-games">
            @forelse($games as $game)
                @include('_partials.tables.game_table_row', ['game' => $game, 'editableList' => $list, 'collectionMove'=>['up'=>!$loop->first,'down'=>!$loop->last]])
            @empty
                <li class="list-group-item">{{ __('design.empty_game_list') }}</li>
            @endforelse
        </ul>
    </div>
@endsection