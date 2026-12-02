@extends('layouts.app')
@section('pagetitle', $event->title)
@section('content')
<div class="container">
    <x-common.page-heading :title="$event->title" :eyebrow="__('events.title')" icon="fa-calendar">
        <x-slot:actions>
            @can('update', $event)<a class="btn btn-secondary" href="{{ route('events.edit', $event->id) }}"><i class="fa fa-edit" aria-hidden="true"></i> {{ __('app.edit') }}</a>@endcan
            @if($reg_user->isEmpty() && $event->registrationStatus() === 'open')
                @can('register', $event)<a class="btn btn-primary" href="{{ route('events.register', $event->id) }}">{{ __('events.register') }}</a>@endcan
            @endif
        </x-slot:actions>
        {!! Breadcrumbs::render('events.show', $event) !!}
    </x-common.page-heading>
    <div class="rm-event-detail">
        <section class="card" aria-labelledby="event-description">
            <h2 class="card-header h5 mb-0" id="event-description">{{ __('app.description') }}</h2>
            <div class="card-body rm-editorial-prose">{!! \App\Helpers\InlineBoxHelper::renderMarkdown($event->description, null, false) !!}</div>
            @if($event->user)<div class="card-footer">{{ __('app.submitted_by') }} <a href="{{ url('users', $event->user_id) }}">{{ $event->user->name }}</a></div>@endif
        </section>
        <aside class="card" aria-labelledby="event-registration">
            <h2 class="card-header h5 mb-0" id="event-registration">{{ __('events.registration') }}</h2>
            <div class="card-body">
                <div class="rm-event-statuses mb-3">
                    <span class="rm-event-status">{{ __('events.phase_'.$event->phase()) }}</span>
                    <span class="rm-event-status" data-status="{{ $event->registrationStatus() }}">{{ __('events.registration_'.$event->registrationStatus()) }}</span>
                    @if($reg_user->isNotEmpty())<span class="rm-event-status" data-status="open">{{ __('events.registered') }}</span>@endif
                </div>
                @include('events._facts')
                @include('events._capacity')
                @if($reg_user->isEmpty() && $event->registrationStatus() === 'open')
                    @can('register', $event)<a class="btn btn-primary w-100 mt-3" href="{{ route('events.register', $event->id) }}">{{ __('events.register') }}</a>@endcan
                @endif
            </div>
        </aside>
    </div>
    <section class="card mt-3" aria-labelledby="event-share">
        <h2 class="card-header h5 mb-0" id="event-share">{{ __('app.link') }}</h2>
        <div class="card-body"><label class="form-label" for="event-link">{{ __('events.share_private') }}</label><input id="event-link" class="form-control" readonly value="{{ route('events.show', $event->id) }}"></div>
    </section>
    <section class="card mt-3" aria-labelledby="event-comments">
        <h2 class="card-header h5 mb-0" id="event-comments">{{ __('app.comments') }}</h2>
        <div class="card-body">
            @forelse($event->comments as $comment)
                <article class="rm-news-comment" id="c{{ $comment->id }}">
                    <div class="rm-editorial-prose">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @if($comment->user)<a href="{{ url('users', $comment->user_id) }}">{{ $comment->user->name }}</a>@endif
                            <time datetime="{{ $comment->created_at->toAtomString() }}">{{ $comment->created_at->diffForHumans() }}</time>
                            @if($comment->vote_up)<span>{{ __('app.rate_up') }}</span>@elseif($comment->vote_down)<span>{{ __('app.rate_down') }}</span>@endif
                            @include('reports._partials.report-button', ['reportType'=>'comment','reportId'=>$comment->id,'reportLabel'=>$event->title])
                        </div>
                        {!! \App\Helpers\InlineBoxHelper::renderMarkdown($comment->comment_md, $comment->comment_html) !!}
                    </div>
                </article>
            @empty
                <x-common.state state="empty" :title="__('app.no_comments_available')" />
            @endforelse
        </div>
        @can('create', [\App\Models\Comment::class, 'event'])
            <div class="card-body border-top">
                <h3 class="h5">{{ __('app.add_comment') }}</h3>
                <x-common.form-errors />
                <form method="POST" action="{{ action('CommentController@add') }}">
                    @csrf
                    <input type="hidden" name="content_id" value="{{ $event->id }}">
                    <input type="hidden" name="content_type" value="event">
                    @if(\App\Helpers\CheckRateableHelper::checkRateable('event', $event->id, Auth::id()))
                        <fieldset class="mb-3"><legend class="fs-6">{{ __('events.rating') }}</legend>
                            @foreach(['up'=>'app.rate_up','neut'=>'app.rate_neut','down'=>'app.rate_down'] as $value=>$label)
                                <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="rating" id="event-rating-{{ $value }}" value="{{ $value }}" @checked(old('rating', 'neut') === $value)><label class="form-check-label" for="event-rating-{{ $value }}">{{ __($label) }}</label></div>
                            @endforeach
                        </fieldset>
                    @endif
                    <label class="form-label" for="msg">{{ __('app.add_comment') }}</label>
                    @include('_partials.markdown_editor', ['editorError'=>$errors->has('msg'),'uploadUrl'=>route('attachment.content', ['context'=>'comment'], false)])
                    @error('msg')<div class="text-danger" id="msg-error">{{ $message }}</div>@enderror
                    <p class="form-text">{{ __('content_media.comment_help') }}</p>
                    <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
                </form>
            </div>
        @endcan
    </section>
</div>
@endsection
