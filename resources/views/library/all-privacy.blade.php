@extends('layouts.app')
@section('pagetitle', __('p04privacy.title'))
@section('content')
<div class="container" data-p04-privacy>
    <x-common.page-heading :title="__('p04privacy.title')" :description="__('p04privacy.scope')" icon="fa-shield">
        <x-slot:actions>
            <a class="btn btn-primary" href="{{ route('library.all-export') }}" data-p04-export>{{ __('p04privacy.export') }}</a>
            <a class="btn btn-secondary" href="{{ route('library.privacy') }}">{{ __('library.privacy_title') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('p04_erased'))<p role="status" class="alert alert-success">{{ __('p04privacy.erased') }}</p>@endif
    @if($failed ?? false)<p role="alert" class="alert alert-warning">{{ __('p04privacy.failed') }}</p>@endif
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('p04privacy.export') }}</h2>
        <p>{{ __('p04privacy.format') }}</p>
        <p data-p04-backup>{{ __('p04privacy.backup') }}</p>
        <p>{{ __('backup_token.privacy_scope') }}</p>
        <p>{{ __('forum_read.export_scope') }}</p>
        <p>{{ __('forum_reaction.export_scope') }}</p>
        <p>{{ __('forum_subscription.export_scope') }}</p>
        <p data-resource-favorites-privacy>{{ __('p04privacy.resource_favorites') }}</p>
        <p data-resource-collections-privacy>{{ __('p04privacy.resource_collections') }}</p>
        <p data-lost-game-privacy>{{ __('p04privacy.lost_game_export') }}</p>
        <p class="mb-0">{{ __('p04privacy.legacy') }}</p>
    </section>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('p04privacy.erase') }}</h2>
        <p>{{ __('p04privacy.warning') }}</p>
        <p>{{ __('p04privacy.barrier') }}</p>
        <p>{{ __('p04privacy.retry') }}</p>
        <form action="{{ route('library.all-erase') }}" method="POST" data-p04-erase>
            @csrf
            <input type="hidden" name="generation" value="{{ $generation }}">
            <label class="form-check-label"><input class="form-check-input" type="checkbox" name="confirm" value="1" required> {{ __('p04privacy.confirm') }}</label>
            <button type="submit" class="btn btn-danger d-block mt-3">{{ __('p04privacy.erase') }}</button>
        </form>
    </section>
</div>
@endsection
