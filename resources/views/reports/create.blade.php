@extends('layouts.app')
@section('pagetitle', __('app.report_game'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.report_game')" :eyebrow="$game->title.($game->subtitle ? ' – '.$game->subtitle : '')" icon="fa-flag">
        <x-slot:actions><a class="btn btn-secondary" href="{{ url('games', $game->id) }}">{{ __('reports.back_to_game') }}</a></x-slot:actions>
        {!! Breadcrumbs::render('game-report', $game) !!}
    </x-common.page-heading>
    <div class="rm-report-layout">
        <section class="card" aria-labelledby="rm-report-form-heading">
            <h2 class="card-header h5 mb-0" id="rm-report-form-heading">{{ __('reports.create_heading') }}</h2>
            <div class="card-body">
                <p>{{ __('reports.create_intro') }}</p>
                <x-common.form-errors />
                <form method="POST" action="{{ route('game-report.store', $game->id) }}">
                    @csrf
                    <label class="form-label" for="msg">{{ __('reports.reason') }}</label>
                    @include('_partials.markdown_editor', ['editorError'=>$errors->has('msg'),'uploadUrl'=>route('attachment.content', ['context'=>'report'], false)])
                    @error('msg')<div class="text-danger" id="msg-error">{{ $message }}</div>@enderror
                    <p class="form-text">{{ __('content_media.report_help') }}</p>
                    <div class="rm-form-actions"><button type="submit" class="btn btn-primary">{{ __('reports.send') }}</button></div>
                </form>
            </div>
        </section>
        <aside class="card" aria-labelledby="rm-report-guidelines">
            <h2 class="card-header h5 mb-0" id="rm-report-guidelines">{{ __('reports.guidelines') }}</h2>
            <div class="card-body rm-editorial-prose">
                <p>{{ __('reports.guidelines_intro') }}</p>
                <ul>
                    @foreach(__('reports.reasons') as $reason)<li>{{ $reason }}</li>@endforeach
                </ul>
                <p>{{ __('reports.review') }}</p>
                <p>{{ __('reports.archive_policy') }}</p>
                <h3 class="h6">{{ __('reports.contact') }}</h3>
                <p>{{ __('reports.contact_intro') }} <a href="mailto:report@rmarchiv.de">report@rmarchiv.de</a>, <a href="mailto:webmaster@rmarchiv.de">webmaster@rmarchiv.de</a> {{ __('reports.or') }} <a href="https://discord.gg/teWCkZ6">Discord</a>.</p>
            </div>
        </aside>
    </div>
</div>
@endsection
