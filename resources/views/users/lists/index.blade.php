@extends('layouts.app')
@section('pagetitle', trans('app.userlists'))
@section('content')
    <div class="container" id="content">
        <x-common.page-heading :title="__('app.userlists')" :description="$owner->name" :eyebrow="__('navigation.account')" icon="fa-list">
            <x-slot:actions>
                @if(Auth::check() && (int) Auth::id() === (int) $owner->id)
                    @can('create', \App\Models\UserList::class)
                        <a class="btn btn-secondary" href="{{ route('lists.export') }}" data-collections-export>{{ __('collections.export') }}</a>
                        <x-common.iconbutton class="btn-primary" icon="fa fa-plus" :href="url('lists/create')">{{ __('app.create_userlist') }}</x-common.iconbutton>
                    @endcan
                @endif
            </x-slot:actions>
            {!! Breadcrumbs::render('userlist.index', $owner) !!}
        </x-common.page-heading>
        <div class="table-responsive rm-scroll-table card" tabindex="0" role="region" aria-label="{{ __('app.userlists') }}">
            <table id="pouetbox_prodlist" class="table pagedtable">
                <thead>
                <tr class="sortable">
                    <th>{{ trans('app.list') }}</th>
                    <th>{{ trans('app.games') }}</th>
                    <th>{{ trans('app.created_at') }}</th>
                    <th>{{ trans('app.actions') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($lists as $list)
                    <tr>
                        <td><a href="{{ action('UserListController@show', [$list->user_id, $list->id]) }}">{{ $list->title }}</a>
                            @if((int)Auth::id() === (int)$owner->id)<span class="d-block small text-muted">{{ __('collections.'.($list->isPubliclyVisible() ? 'public' : 'private')) }}</span>@endif
                        </td>
                        <td>{{ $list->count }}</td>
                        <td>{{ $list->created_at }}</td>
                        <td>
                            @can('update',$list)
                                <a class="btn btn-secondary mb-1" href="{{ route('lists.edit',$list->id) }}">{{ __('collections.edit') }}</a>
                            @endcan
                            @can('delete', $list)
                                <button type="button" class="btn btn-primary d-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#modal-{{ $list->id }}">
                                    <i class="fa fa-trash" aria-hidden="true"></i><span>{{ trans('app.delete') }}</span>
                                </button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4">{{ __('design.empty_lists') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @foreach($lists as $list)
            @can('delete', $list)
                <div class="modal fade" id="modal-{{ $list->id }}" tabindex="-1" aria-labelledby="modal-label-{{ $list->id }}" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h2 class="modal-title fs-5" id="modal-label-{{ $list->id }}">{{ trans('app.confirm_delete') }}</h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ trans('app.close') }}"></button>
                            </div>
                            <div class="modal-body">
                                <dl class="mb-0">
                                    <dt>{{ trans('app.name') }}</dt><dd>{{ $list->title }}</dd>
                                    <dt>{{ trans('app.games') }}</dt><dd>{{ $list->count }}</dd>
                                </dl>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('app.cancel') }}</button>
                                <form method="POST" action="{{ action('UserListController@delete', $list->id) }}" class="m-0">
                                    @csrf
                                    <button type="submit" class="btn btn-danger d-flex align-items-center gap-1">
                                        <i class="fa fa-trash" aria-hidden="true"></i><span>{{ trans('app.confirm_delete') }}</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endcan
        @endforeach
    </div>
@endsection
