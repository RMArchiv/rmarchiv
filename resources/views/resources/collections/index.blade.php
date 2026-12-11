@extends('layouts.app')
@section('pagetitle', __('resource_collections.title'))
@section('content')
<div class="container" data-resource-collections-index>
    <x-common.page-heading :title="__('resource_collections.title')" :description="__('resource_collections.private')" icon="fa-folder-open">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('resources') }}">{{ __('app.resources_overview') }}</a>
            <a class="btn btn-secondary" href="{{ route('library.all-privacy') }}">{{ __('resource_collections.privacy') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('resource_collection_saved'))
        <p role="status" class="alert alert-success">{{ __('resource_collections.saved') }}</p>
    @endif
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('resource_collections.create') }}</h2>
        <form method="POST" action="{{ route('resource-collections.create') }}" data-resource-collection-create>
            @csrf
            <input type="hidden" name="generation" value="{{ $generation }}">
            <label class="form-label" for="collection-title">{{ __('resource_collections.name') }}</label>
            <input class="form-control mb-2" id="collection-title" name="title" type="text" maxlength="120" required>
            <button type="submit" class="btn btn-primary">{{ __('resource_collections.create') }}</button>
        </form>
    </section>
    <p class="small text-muted">{{ __('resource_collections.total',['count'=>$rows->total()]) }}</p>
    @forelse($rows as $row)
        <article class="card card-body mb-3" data-resource-collection-row="{{ $row->id }}">
            <h2 class="h5 text-break"><a href="{{ route('resource-collections.show',[$row->id]) }}">{{ $row->title }}</a></h2>
            <p class="small text-muted mb-0">{{ __('resource_collections.updated') }} <time datetime="{{ \Carbon\Carbon::parse($row->updated_at)->toAtomString() }}">{{ \Carbon\Carbon::parse($row->updated_at)->toDateString() }}</time></p>
        </article>
    @empty
        <p data-resource-collections-empty>{{ __('resource_collections.empty') }}</p>
    @endforelse
    {{ $rows->links() }}
</div>
@endsection
