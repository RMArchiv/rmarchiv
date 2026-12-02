@extends('layouts.app')
@section('pagetitle', __('app.savegame_manager'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.savegame_manager')" :eyebrow="__('navigation.account')" :description="__('savegames_ui.intro')" icon="fa-save">
        {!! Breadcrumbs::render('savegamemanager.index') !!}
    </x-common.page-heading>
    <section class="rm-savegame-list" aria-labelledby="rm-savegame-versions">
        <h2 class="h5" id="rm-savegame-versions">{{ __('app.list_with_savegames_newest_on_top') }}</h2>
        @forelse($games as $g)
            @php($file = $g->exportGamefile)
            <article class="card rm-savegame-version">
                <div class="card-body">
                    <div class="rm-savegame-title">
                        <i class="fa fa-save" aria-hidden="true"></i>
                        <div>
                            <h3 class="h5 mb-1"><a href="{{ action('SavegameManagerController@show', $file->id) }}">{{ $file->game->title }} @if($file->game->subtitle)<small>– {{ $file->game->subtitle }}</small>@endif</a></h3>
                            <p class="text-muted mb-0">{{ $file->game->maker?->title ?? '–' }} · {{ $file->gamefiletype?->title ?? '–' }} · {{ __('app.gamefile_version') }} {{ $file->release_version }}</p>
                        </div>
                    </div>
                    <div class="rm-savegame-meta">
                        <span>{{ trans_choice('savegames_ui.count', $g->save_count, ['count'=>$g->save_count]) }}</span>
                        <span>{{ __('app.last_savegame') }} <time datetime="{{ \Carbon\Carbon::parse($g->updated_at)->toAtomString() }}">{{ \Carbon\Carbon::parse($g->updated_at)->diffForHumans() }}</time></span>
                        @if($file->trashed())<span class="text-muted">{{ __('app.archive_withdrawn_heading') }}</span>@endif
                    </div>
                </div>
                <div class="card-footer rm-form-actions">
                    <a class="btn btn-primary" href="{{ action('SavegameManagerController@show',$file->id) }}">{{ __('savegames_ui.manage') }}</a>
                </div>
            </article>
        @empty
            <div class="card card-body"><x-common.state state="empty" :title="__('savegames_ui.empty')" /></div>
        @endforelse
    </section>
</div>
@endsection
