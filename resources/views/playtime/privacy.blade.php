@extends('layouts.app')
@section('pagetitle', __('playtime.privacy_title'))
@section('content')
<div class="container" data-playtime-privacy>
    <x-common.page-heading :title="__('playtime.privacy_title')" :description="__('playtime.private')" icon="fa-shield">
        <x-slot:actions>
            @can('viewAny', \App\Models\UserGameState::class)
                <a class="btn btn-secondary" href="{{ route('library.index') }}">{{ __('library.title') }}</a>
            @endcan
            <a class="btn btn-secondary" href="{{ url('/user_settings') }}">{{ __('app.user_settings') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('playtime_erased'))<p role="status" class="alert alert-success" data-playtime-erased>{{ __('playtime.erased') }}</p>@endif
    @if($status===422 || $status===409)
        <p role="alert" class="alert alert-danger" data-playtime-privacy-error>{{ __('playtime.'.($status===409?'erase_conflict':'erase_invalid')) }}</p>
    @endif
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('playtime.export_title') }}</h2>
        <p>{{ __('playtime.export_help') }}</p>
        <a class="btn btn-primary align-self-start" data-playtime-export href="{{ route('playtime.data.export') }}"><i class="fa fa-download" aria-hidden="true"></i> {{ __('playtime.export_action') }}</a>
    </section>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('playtime.erase_title') }}</h2>
        <p id="playtime-erase-help">{{ __('playtime.erase_help') }}</p>
        <p>{{ __('playtime.erase_limit') }}</p>
        <form method="POST" action="{{ route('playtime.privacy.erase') }}" data-playtime-erase-form aria-describedby="playtime-erase-help">
            @csrf
            <input type="hidden" name="generation" value="{{ $generation }}">
            <div class="form-check mb-3">
                <input type="checkbox" class="form-check-input" id="playtime-erase-confirm" name="confirm" value="1" required @if($status===422) aria-invalid="true" @endif>
                <label class="form-check-label" for="playtime-erase-confirm">{{ __('playtime.erase_confirm') }}</label>
            </div>
            <button type="submit" class="btn btn-danger">{{ __('playtime.erase_action') }}</button>
        </form>
    </section>
</div>
@endsection
