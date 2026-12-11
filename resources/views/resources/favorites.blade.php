@extends('layouts.app')
@section('pagetitle', __('resource_favorites.title'))
@section('content')
<div class="container" data-resource-favorites-index>
    <x-common.page-heading :title="__('resource_favorites.title')" :description="__('resource_favorites.private')" icon="fa-star">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('resources') }}">{{ __('app.resources_overview') }}</a>
            <a class="btn btn-secondary" href="{{ route('library.all-privacy') }}">{{ __('resource_favorites.privacy') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('resource_favorite_saved'))
        <p role="status" class="alert alert-success">{{ __('resource_favorites.saved') }}</p>
    @endif
    <p class="small text-muted" data-resource-favorites-total="{{ $rows->total() }}">{{ __('resource_favorites.total',['count'=>$rows->total()]) }}</p>
    @forelse($rows as $row)
        @php
            $entry=$resources->get($row->resource_id);
            $linkable=$entry && in_array($entry->type,['gfx','sfx','scripts','tools'],true) && is_string($entry->cat) && preg_match('/\A[a-zA-Z0-9_-]+\z/D',$entry->cat);
            $favoriteTitle=$linkable ? $entry->title : __('resource_favorites.unavailable',['id'=>$row->resource_id]);
        @endphp
        <article class="card card-body mb-3" data-resource-favorite-row="{{ $row->resource_id }}">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div class="text-break" style="min-width:0;max-width:100%">
                    <h2 class="h5 mb-1">@if($linkable)<a href="{{ route('resources.show',[$entry->type,$entry->cat,$entry->id]) }}">{{ $favoriteTitle }}</a>@else{{ $favoriteTitle }}@endif</h2>
                    <p class="small text-muted mb-0">{{ __('resource_favorites.since') }} <time datetime="{{ \Carbon\Carbon::parse($row->created_at)->toAtomString() }}">{{ \Carbon\Carbon::parse($row->created_at)->toDateString() }}</time></p>
                </div>
                @include('resources._partials.favorite-form',['favoriteId'=>$row->resource_id,'favoriteTitle'=>$favoriteTitle,'favoriteSelected'=>true,'favoriteGeneration'=>$generation])
            </div>
        </article>
    @empty
        <div class="card card-body" data-resource-favorites-empty>
            <p>{{ __('resource_favorites.empty') }}</p>
            <a class="btn btn-primary align-self-start" href="{{ route('resources') }}">{{ __('app.resources_overview') }}</a>
        </div>
    @endforelse
    {{ $rows->links() }}
</div>
@endsection
