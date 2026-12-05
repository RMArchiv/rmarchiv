@extends('layouts.app')
@section('pagetitle', __('app.savegames'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.savegames_for').': '.$gamefile->game->title" :eyebrow="__('app.savegame_manager')" :description="__('app.gamefile_version').' '.$gamefile->release_version" icon="fa-save">
        {!! Breadcrumbs::render('savegamemanager.show',$gamefile) !!}
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ action('SavegameManagerController@index') }}">{{ __('savegames_ui.back') }}</a>
            @unless($gamefile->trashed())<a class="btn btn-primary" href="#savegame-upload">{{ __('app.upload_savegame') }}</a>@endunless
        </x-slot:actions>
    </x-common.page-heading>
    <x-common.form-errors />
    @if($gamefile->trashed())<div class="alert alert-warning" role="status">{{ __('app.archive_save_export_notice') }}</div>@endif
    <section class="rm-savegame-list" aria-labelledby="rm-savegame-slots">
        <h2 class="h5" id="rm-savegame-slots">{{ trans_choice('savegames_ui.count', count($savegames), ['count'=>count($savegames)]) }}</h2>
        @forelse($savegames as $s)
            <article class="card rm-savegame-slot">
                <div class="card-body">
                    <h3 class="h5">{{ __('savegames_ui.slot', ['slot'=>$s['slot']]) }}</h3>
                    @if(isset($s['data'][100]['char1_face']['img_idx'], $s['data'][100]['char1_face']['url']) && $s['data'][100]['char1_face']['url'] !== '')
                        <span aria-hidden="true" class="facei face_{{ $s['data'][100]['char1_face']['img_idx']+1 }}" style="background-image: url({{ $s['data'][100]['char1_face']['url'] }})"></span>
                    @endif
                    @if(isset($s['data'][100]['char1_name']['data']))
                        <strong>{{ $s['data'][100]['char1_name']['data'] }}</strong>
                        <p>{{ __('app.level') }}: {{ $s['data'][100]['char1_level']['data'] ?? '–' }} · {{ __('app.hp') }}: {{ $s['data'][100]['char1_hp']['data'] ?? '–' }}</p>
                    @else
                        <p class="text-muted">{{ __('savegames_ui.metadata_unavailable') }}</p>
                    @endif
                    <p class="mb-0 text-muted">{{ __('app.date') }}: <time datetime="{{ $s['date']->toAtomString() }}">{{ $s['date']->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time></p>
                </div>
                <div class="card-footer rm-form-actions">
                    <a class="btn btn-secondary" href="{{ action('SavegameManagerController@download',$s['id']) }}">{{ __('app.download') }}</a>
                    @if(in_array((int)$s['id'],$resumeIds??[],true))
                        <a class="btn btn-primary" data-save-manager-resume href="{{ route('library.resume',$s['id']) }}">{{ __('app.play_in_browser') }}</a>
                    @endif
                    <x-common.confirm-delete :action="action('SavegameManagerController@delete',$s['id'])" />
                </div>
            </article>
        @empty
            <div class="card card-body"><x-common.state state="empty" :title="__('savegames_ui.empty_version')" /></div>
        @endforelse
    </section>
    @unless($gamefile->trashed())
        <section class="card mt-3 rm-editorial-form rm-savegame-upload" id="savegame-upload" aria-labelledby="rm-savegame-upload-heading">
            <h2 class="card-header h5 mb-0" id="rm-savegame-upload-heading">{{ __('app.upload_savegame') }}</h2>
            <form method="POST" action="{{ action('SavegameManagerController@store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="gamefile_id" value="{{ $gamefile->id }}">
                <div class="card-body">
                    <p>{{ __('app.upload_savegames_only_for_the_right_gameversion') }}</p>
                    <div class="rm-field">
                        <label class="form-label" for="file">{{ __('app.savegame') }}</label>
                        <input type="file" id="file" name="file" accept=".lsd" required class="form-control @error('file') is-invalid @enderror" aria-describedby="savegame-file-help @error('file') savegame-file-error @enderror" @error('file') aria-invalid="true" @enderror>
                        <p class="form-text" id="savegame-file-help">{{ __('savegames_ui.file_help') }}</p>
                        @error('file')<div class="invalid-feedback" id="savegame-file-error">{{ $message }}</div>@enderror
                    </div>
                    <x-common.select-field name="slot" :label="__('app.savegame_slot')" required>
                        @for($i=1;$i<=15;$i++)
                            <option value="{{ $i }}" @selected(is_scalar(old('slot',1)) && (string)old('slot',1)===(string)$i)>{{ __('savegames_ui.slot',['slot'=>$i]) }}{{ in_array($i,array_column($savegames,'slot')) ? ' · '.__('savegames_ui.occupied') : '' }}</option>
                        @endfor
                    </x-common.select-field>
                    <p class="text-warning mb-0">{{ __('app.attention_uploading_can_overwrite') }}</p>
                </div>
                <div class="card-footer rm-form-actions"><button type="submit" class="btn btn-primary">{{ __('app.upload.action') }}</button></div>
            </form>
        </section>
    @endunless
</div>
@endsection
