@extends('layouts.app')
@section('pagetitle', __('app.gamefiles').': '.$game->title)
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.gamefiles')" :eyebrow="$game->title" :description="__('gamefiles_ui.intro')" icon="fa-file-archive">
        {!! Breadcrumbs::render('gamefiles.add', $game) !!}
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('games.show', $game->id) }}">{{ __('gamefiles_ui.back') }}</a>
            <a class="btn btn-primary" href="#rm-gamefile-add">{{ __('app.add_gamefile') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('archive_status'))<div class="alert alert-success" role="status">{{ session('archive_status') }}</div>@endif
    <x-common.form-errors />
    <section class="rm-gamefile-section" aria-labelledby="rm-gamefile-versions">
        <h2 class="h5 mb-3" id="rm-gamefile-versions">{{ __('app.gamefiles_count') }}: {{ $gamefiles->count() }}</h2>
        <div class="rm-gamefile-grid">
            @forelse($gamefiles as $gf)
                @include('games._gamefile-card')
            @empty
                <div class="card card-body rm-gamefile-empty"><x-common.state state="empty" :title="__('gamefiles_ui.empty')" /></div>
            @endforelse
        </div>
    </section>
        @if ($withdrawn->isNotEmpty())
            <section class="card mb-3" aria-labelledby="withdrawn-archives-title">
                <h2 class="card-header h5 mb-0" id="withdrawn-archives-title">{{ trans('app.archive_withdrawn_heading') }}</h2>
                <div class="card-body">
                    <p class="text-muted">{{ trans('app.archive_withdrawn_help') }}</p>
                    <ul class="list-group">
                        @foreach ($withdrawn as $file)
                            <li class="list-group-item d-flex flex-wrap gap-2 justify-content-between align-items-center" data-archive-withdrawn="{{ $file->id }}">
                                <div class="text-break">
                                    <strong>#{{ $file->id }} – {{ $file->release_version }}</strong>
                                    <div class="small text-muted">{{ trans('app.archive_withdrawn_at') }}: <time datetime="{{ $file->deleted_at->toAtomString() }}">{{ $file->deleted_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time></div>
                                    @if ($file->forbidden)
                                        <span class="text-warning" data-archive-still-blocked>{{ trans('app.archive_still_blocked') }}</span>
                                    @endif
                                </div>
                                @can('restoreWithdrawn', $file)
                                    @if ($restorable[$file->id] ?? false)
                                        <form method="POST" action="{{ route('gamefiles.restore-withdrawn', [$game->id, $file->id]) }}"
                                            onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ trans('app.archive_restore_confirm') }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-primary">{{ trans('app.archive_restore') }}</button>
                                        </form>
                                    @else
                                        <span class="text-danger" data-archive-restore-unavailable>{{ trans('app.archive_restore_unavailable') }}</span>
                                    @endif
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

    <section class="card rm-gamefile-form rm-editorial-form" aria-labelledby="rm-gamefile-add">
        <h2 class="card-header h5 mb-0" id="rm-gamefile-add">{{ __('app.add_gamefile') }}</h2>
        <form method="POST" action="{{ route('gamefiles.store', $game->id) }}" data-gamefile-form>
            @csrf
            <div class="card-body">
                @include('games._gamefile-fields', ['file'=>null])
                @include('games._gamefile-upload', ['uploadGameId'=>$game->id,'replacement'=>false])
            </div>
            <div class="card-footer rm-form-actions">
                <a class="btn btn-secondary" href="{{ route('games.show', $game->id) }}">{{ __('app.cancel') }}</a>
                <button type="submit" class="btn btn-primary" data-gamefile-save disabled>{{ __('app.submit') }}</button>
            </div>
        </form>
    </section>
</div>
@endsection
