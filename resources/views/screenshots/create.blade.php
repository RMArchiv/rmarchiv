@extends('layouts.app')
@section('pagetitle', __('app.upload.screenshot'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('game_edit_ui.screenshots')" :eyebrow="$game->title" :description="__('game_edit_ui.screenshot_intro')" icon="fa-image">
        {!! Breadcrumbs::render('game-screenshot', $game, $screenid) !!}
        <x-slot:actions>
            @if($previewAllowed)<a class="btn btn-secondary" href="{{ route('games.show', $gameid) }}">{{ __('design.back_to_game') }}</a>@endif
            @can('update', $game)<a class="btn btn-secondary" href="{{ route('games.edit', $gameid) }}">{{ __('app.edit_game') }}</a>@endcan
        </x-slot:actions>
    </x-common.page-heading>
    <x-common.form-errors />
    <section class="card mb-3" aria-labelledby="rm-slot-heading">
        <h2 class="card-header h5 mb-0" id="rm-slot-heading">{{ __('game_edit_ui.slots') }}</h2>
        <div class="card-body">
            <p>{{ __('game_edit_ui.slot_count', ['count'=>count(array_intersect(range(1,$maxSlots),$occupiedSlots)), 'total'=>$maxSlots]) }}</p>
            <nav class="rm-screenshot-slots" aria-label="{{ __('game_edit_ui.slots') }}">
                @for($slot=1;$slot<=$maxSlots;$slot++)
                    @php($occupied = in_array($slot,$occupiedSlots,true))
                    <a class="rm-screenshot-slot" href="{{ route('screenshot.create', [$gameid,$slot]) }}" @if($slot===$screenid) aria-current="page" @endif>
                        @if($occupied && $previewAllowed)
                            <img src="{{ route('screenshot.preview',[$gameid,$slot,240]) }}" width="240" height="180" alt="" loading="lazy" decoding="async">
                        @else
                            <span class="rm-screenshot-slot-placeholder"><i class="fa {{ $occupied ? 'fa-image' : 'fa-plus' }}" aria-hidden="true"></i></span>
                        @endif
                        <strong>{{ $slot===1 ? __('game_edit_ui.title_screen') : __('game_edit_ui.slot', ['number'=>$slot]) }}</strong>
                        <small>{{ $occupied ? __('game_edit_ui.occupied') : __('game_edit_ui.empty_slot') }}</small>
                    </a>
                @endfor
            </nav>
        </div>
    </section>
    @php($replacing = in_array($screenid,$occupiedSlots,true))
    <div class="rm-screenshot-layout">
        <section class="card" aria-labelledby="rm-current-slot">
            <h2 class="card-header h5 mb-0" id="rm-current-slot">{{ $screenid===1 ? __('game_edit_ui.title_screen') : __('game_edit_ui.slot',['number'=>$screenid]) }}</h2>
            <div class="card-body">
                @if($replacing && $previewAllowed)
                    <img class="rm-screenshot-current" src="{{ route('screenshot.preview',[$gameid,$screenid,960]) }}" width="960" height="720" alt="{{ __('game_edit_ui.current_image') }}">
                @else
                    <x-common.state state="empty" :title="$replacing ? __('game_edit_ui.preview_restricted') : __('game_edit_ui.empty_slot')" />
                @endif
            </div>
        </section>
        <section class="card rm-editorial-form" aria-labelledby="rm-screenshot-upload">
            <h2 class="card-header h5 mb-0" id="rm-screenshot-upload">{{ $replacing ? __('game_edit_ui.replace') : __('app.upload.screenshot') }}</h2>
            <form action="{{ route('screenshot.upload',[$gameid,$screenid]) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="card-body">
                    <div class="rm-field">
                        <label class="form-label" for="file">{{ __('app.screenshot') }} *</label>
                        <input class="form-control @error('file') is-invalid @enderror" name="file" id="file" type="file" accept="image/png" required aria-describedby="screenshot-help @error('file') screenshot-error @enderror" @error('file') aria-invalid="true" @enderror>
                        <p id="screenshot-help" class="form-text">{{ __('game_edit_ui.png_help') }}</p>
                        @error('file')<div class="invalid-feedback" id="screenshot-error">{{ $message }}</div>@enderror
                    </div>
                    @if($replacing)<p class="form-text">{{ __('game_edit_ui.replace_help') }}</p>@endif
                </div>
                <div class="card-footer rm-form-actions">
                    @if($previewAllowed)<a class="btn btn-secondary" href="{{ route('games.show',$gameid) }}">{{ __('app.cancel') }}</a>@endif
                    <button class="btn btn-primary" type="submit">{{ $replacing ? __('game_edit_ui.replace') : __('app.submit') }}</button>
                </div>
            </form>
        </section>
    </div>
</div>
@endsection
