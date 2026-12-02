@extends('layouts.app')
@section('pagetitle', trans('app.edit_news').': '.$news->title)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$news->title" :eyebrow="__('app.edit_news')" icon="fa-newspaper">
            {!! Breadcrumbs::render('news.edit', $news) !!}
        </x-common.page-heading>
        <x-common.form-errors />
        <form action="{{ route('news.update', $news->id) }}" method="POST" enctype="multipart/form-data" class="card rm-editorial-form">
            @csrf
            @method('PATCH')
            <div class="card-body">
                <x-common.field name="title" :label="__('app.news_title')" :value="$news->title" required maxlength="255" />
                <x-common.field name="cat" :label="__('app.news_category')" :value="$news->news_category" required maxlength="255" />
                <label class="form-label" for="msg">{{ __('app.news') }}</label>
                @include('_partials.markdown_editor', ['edit_text' => $news->news_md, 'uploadUrl' => route('attachment.content', ['context' => 'news'], false)])
                <p class="form-text">{{ __('content_media.news_help') }}</p>
                @error('msg')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="card-footer rm-form-actions">
                <a class="btn btn-secondary" href="{{ route('news.show', $news->id) }}">{{ __('app.cancel') }}</a>
                <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
            </div>
        </form>
    </div>
@endsection
