@extends('layouts.app')
@section('pagetitle', trans('app.board_overview'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.board_overview')" :eyebrow="__('home.archive')" icon="fa-comments">
            {!! Breadcrumbs::render('forums') !!}
        </x-common.page-heading>
        @include('board._partials.search_form', ['searchCategory' => null, 'searchTerm' => ''])
        @if(Auth::check() && !Auth::user()->isBanned())
            <p><a class="btn btn-secondary" data-forum-subscriptions-link href="{{ route('board.subscriptions') }}">{{ __('forum_subscription.title') }}</a></p>
        @endif
        @auth
            <section hidden data-forum-draft-manager class="card card-body mb-3"
                data-draft-cleared="{{ __('forum_draft.cleared') }}"
                data-draft-unavailable="{{ __('forum_draft.unavailable') }}"
                data-draft-confirm="{{ __('forum_draft.confirm_clear') }}">
                <h2 class="h6">{{ __('forum_draft.title') }}</h2>
                <p class="small">{{ __('forum_draft.help') }}</p>
                <button type="button" class="btn btn-secondary align-self-start" data-draft-clear-all>{{ __('forum_draft.clear_all') }}</button>
                <p class="small mb-0 mt-2" role="status" data-draft-status></p>
            </section>
        @endauth
        @if($cats->isEmpty())
            <x-common.state state="empty" :title="__('forum_overview.empty')" />
        @endif
        @foreach(['organization', 'maker', 'community', 'other'] as $section)
            @if($sections->has($section))
                <section class="card mb-3" aria-labelledby="forum-section-{{ $section }}">
                    <h2 class="card-header h5 mb-0" id="forum-section-{{ $section }}">{{ __('forum_overview.'.$section) }}</h2>
                    <ul class="list-group list-group-flush">
                        @foreach($sections->get($section) as $cat)
                            @include('board._partials.overview_cat_row', ['cat' => $cat])
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach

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
                        <div class='content'>
                            <label for='topic'>{{ trans('app.topic') }}</label>
                            <input class="form-control" name='topic' id='topic'/>
                            <label for='category'>{{ trans('app.category') }}</label>
                            <select class="form-select" name='category' id='category'>
                                @foreach($cats as $cat)
                                    <option value='{{ $cat->id }}'>{{ $cat->title }}</option>
                                @endforeach
                            </select>
                            <label for='message'>{{ trans('app.message') }}</label>
                            @include('_partials.markdown_editor')
                            <div>{!! trans('app.markdown_is_usable_here') !!}</div>
                        </div>
                        <div class='foot'>
                            <input class="btn btn-primary" type='submit' value='{{ trans('app.submit') }}' id='submit'></div>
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