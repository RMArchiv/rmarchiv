@extends('layouts.app')
@section('pagetitle', trans('app.news').': '.$news->title)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$news->title" :eyebrow="__('app.news')" icon="fa-newspaper">
            <x-slot:actions>
                @if(Auth::check() && Auth::user()->settings?->is_admin && \Gate::allows('delete', $news))
                    <form action="{{ route('news.destroy', $news->id) }}" method="POST" class="m-0">
                        @csrf
                        @method('DELETE')
                        <x-common.iconbutton icon="fa fa-trash" type="submit">{{ __('app.delete') }}</x-common.iconbutton>
                    </form>
                @endif
                @can('approve', $news)
                    <form method="POST" action="{{ url('news/'.$news->id.'/approve/'.($news->approved ? 0 : 1)) }}" class="m-0">
                        @csrf
                        <x-common.iconbutton :icon="$news->approved ? 'fa fa-minus' : 'fa fa-plus'" type="submit">{{ $news->approved ? __('app.unapprove_news') : __('app.approve_news') }}</x-common.iconbutton>
                    </form>
                @endcan
                @can('update', $news)
                    <x-common.iconbutton icon="fa fa-edit" :href="route('news.edit', $news->id)">{{ __('app.edit') }}</x-common.iconbutton>
                @endcan
                @can('create', [\App\Models\Comment::class, 'news'])
                    <a href="#news-reply" class="btn btn-primary"><i class="fa fa-comment" aria-hidden="true"></i> {{ __('app.add_comment') }}</a>
                @endcan
            </x-slot:actions>
            {!! Breadcrumbs::render('news.show', $news) !!}
        </x-common.page-heading>
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-body rm-editorial-prose">{!! \App\Helpers\InlineBoxHelper::renderMarkdown($news->news_md, $news->news_html) !!}</div>
                    <div class="card-footer">
                        {{ trans('app.submitted_by') }}
                        <a href='{{ url('users', $news->user_id) }}'>{{ $news->user->name }}</a> ::
                        <time datetime='{{ $news->created_at }}' title='{{ $news->created_at }}'>{{ \Carbon\Carbon::parse($news->created_at)->diffForHumans() }}</time>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">{{ trans('app.popularity_helper') }}</div>
                    <div class="card-body">
                        <p>{{ trans('app.use_the_popularity_helper') }}</p>
                        <input class="form-control" type="text" aria-label="{{ __('app.popularity_helper') }}" value="{{ Request::fullUrl() }}" readonly>
                    </div>
                </div>
            </div>
        </div>
        @if($news->comments()->where('deleted', 0)->count() > 0)
            <div class="row">
                <div class="col-md-12 mb-3">
                    <div class="card">
                        <div class="card-header">{{ trans('app.comments') }}</div>
                        <div class="card-body">
                            @foreach($news->comments()->where('deleted', 0)->get() as $comment)
                                <div class="media rm-news-comment">
                                    <div class="media-left">
                                        <a href='{{ url('users', $comment->user_id) }}'
                                           title="{{ $comment->user->name }}">
                                            <img
                                                    style="width: 48px;" class="me-3"
                                                    src='//{{ config('app.avatar_path') }}?gender=male&id={{ $comment->user_id }}'
                                                    alt="{{ $comment->user->name }}"/>
                                        </a>
                                    </div>
                                    <div class="media-body rm-editorial-prose">
                                        <div class="media-heading">
                                            <a href='{{ url('users', $comment->user_id) }}' title="{{ $comment->user->name }}">{{ $comment->user->name }}</a> -
                                            {{ trans('app.posted_at') }} {{ $comment->created_at }}
                                            <span class="rm-comment-actions">
                                                @include('reports._partials.report-button', [
                                                    'reportType' => 'comment',
                                                    'reportId' => $comment->id,
                                                    'reportLabel' => $news->title,
                                                ])
                                            </span>
                                            @if($comment->vote_up == 1 and $comment->vote_down == 0)
                                                <span class='vote up'>up</span>
                                            @elseif($comment->vote_up == 0 and $comment->vote_down == 1)
                                                <span class='vote down'>down</span>
                                            @endif
                                        </div>
                                        <a href='{{ url('user', $comment->user_id) }}'
                                           class='user'>{{ $comment->name }}</a>
                                        {!! \App\Helpers\InlineBoxHelper::renderMarkdown($comment->comment_md, $comment->comment_html) !!}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @else
            <div class="row">
                <div class="col-md-12 mb-3">
                    <div class="card">
                        <div class="card-header">{{ trans('app.comments') }}</div>
                        <div class="card-body">
                            {{ trans('app.no_comments_available') }}
                        </div>
                    </div>
                </div>
            </div>
        @endif
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">{{ trans('app.comment_rules') }}</div>
                    <div class="card-body">
                        <p>{{ trans('app.comment_rule_1') }}</p>
                        <p>{{ trans('app.comment_rule_2') }}</p>
                        <p>{{ trans('app.comment_rule_3') }}</p>
                        <p>{{ trans('app.comment_rule_4') }}</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="row" id="news-reply">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">{{ trans('app.add_comment') }}</div>
                    <div class="card-body">
                        @can('create', [\App\Models\Comment::class, 'news'])
                        <x-common.form-errors />
                        <form action="{{action('CommentController@add')}}" method="POST">
                            @csrf

                            <input type="hidden" name="content_id" value="{{$news->id}}" />
                            <input type="hidden" name="content_type" value="news" />
                            <div class='content'>
                                @if(\App\Helpers\CheckRateableHelper::checkRateable('news', $news->id, Auth::id()) === true)
                                    <div id='prodvote'>
                                        {{ trans('app.rate_this_news') }}<br>
                                        <input type='radio' name='rating' id='ratingrulez' value='up'/>
                                        <label for='ratingrulez'>{{ trans('app.rate_up') }}</label>
                                        <input type='radio' name='rating' id='ratingpig' value='neut' checked='checked'/>
                                        <label for='ratingpig'>{{ trans('app.rate_neut') }}</label>
                                        <input type='radio' name='rating' id='ratingsucks' value='down'/>
                                        <label for='ratingsucks'>{{ trans('app.rate_down') }}</label>
                                    </div>
                                @endif

                                <label class="form-label" for="msg">{{ __('app.message') }}</label>
                                @include('_partials.markdown_editor', ['uploadUrl' => route('attachment.content', ['context' => 'comment'], false)])
                                <p class="form-text">{{ __('content_media.comment_help') }}</p>

                                <div><a href='/?page=faq#markdown'>{{ trans('app.markdown_is_usable_here') }}</a></div>
                            </div>
                            <div class='foot'>
                                <button class="btn btn-primary" id='submit'>{{ trans('app.submit') }}</button>
                            </div>
                        </form>
                        @else
                            {{ trans('app.your_permissions_are_too_low') }}
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
