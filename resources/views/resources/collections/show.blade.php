@extends('layouts.app')
@section('pagetitle', __('resource_collections.title'))
@section('content')
<div class="container" data-resource-collection-detail="{{ $metadata->id }}">
    <x-common.page-heading :title="$metadata->title" :description="__('resource_collections.private')" icon="fa-folder-open">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('resource-collections.index') }}">{{ __('resource_collections.title') }}</a>
            <a class="btn btn-secondary" href="{{ route('resources') }}">{{ __('app.resources_overview') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('resource_collection_saved'))
        <p role="status" class="alert alert-success">{{ __('resource_collections.saved') }}</p>
    @endif
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('resource_collections.rename') }}</h2>
        <form method="POST" action="{{ route('resource-collections.rename',[$metadata->id]) }}" data-resource-collection-rename>
            @csrf
            <input type="hidden" name="generation" value="{{ $generation }}">
            <input type="hidden" name="revision" value="{{ $metadata->revision }}">
            <label class="form-label" for="collection-title">{{ __('resource_collections.name') }}</label>
            <input class="form-control mb-2" id="collection-title" name="title" type="text" maxlength="120" required value="{{ $metadata->title }}">
            <button type="submit" class="btn btn-primary">{{ __('resource_collections.rename') }}</button>
        </form>
    </section>
    <section class="mb-3">
        <h2 class="h5">{{ __('resource_collections.items',['count'=>$rows->total()]) }}</h2>
        <p>{{ __('resource_collections.add_hint') }} <a href="{{ route('resources') }}">{{ __('app.resources_overview') }}</a></p>
        @forelse($rows as $row)
            @php
                $entry=$resources->get($row->resource_id);
                $linkable=\App\Support\ResourceFavoriteVisibility::linkable($entry);
                $resourceTitle=$linkable ? $entry->title : __('resource_favorites.unavailable',['id'=>$row->resource_id]);
            @endphp
            <article class="card card-body mb-2" data-resource-collection-item="{{ $row->resource_id }}">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <h3 class="h6 text-break" style="min-width:0;max-width:100%">@if($linkable)<a href="{{ route('resources.show',[$entry->type,$entry->cat,$entry->id]) }}">{{ $resourceTitle }}</a>@else{{ $resourceTitle }}@endif</h3>
                    <form method="POST" action="{{ route('resource-collections.replace-item',[$metadata->id,$row->resource_id]) }}">
                        @csrf
                        <input type="hidden" name="generation" value="{{ $generation }}">
                        <input type="hidden" name="value" value="0">
                        <button class="btn btn-secondary" type="submit" aria-label="{{ __('resource_collections.remove_named',['title'=>$resourceTitle]) }}">{{ __('resource_collections.remove_item') }}</button>
                    </form>
                </div>
            </article>
        @empty
            <p data-resource-collection-items-empty>{{ __('resource_collections.items_empty') }}</p>
        @endforelse
        {{ $rows->links() }}
    </section>
    <section class="card card-body">
        <h2 class="h5">{{ __('resource_collections.delete') }}</h2>
        <p>{{ __('resource_collections.delete_hint') }}</p>
        <form method="POST" action="{{ route('resource-collections.remove',[$metadata->id]) }}" data-resource-collection-delete>
            @csrf
            <input type="hidden" name="generation" value="{{ $generation }}">
            <input type="hidden" name="revision" value="{{ $metadata->revision }}">
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="collection-delete-confirm" name="confirm" value="1" required>
                <label class="form-check-label" for="collection-delete-confirm">{{ __('resource_collections.confirm_delete') }}</label>
            </div>
            <button type="submit" class="btn btn-danger">{{ __('resource_collections.delete') }}</button>
        </form>
    </section>
</div>
@endsection
