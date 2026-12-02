@extends('layouts.app')
@section('pagetitle', __('app.rate_logos'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.rate_logos')" :eyebrow="__('home.community_kicker')" :description="__('logo_ui.vote_intro')" icon="fa-image">
        {!! Breadcrumbs::render('logorating') !!}
        <x-slot:actions><a class="btn btn-secondary" href="{{ url('/submit/logo') }}">{{ __('app.submit_logo') }}</a></x-slot:actions>
    </x-common.page-heading>
    <x-common.form-errors />
    @if($logos)
        <article class="card rm-logo-submit mx-auto" data-logo-vote>
            <div class="card-body">
                <h2 class="h5 text-break">{{ $logos->title }}</h2>
                @if($logos->name)<p class="text-muted">{{ __('logo_ui.by', ['name'=>$logos->name]) }}</p>@endif
                <img class="img-fluid d-block mx-auto" src="{{ route('logo.show', $logos->id) }}" alt="{{ $logos->title }}">
            </div>
            <div class="card-footer rm-form-actions">
                <form method="POST" action="{{ action('LogoController@vote_add', $logos->id) }}">
                    @csrf
                    <button class="btn btn-primary" type="submit" name="value" value="1"><i class="fa fa-thumbs-up" aria-hidden="true"></i> {{ __('app.rate_up') }}</button>
                </form>
                <form method="POST" action="{{ action('LogoController@vote_add', $logos->id) }}">
                    @csrf
                    <button class="btn btn-secondary" type="submit" name="value" value="0"><i class="fa fa-thumbs-down" aria-hidden="true"></i> {{ __('app.rate_down') }}</button>
                </form>
            </div>
        </article>
    @else
        <div class="card card-body rm-logo-submit mx-auto" data-logo-empty>
            <x-common.state state="empty" :title="__('app.no_rateable_logos_available')">{{ __('app.you_already_rated_all_logos') }}</x-common.state>
        </div>
    @endif
</div>
@endsection
