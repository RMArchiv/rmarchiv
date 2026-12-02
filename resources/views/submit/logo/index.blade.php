@extends('layouts.app')
@section('pagetitle', __('app.add_logo'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.add_logo')" :eyebrow="__('contribute.title')" :description="__('contribute.logo_desc')" icon="fa-image">
        {!! Breadcrumbs::render('logoadd') !!}
    </x-common.page-heading>
    <x-common.form-errors />
    <form class="rm-logo-submit" method="POST" action="{{ url('submit/logo') }}" enctype="multipart/form-data">
        @csrf
        <section class="card rm-editorial-form" aria-labelledby="rm-logo-details">
            <h2 class="card-header h5 mb-0" id="rm-logo-details">{{ __('app.add_logo') }}</h2>
            <div class="card-body">
                <x-common.field name="logoname" :label="__('app.name')" required maxlength="255" />
                <div class="rm-field">
                    <label class="form-label" for="file">{{ __('app.file') }}</label>
                    <input class="form-control @error('file') is-invalid @enderror" name="file" id="file" type="file" accept="image/jpeg,image/png,image/gif,image/webp" required aria-describedby="logo-file-help @error('file') logo-file-error @enderror" @error('file') aria-invalid="true" @enderror>
                    <div class="form-text" id="logo-file-help">{{ __('contribute.logo_file_help') }}</div>
                    @error('file')<div class="invalid-feedback" id="logo-file-error">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="card-footer rm-form-actions">
                <a class="btn btn-secondary" href="{{ url('submit') }}">{{ __('app.cancel') }}</a>
                <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
            </div>
        </section>
    </form>
</div>
@endsection
