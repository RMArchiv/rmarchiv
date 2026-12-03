@extends('layouts.app')
@section('pagetitle', trans('app.create_userlist'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.create_userlist')" :eyebrow="__('app.userlists')" icon="fa-list">
            {!! Breadcrumbs::render('userlist.create', Auth::user()) !!}
        </x-common.page-heading>
        <x-common.form-errors />
        <form action="{{ url('lists/create') }}" method="post" enctype="multipart/form-data" class="card rm-editorial-form">
            @csrf
            <div class="card-body">
                <x-common.field name="title" :label="__('app.title')" required maxlength="255" />
                <label class="form-label" for="list-visibility">{{ __('collections.visibility') }}</label>
                <select id="list-visibility" name="visibility" class="form-select mb-2" aria-describedby="list-visibility-help">
                    <option value="private" @selected(old('visibility','private') === 'private')>{{ __('collections.private') }}</option>
                    <option value="public" @selected(old('visibility') === 'public')>{{ __('collections.public') }}</option>
                </select>
                <p id="list-visibility-help" class="form-text">{{ __('collections.help') }}</p>
                <label class="form-label" for="desc">{{ __('app.description') }}</label>
                @include('_partials.markdown_editor', ['editorName' => 'desc', 'uploadUrl' => route('attachment.content', ['context' => 'list'], false)])
                <p class="form-text">{{ __('content_media.list_help') }}</p>
                @error('desc')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="card-footer rm-form-actions">
                <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
            </div>
        </form>
    </div>
@endsection
