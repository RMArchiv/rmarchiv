@extends('layouts.app')
@section('pagetitle', $cat->title)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$cat->title" :eyebrow="__('app.board_overview')" icon="fa-comments">
            {!! Breadcrumbs::render('forum', $cat) !!}
        </x-common.page-heading>
        @include('board._partials.search_form', ['searchCategory' => $cat, 'searchTerm' => ''])
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">
                        {{ $threads->links('vendor.pagination.bootstrap-4') }}
                    </div>
                    <ul class="list-group">
                        @foreach($threads as $thread)
                            <li class="list-group-item media rm-forum-topic">
                                <a class="float-end" href="{{ route('board.thread.show', $thread->id) }}"><span class="badge">{{ $thread->posts_count }}</span></a>
                                <a class="float-start" href="{{ url('users', $thread->user->id) }}"><img class="me-3" width="42px" src="//{{ config('app.avatar_path') }}?size=42&gender=male&id={{ $thread->user->id }}" alt="{{ $thread->user->name }}"></a>
                                <div class="thread-info">
                                    <div class="media-heading">
                                        @if($thread->closed == 1)
                                            <i class="fa fa-lock text-danger"></i>
                                        @endif
                                        @if($thread->votes_exists)
                                            <i class="fa fa-signal fa-rotate-270"></i>
                                        @endif
                                        <a @if(in_array($thread->id, $unreadThreadIds, true)) style="font-weight: bold;" @endif href="{{ route('board.thread.show', $thread->id) }}">{{ $thread->title }}</a>
                                        @isset($firstUnreadPosts[$thread->id])
                                            <a class="btn btn-sm btn-outline-primary ms-1" data-forum-first-unread href="{{ \App\Models\BoardPost::permalink($thread->id, $firstUnreadPosts[$thread->id]) }}" aria-label="{{ __('forum_read.first_in', ['thread' => $thread->title]) }}">{{ __('forum_read.first') }}</a>
                                        @endisset
                                    </div>
                                    <div class="media-body rm-forum-topic-meta">
                                        <a href="{{ route('board.cat.show', $cat->id) }}"><span @if(in_array($thread->id, $unreadThreadIds, true)) style="font-weight: bold;" @endif>{{ $cat->title }}</span></a>
                                        <span> • </span>
                                        {{ trans('app.created_at') }}
                                        <time datetime='{{ $thread->created_at }}' title='{{ $thread->created_at }}'>{{ \Carbon\Carbon::parse($thread->created_at)->diffForHumans() }}</time>
                                        <span> • </span>
                                        {{ trans('app.last_reply_at') }}
                                        <time datetime='{{ $thread->last_created_at }}' title='{{ $thread->last_created_at }}'>{{ \Carbon\Carbon::parse($thread->last_created_at)->diffForHumans() }}</time> {{ trans('app.by') }}
                                        <a href='{{ url('users', $thread->last_user->id) }}' class='usera' title="{{ $thread->last_user->name }}">
                                            <img width="16px" class="img-rounded" src='//{{ config('app.avatar_path') }}?size=16&gender=male&id={{ $thread->last_user->id }}' alt="{{ $thread->last_user->name }}"/>
                                        </a> <a href='{{ url('users', $thread->last_user->id) }}' class='user'>{{ $thread->last_user->name }}</a>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="card-footer">
                        {{ $threads->links('vendor.pagination.bootstrap-4') }}
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12 mb-3">
                @if(\Illuminate\Support\Facades\Gate::allows('create', \App\Models\BoardThread::class))
                    <div class="card">
                        <div class="card-header">
                            {{ trans('app.create_thread') }}
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('board.thread.store') }}">
                                @csrf
                            <input type="hidden" name="category" value="{{ $cat->id }}">
                            <div class='content'>
                                <x-common.form-errors />
                                <x-common.field name="topic" :label="__('app.topic_title')" required maxlength="255" />

                                <label for='msg'>{{ trans('app.message') }}:</label>
                                @include('_partials.markdown_editor')
                                @include('board._partials.draft_controls', ['draftKey' => 'topic:'.$cat->id])
                                <div><a href='#'>{{ trans('app.markdown_is_usable_here') }}</a></div>
                            </div>
                            <div class='foot'>
                                <input type='submit' class="btn btn-primary" value='{{ trans('app.submit') }}' id='submit'></div>
                            </form>
                        </div>
                    </div>
                @else
                    <div class="card">
                        <div class="card-header">
                            {{ trans('app.login_needed') }}
                        </div>
                        <div class="card-body">
                            {{ trans('app.login_needed_to_post') }}
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection