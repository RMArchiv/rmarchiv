@extends('layouts.app')
@section('pagetitle', __('user_pages_ui.all_comments').' – '.$user->name)
@section('content')
<div class="container">
    <x-common.page-heading :title="__('user_pages_ui.all_comments').' – '.$user->name" :eyebrow="__('home.community_kicker')" :description="__('user_pages_ui.comments_intro')" icon="fa-comments">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('users.show', $user->id) }}">{{ __('user_pages_ui.back') }}</a></x-slot:actions>
    </x-common.page-heading>
    <p class="text-muted">{{ trans_choice('user_pages_ui.comment_count', $comments->total(), ['count'=>$comments->total()]) }}</p>
    <div class="d-grid gap-3">
        @forelse($comments as $comment)
            @php
                $target = match($comment->content_type) {
                    'game' => $comment->game,
                    'news' => $comment->news,
                    'resource' => $comment->resource,
                    default => null,
                };
                $url = $target ? $comment->reportUrl() : null;
            @endphp
            @if($target && $url)
                <article class="card" data-user-comment="{{ $comment->id }}">
                    <div class="card-body text-break">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <h2 class="h5 mb-0"><a href="{{ $url }}">{{ $target->title }}</a></h2>
                            @if($comment->created_at)<time class="text-muted" datetime="{{ $comment->created_at->toAtomString() }}">{{ $comment->created_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>@endif
                        </div>
                        <p class="text-muted mt-2 mb-1">{{ __('user_pages_ui.type_'.$comment->content_type) }}
                            @if($comment->vote_up == 1 && $comment->vote_down == 0) · {{ __('app.rate_up') }}
                            @elseif($comment->vote_down == 1 && $comment->vote_up == 0) · {{ __('app.rate_down') }}@endif
                        </p>
                        <p class="mb-0">{{ \App\Helpers\InlineBoxHelper::plainExcerpt($comment->comment_md, $comment->comment_html, 500) }}</p>
                    </div>
                </article>
            @endif
        @empty
            <div class="card card-body"><x-common.state state="empty" :title="__('user_pages_ui.no_comments')" /></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $comments->onEachSide(1)->links('vendor.pagination.bootstrap-4') }}</div>
</div>
@endsection
