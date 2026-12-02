@extends('layouts.app')
@section('pagetitle', trans('app.edit_post'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.edit_post')" :eyebrow="__('app.board_overview')" icon="fa-edit">
            {!! Breadcrumbs::render('post.edit', \App\Models\BoardCat::whereId($post->cat_id)->first(), $post) !!}
        </x-common.page-heading>

        @if(Auth::check())
            @if(\Illuminate\Support\Facades\Gate::allows('update', $post))
                <div class="row">
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-body">
                                <form action="{{ route('board.post.update', [$post->thread_id, $post->id]) }}" method="post" enctype="multipart/form-data">
                                    @csrf

                                    <x-common.form-errors />

                                    @if(\Illuminate\Support\Facades\Gate::allows('rename', $post->thread))
                                        <x-common.field name="title" :label="__('app.change_board_title')" :value="$post->thread->title" required maxlength="255" />
                                    @else
                                        <input type="hidden" name="title" value="{{ $post->thread->title }}">
                                    @endif

                                    <input type="hidden" name="thread_id" id="thread_id" value="{{ $post->thread_id }}">
                                    <input type="hidden" name="post_id" id="post_id" value="{{ $post->id }}">

                                    <label class="form-label" for="msg">{{ __('app.message') }}</label>
                                    @include('_partials.markdown_editor', ['edit_text' => $post->content_md])
                                    <div class="foot">
                                        <button class="btn btn-primary" type="submit">{{ trans('app.submit') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            @else
                <div class="row">
                    <div class="card">
                        <div class="card-header">
                            {{ trans('app.your_permissions_are_too_low') }}
                        </div>
                        <div class="card-body">
                            {{ trans('app.your_permissions_are_too_low_to_post') }}
                        </div>
                    </div>
                </div>
            @endif

        @else
            <div class="row">
                <div class="card">
                    <div class="card-header">
                        {{ trans('app.your_permissions_are_too_low') }}
                    </div>
                    <div class="card-body">
                        {{ trans('app.your_permissions_are_too_low_to_post') }}
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection