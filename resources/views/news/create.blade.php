@extends('layouts.app')
@section('pagetitle', trans('app.create_news'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.create_news')" :eyebrow="__('app.news')" icon="fa-newspaper">
            {!! Breadcrumbs::render('news.create') !!}
        </x-common.page-heading>
        <x-common.form-errors />
        <form action="{{ url('/news') }}" method="POST" enctype="multipart/form-data" class="card rm-editorial-form">
            @csrf
            <div class="card-body">
                <x-common.field name="title" :label="__('app.news_title')" required maxlength="255" />
                <x-common.field name="cat" :label="__('app.news_category')" required maxlength="255" />
                <label class="form-label" for="msg">{{ __('app.news') }}</label>
                @include('_partials.markdown_editor', ['uploadUrl' => route('attachment.content', ['context' => 'news'], false)])
                <p class="form-text">{{ __('content_media.news_help') }}</p>
                @error('msg')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="card-footer rm-form-actions">
                <a class="btn btn-secondary" href="{{ url('/news') }}">{{ __('app.cancel') }}</a>
                <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
            </div>
        </form>
    </div>
@endsection
