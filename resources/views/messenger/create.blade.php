@extends('layouts.app')
@section('pagetitle', trans('app.create_new_pm'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.create_new_pm')" :eyebrow="__('app.private_massages')" icon="fa-envelope">
            {!! Breadcrumbs::render('messages.create') !!}
        </x-common.page-heading>
        <x-common.form-errors />
        @if (Auth::check())
            <div class="row">
                <div class="col-md-12">
                    <form action="{{ route('messages.store') }}" method="POST" class="form-horizontal">
                        @csrf
                        <div class="card rm-editorial-form">
                            <div class="card-header">
                                {{ trans('app.create_new_pm') }}
                            </div>
                            <div class="card-body">
                                <x-common.field name="subject" id="inputSubject" :label="__('app.subject')" required maxlength="255" />
                                <div class="form-group">
                                    <label for="msg" class="form-label">{{ trans('app.message') }}</label>
                                    <div class="">
                                        @include('_partials/markdown_editor', ['uploadUrl' => route('attachment.message', [], false)])
                                        <p class="form-text">{{ __('message_media.help') }}</p>
                                        <span class="form-text">{{ trans('app.markdown_is_usable_here') }}</span>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <x-messenger.recipients :users="$users" :latestUsers="$latestUsers" :preselect="$preselect"/>
                                </div>
                                <hr>
                                <div class="form-group">
                                    <div class="col-lg-10 col-lg-offset-2">
                                        <button type="submit" class="btn btn-primary">{{ trans('app.submit') }}</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @else
            <div class="card">
                <div class="card-header">{{ trans('app.login_needed') }}</div>
                <div class="card-body">
                    {{ trans('app.login_needed_to_post') }}
                </div>
            </div>
        @endif
    </div>
@stop
