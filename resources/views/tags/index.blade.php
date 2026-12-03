@extends('layouts.app')
@section('pagetitle', __('discovery_ui.tags'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('discovery_ui.tags')" :eyebrow="__('home.archive')" :description="__('discovery_ui.tags_intro')" icon="fa-tags">
        {!! Breadcrumbs::render('tags') !!}
        <x-slot:actions><a class="btn btn-secondary" href="{{ url('/games') }}">{{ __('home.explore') }}</a></x-slot:actions>
    </x-common.page-heading>
    <p class="text-muted">{{ trans_choice('discovery_ui.tag_count', $tags->total(), ['count'=>$tags->total()]) }}</p>
    <div class="row g-2">
        @forelse($tags as $tag)
            <div class="col-12 col-sm-6 col-lg-4">
                <article class="card card-body h-100 text-break" data-tag-card="{{ $tag->id }}">
                    <h2 class="h6 mb-1"><a href="{{ url('tags/game',$tag->id) }}">{{ $tag->title }}</a></h2>
                    <p class="text-muted mb-0">{{ trans_choice('discovery_ui.games', $tag->tag_relations_count, ['count'=>$tag->tag_relations_count]) }}</p>
                </article>
            </div>
        @empty
            <div class="col-12"><div class="card card-body"><x-common.state state="empty" :title="__('discovery_ui.no_tags')" /></div></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $tags->onEachSide(1)->links('vendor.pagination.bootstrap-4') }}</div>
</div>
@endsection
