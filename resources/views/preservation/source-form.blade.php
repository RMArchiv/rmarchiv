@extends('layouts.app')
@section('pagetitle', __('preservation.provenance'))
@section('content')
<div class="container" data-archive-source-form>
    <x-common.page-heading :title="__($source ? 'preservation.correct' : 'preservation.add_source')" :description="$game->title" icon="fa-book">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('preservation.sources',$game->id) }}">{{ __('preservation.provenance') }}</a></x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('preservation.provenance_help') }}</p>
    <p class="small text-muted">{{ __('preservation.original_binding_help') }}</p>
    <form class="card card-body" method="POST" action="{{ $source ? route('preservation.sources.replace',[$game->id,$source->id]) : route('preservation.sources.store',$game->id) }}">
        @csrf
        @if($source)<input type="hidden" name="revision" value="{{ $source->revision }}">@endif
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="source-kind">{{ __('preservation.kind') }}</label>
                <select id="source-kind" name="kind" class="form-select" required>
                    @foreach(['website','release','original_file','other'] as $kind)
                        <option value="{{ $kind }}" @selected(($source->kind ?? 'website')===$kind)>{{ __('preservation.kind_'.$kind) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6"><label class="form-label" for="source-file">{{ __('preservation.file') }}</label>
                <select id="source-file" name="gamefile_id" class="form-select">
                    <option value="">{{ __('preservation.unspecified') }}</option>
                    @foreach($files as $file)
                        <option value="{{ $file->id }}" @selected((int)($source->gamefile_id ?? 0)===(int)$file->id)>#{{ $file->id }} · {{ $file->release_version }}@if($file->trashed()) · {{ __('preservation.file_withdrawn') }}@elseif($file->forbidden) · {{ __('preservation.file_restricted') }}@endif</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6"><label class="form-label" for="source-label">{{ __('preservation.source_label') }}</label><input id="source-label" class="form-control" name="source_label" maxlength="255" value="{{ $source->source_label ?? '' }}" required></div>
            <div class="col-md-6"><label class="form-label" for="source-date">{{ __('preservation.source_date') }}</label><input id="source-date" class="form-control" type="date" name="source_date" min="1900-01-01" max="{{ now()->toDateString() }}" value="{{ $source->source_date ?? '' }}"></div>
            <div class="col-12"><label class="form-label" for="source-url">{{ __('preservation.source_url') }}</label><input id="source-url" class="form-control" type="text" name="source_url" maxlength="2048" value="{{ $source->source_url ?? '' }}"></div>
            <div class="col-12"><label class="form-label" for="source-original">{{ __('preservation.original_name') }}</label><input id="source-original" class="form-control" name="original_name" maxlength="255" value="{{ $source->original_name ?? '' }}"><p class="form-text">{{ __('preservation.original_help') }}</p></div>
            <div class="col-12"><label class="form-label" for="source-evidence">{{ __('preservation.evidence') }}</label><textarea id="source-evidence" class="form-control" name="evidence" rows="6" maxlength="4000" required>{{ $source->evidence ?? '' }}</textarea></div>
            @if($source)
                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" id="source-confirm" value="1" required autocomplete="off"><label class="form-check-label" for="source-confirm">{{ __('preservation.correct_confirm') }}</label></div></div>
            @endif
            <div class="col-12"><button class="btn btn-primary" type="submit">{{ __('preservation.save_source') }}</button></div>
        </div>
    </form>
</div>
@endsection
