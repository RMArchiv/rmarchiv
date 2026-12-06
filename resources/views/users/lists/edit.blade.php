@extends('layouts.app')
@section('pagetitle', __('collections.edit'))
@section('content')
<div class="container" data-collection-edit>
    <x-common.page-heading :title="__('collections.edit')" :description="$list->title" icon="fa-list">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('userlist.show',[$list->user_id,$list->id]) }}">{{ __('app.cancel') }}</a></x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('collections.'.($list->isPubliclyVisible() ? 'public' : 'private')) }} · {{ __('collections.edit_help') }}</p>
    <x-common.form-errors :error-bag="$errors" />
    <form method="POST" action="{{ route('lists.update',$list->id) }}" class="card rm-editorial-form" data-collection-edit-form>
        @csrf
        <input type="hidden" name="revision" value="{{ $revision ?? \App\Services\CollectionMetadata::revision($list) }}">
        <div class="card-body">
            <x-common.field name="title" :label="__('app.title')" :value="$draft === null ? $list->title : ($draft['title'] ?? '')" :restore="false" :error="$errors->first('title')" required maxlength="255" />
            <label class="form-label" for="desc">{{ __('app.description') }}</label>
            @include('_partials.markdown_editor',['editorName'=>'desc','edit_text'=>$draft === null ? $list->desc_md : ($draft['desc'] ?? ''),'restoreEditor'=>false,'editorError'=>$errors->has('desc'),'uploadUrl'=>route('attachment.content',['context'=>'list'],false)])
            <p class="form-text">{{ __('content_media.list_help') }}</p>
            @error('desc')<div id="desc-error" class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div class="card-footer rm-form-actions">
            <button type="submit" class="btn btn-primary">{{ __('library.save') }}</button>
            <a class="btn btn-secondary" href="{{ route('userlist.show',[$list->user_id,$list->id]) }}">{{ __('app.cancel') }}</a>
        </div>
    </form>
</div>
@endsection
