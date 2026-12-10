@extends('layouts.app')
@section('pagetitle', __('forum_subscription.title'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('forum_subscription.title')" :eyebrow="__('app.board_overview')" icon="fa-bookmark">
        <a href="{{ route('board.show') }}">{{ __('app.board_overview') }}</a>
    </x-common.page-heading>
    <p>{{ __('forum_subscription.help') }}</p>
    @if($topics->isEmpty())
        <x-common.state state="empty" :title="__('forum_subscription.empty')" />
    @else
        <ul class="list-group mb-3" data-forum-subscriptions>
            @foreach($topics as $topic)
                <li class="list-group-item" data-subscribed-thread="{{ $topic->id }}">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="text-break">
                            @if($topic->available)
                                <a class="fw-semibold" href="{{ route('board.thread.show', $topic->id) }}">{{ $topic->title }}</a>
                                <div class="small">{{ $topic->category_title }} · {{ $topic->closed ? __('forum_moderation.closed') : __('forum_moderation.open') }}</div>
                                @isset($firstUnreadPosts[$topic->id])
                                    <a class="btn btn-sm btn-secondary mt-2" data-subscription-unread href="{{ \App\Models\BoardPost::permalink($topic->id, $firstUnreadPosts[$topic->id]) }}">{{ __('forum_read.first') }}</a>
                                @else
                                    <span class="d-block small">{{ __('forum_read.all_read') }}</span>
                                @endisset
                            @else
                                <span>{{ __('forum_subscription.unavailable', ['thread' => $topic->id]) }}</span>
                            @endif
                        </div>
                        @include('board._partials.subscription_form', ['subscriptionId' => $topic->id, 'subscribed' => true])
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $topics->links('vendor.pagination.bootstrap-4') }}
    @endif
</div>
@endsection
