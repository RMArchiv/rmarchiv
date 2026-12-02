@extends('layouts.app')
@section('pagetitle', trans('app.news').': '.$news->title)
@section('content')
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="page-header">
                    <div class="btn-toolbar float-end">
                        <div class="btn-group">
                            @if(Auth::check())
                                @if(Auth::user()->settings?->is_admin && \Gate::allows('delete', $news))
                                    <a class="btn btn-primary" href="javascript:void(0);" onclick="event.currentTarget.querySelector('form').submit();">
                                        <form action="{{ url('/news', $news->id) }}" method="post">
                                            {{ csrf_field() }}
                                            <input type="hidden" name="_method" value="DELETE">
                                        </form>
                                        <span class="fa fa-trash"></span>
                                    </a>
                                @endif
                                @can('approve', $news)
                                @if($news->approved == 1)
                                    <form method="POST" action="{{ url('news/'.$news->id.'/approve/0') }}" class="m-0">
                                        @csrf
                                        <button type="submit" class="btn btn-primary" aria-label="{{ trans('app.unapprove_news') }}" title="{{ trans('app.unapprove_news') }}"><span class="fa fa-minus" aria-hidden="true"></span></button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ url('news/'.$news->id.'/approve/1') }}" class="m-0">
                                        @csrf
                                        <button type="submit" class="btn btn-primary" aria-label="{{ trans('app.approve_news') }}" title="{{ trans('app.approve_news') }}"><span class="fa fa-plus" aria-hidden="true"></span></button>
                                    </form>
                                @endif
                                @endcan
                                @can('update', $news)
                                <a class="btn btn-primary" href="{{ action('NewsController@edit', $news->id) }}"><span class="fa fa-edit"></span></a>
                                @endcan
                            @endif
                        </div>
                    </div>
                    <h1>{{ trans('app.news').': '.$news->title }}</h1>
                    {!! Breadcrumbs::render('news.show', $news) !!}
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">{{ $news->title }}</div>
                    <div class="card-body">{!! \App\Helpers\InlineBoxHelper::renderMarkdown($news->news_md, $news->news_html) !!}</div>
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
                        <input type='text' value='{{ Request::fullUrl() }}' size='50' readonly='readonly'/>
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
                                <div class="media">
                                    <div class="media-left">
                                        <a href='{{ url('users', $comment->user_id) }}'
                                           title="{{ $comment->user->name }}">
                                            <img
                                                    style="width: 48px;" class="me-3"
                                                    src='//{{ config('app.avatar_path') }}?gender=male&id={{ $comment->user_id }}'
                                                    alt="{{ $comment->user->name }}"/>
                                        </a>
                                    </div>
                                    <div class="media-body">
                                        <div class="media-heading">
                                            <a href='{{ url('users', $comment->user_id) }}' title="{{ $comment->user->name }}">{{ $comment->user->name }}</a> -
                                            {{ trans('app.posted_at') }} {{ $comment->created_at }}
                                            <span class="float-end">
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
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">{{ trans('app.add_comment') }}</div>
                    <div class="card-body">
                        @can('create', [\App\Models\Comment::class, 'news'])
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
