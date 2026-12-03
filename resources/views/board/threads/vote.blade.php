@extends('layouts.app')
@section('pagetitle', __('app.create_vote').' – '.$thread->title)
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.create_vote').' – '.$thread->title" :eyebrow="__('app.board')" :description="__('forum_admin.poll_intro')" icon="fa-list-check">
        {!! Breadcrumbs::render('board.vote', $cat, $thread) !!}
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('board.thread.show', $thread->id) }}">{{ __('forum_admin.back_thread') }}</a></x-slot:actions>
    </x-common.page-heading>
    @can('managePoll', $thread)
        <x-common.form-errors />
        <form action="{{ route('board.vote.store', $thread->id) }}" method="POST" class="card" data-forum-poll-form>
            @csrf
            <input type="hidden" name="thread_id" value="{{ $thread->id }}">
            <div class="card-body d-grid gap-3">
                <x-common.field name="question" :label="__('app.vote_question')" maxlength="1024" required />
                <fieldset>
                    <legend class="h5">{{ __('forum_admin.answers') }}</legend>
                    <p class="text-muted">{{ __('forum_admin.poll_intro') }}</p>
                    <div class="row g-3">
                        @for($i=0;$i<10;$i++)
                            <div class="col-md-6">
                                <x-common.field :name="'answer'.$i" :label="__('app.vote_answer').' '.($i+1)" maxlength="255" :required="$i<2" />
                            </div>
                        @endfor
                    </div>
                </fieldset>
            </div>
            <div class="card-footer rm-form-actions">
                <a class="btn btn-secondary" href="{{ route('board.thread.show', $thread->id) }}">{{ __('app.cancel') }}</a>
                <button class="btn btn-primary" type="submit">{{ __('app.create_vote') }}</button>
            </div>
        </form>
    @else
        <x-common.state state="forbidden" :title="__('design.forbidden')" />
    @endcan
</div>
@endsection
