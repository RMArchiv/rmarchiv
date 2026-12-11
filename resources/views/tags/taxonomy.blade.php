@extends('layouts.app')
@section('pagetitle', __('genre_taxonomy.title'))
@section('content')
<div class="container" data-genre-taxonomy>
    <x-common.page-heading :title="__('genre_taxonomy.title')" :description="__('genre_taxonomy.intro')" icon="fa-tag" />
    <x-common.form-errors />
    @if(session('genre_taxonomy_saved'))
        <x-common.state state="success" :title="__('genre_taxonomy.saved')" :announce="true" class="mb-3" />
    @endif
    @if(!$state['ready'])
        <p data-genre-taxonomy-pending>{{ __('genre_taxonomy.pending') }}</p>
    @elseif($state['ambiguous'])
        <p data-genre-taxonomy-ambiguous>{{ __('genre_taxonomy.ambiguous_root') }}</p>
    @else
        <section class="card card-body mb-3">
            @if($state['root'] === null)
                <p>{{ __('genre_taxonomy.missing_root') }}</p>
                <form method="POST" action="{{ route('genre-taxonomy.store') }}" data-genre-root-create>
                    @csrf
                    <input type="hidden" name="action" value="root">
                    <input type="hidden" name="revision" value="{{ $state['revision'] }}">
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" id="genre-root-confirm" name="confirm" value="1" required>
                        <label for="genre-root-confirm" class="form-check-label">{{ __('genre_taxonomy.confirm') }}</label>
                    </div>
                    <button class="btn btn-primary" type="submit">{{ __('genre_taxonomy.create_root') }}</button>
                </form>
            @else
                <p>{{ __('genre_taxonomy.root') }}: <strong>Genre (#{{ $state['root'] }})</strong></p>
                <form method="POST" action="{{ route('genre-taxonomy.store') }}" data-genre-reparent>
                    @csrf
                    <input type="hidden" name="action" value="reparent">
                    <input type="hidden" name="revision" value="{{ $state['revision'] }}">
                    <label class="form-label" for="genre-tag-id">{{ __('genre_taxonomy.tag_id') }}</label>
                    <input class="form-control mb-2" id="genre-tag-id" name="tag_id" type="number" min="1" max="4294967295" required>
                    <label class="form-label" for="genre-parent-id">{{ __('genre_taxonomy.parent_id') }}</label>
                    <input class="form-control" id="genre-parent-id" name="parent_id" type="number" min="1" max="2147483647" aria-describedby="genre-parent-help">
                    <p class="form-text" id="genre-parent-help">{{ __('genre_taxonomy.parent_help') }}</p>
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" id="genre-parent-confirm" name="confirm" value="1" required>
                        <label for="genre-parent-confirm" class="form-check-label">{{ __('genre_taxonomy.confirm') }}</label>
                    </div>
                    <button type="submit" class="btn btn-primary">{{ __('genre_taxonomy.save') }}</button>
                </form>
            @endif
        </section>
    @endif
    @if($tags !== null)
        <section class="card card-body">
            <form method="GET" action="{{ route('genre-taxonomy.index') }}" class="mb-3">
                <label for="genre-search" class="form-label">{{ __('genre_taxonomy.search') }}</label>
                <input class="form-control mb-2" id="genre-search" name="q" value="{{ $term }}" maxlength="80">
                <button class="btn btn-secondary" type="submit">{{ __('genre_taxonomy.search') }}</button>
            </form>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th scope="col">{{ __('genre_taxonomy.id') }}</th><th scope="col">{{ __('genre_taxonomy.tag') }}</th><th scope="col">{{ __('genre_taxonomy.parent') }}</th></tr></thead>
                    <tbody>
                        @forelse($tags as $tag)
                            <tr><td>{{ $tag->id }}</td><td class="text-break">{{ $tag->title }}</td><td class="text-break">@if($tag->parent !== null) #{{ $tag->parent->id }} {{ $tag->parent->title }} @else {{ __('genre_taxonomy.none') }} @endif</td></tr>
                        @empty
                            <tr><td colspan="3">{{ __('genre_taxonomy.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $tags->links() }}
        </section>
    @endif
</div>
@endsection
