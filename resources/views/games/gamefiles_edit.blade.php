@extends('layouts.app')
@section('pagetitle', __('app.edit_gamefile'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.edit_gamefile')" :eyebrow="$gamefile->game?->title ?? __('app.gamefiles')" :description="__('gamefiles_ui.edit_intro')" icon="fa-file-archive">
        {!! Breadcrumbs::render('gamefiles.edit', $gamefile) !!}
    </x-common.page-heading>
    <x-common.form-errors />
    <section class="card rm-gamefile-form rm-editorial-form" aria-labelledby="rm-gamefile-edit">
        <h2 class="card-header h5 mb-0" id="rm-gamefile-edit">{{ __('app.edit_gamefile') }} · #{{ $gamefile->id }}</h2>
        <form method="POST" action="{{ route('gamefiles.update', [$gamefile->game_id, $gamefile->id]) }}" data-gamefile-form>
            @csrf
            <div class="card-body">
                @include('games._gamefile-fields', ['file'=>$gamefile])
                @include('games._gamefile-upload', ['uploadGameId'=>$gamefile->game_id,'replacement'=>true])
                @can('moderate', $gamefile)
                    <fieldset class="mt-4">
                        <legend class="h6">{{ __('gamefiles_ui.moderation') }}</legend>
                        <p>{{ $gamefile->forbidden ? __('app.download_deleted') : __('gamefiles_ui.not_blocked') }}</p>
                        @if($gamefile->forbidden && $gamefile->reason)<p class="rm-gamefile-notes">{{ $gamefile->reason }}</p>@endif
                        <div class="form-check mb-2">
                            <input type="checkbox" class="form-check-input" id="change_restriction" @checked(old('change_restriction') === '1') name="change_restriction" value="1">
                            <label class="form-check-label" for="change_restriction">{{ __('gamefiles_ui.change_restriction') }}</label>
                        </div>
                        <x-common.field name="forbidden" :label="__('app.delete_gamefile_reason')" :value="$gamefile->reason ?? ''" :help="__('gamefiles_ui.restriction_help')" maxlength="1000" :disabled="old('change_restriction') !== '1'" />
                        <script type="module">
                            const toggle = document.getElementById('change_restriction');
                            const reason = document.getElementById('forbidden');
                            toggle.addEventListener('change', () => { reason.disabled = !toggle.checked; });
                        </script>
                    </fieldset>
                @endcan
            </div>
            <div class="card-footer rm-form-actions">
                <a class="btn btn-secondary" href="{{ route('gamefiles.index', $gamefile->game_id) }}">{{ __('app.cancel') }}</a>
                <button type="submit" class="btn btn-primary" data-gamefile-save>{{ __('app.submit') }}</button>
            </div>
        </form>
    </section>
</div>
@endsection
