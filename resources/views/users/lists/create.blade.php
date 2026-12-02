@extends('layouts.app')
@section('pagetitle', trans('app.create_userlist'))
@section('content')
    <div class="container">
        <div class="row">
            <div class="page-header">
                <h1>{{ trans('app.create_userlist') }}</h1>
                {!! Breadcrumbs::render('userlist.create', Auth::user()) !!}
            </div>
        </div>
        <div class="row">
            <form action="{{ url('lists/create') }}" method="post" enctype="multipart/form-data">
                {{ csrf_field() }}
                <div class="card">
                    <div class="card-header">
                        <h2>{{ trans('app.create_userlist') }}</h2>
                    </div>
                    <div class="card-body">
                        @if (count($errors) > 0))
                        <div class="rmarchivtbl errorbox">
                            <h2>{{ trans('app.create_userlist_error') }}</h2>
                            <div class="content">
                                @foreach ($errors->all() as $error)
                                    <strong>{{ $error }}</strong>
                                @endforeach
                            </div>
                        </div>
                        @endif

                        <div class="input-group">
                            <label class="input-group-text" for="title">{{ trans('app.title') }}:</label>
                            <input class="form-control" name="title" id="title" value=""/>
                        </div>
                        <div class="input-group">
                            <label class="input-group-text" for="desc">{{ trans('app.description') }}:</label>
                            @include('_partials.markdown_editor', ['editorName' => 'desc', 'uploadUrl' => route('attachment.content', ['context' => 'list'], false)])
                            <p class="form-text">{{ __('content_media.list_help') }}</p>
                        </div>
                    </div>
                    <div class="card-footer">
                        <div class="float-end">
                            <button class="btn btn-primary" type="submit" >{{ trans('app.submit') }}</button>
                        </div>
                        <div class="clearfix"></div>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection