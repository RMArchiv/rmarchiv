@extends('layouts.app')
@section('pagetitle', __('playtime.title'))
@section('content')
<div class="container" data-playtime>
    <x-common.page-heading :title="__('playtime.title')" :description="$entry->title" icon="fa-clock-o">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('games.show',$entry->id) }}">{{ __('app.games') }}</a>
            <a class="btn btn-secondary" href="{{ route('library.edit',$entry->id) }}">{{ __('library.edit') }}</a>
            <a class="btn btn-secondary" href="{{ route('library.index') }}">{{ __('library.title') }}</a>
            <a class="btn btn-secondary" href="{{ route('playtime.index') }}" data-playtime-overview-link>{{ __('playtime.overview') }}</a>
            <a class="btn btn-secondary" href="{{ route('playtime.privacy') }}">{{ __('playtime.privacy_title') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('playtime.private') }}</p>
    @if(session('playtime_saved'))<p role="status" class="alert alert-success" data-playtime-saved>{{ __('playtime.saved') }}</p>@endif
    @if($status===422 || $status===409)<p role="alert" class="alert alert-danger" data-playtime-error>{{ __('playtime.'.($status===409?'conflict':'invalid')) }}</p>@endif
    @php($duration = fn($seconds) => __('playtime.duration',['hours'=>intdiv($seconds,3600),'minutes'=>intdiv($seconds%3600,60),'seconds'=>$seconds%60]))
    <div class="row g-3 mb-3">
        <div class="col-md-6"><section class="card card-body h-100"><h2 class="h5">{{ __('playtime.manual') }}</h2><strong class="h4" data-manual-total="{{ $state['seconds'] }}">{{ $duration($state['seconds']) }}</strong></section></div>
        <div class="col-md-6"><section class="card card-body h-100"><h2 class="h5">{{ __('playtime.automatic') }}</h2><strong class="h4" data-automatic-total="{{ $totals['automatic_seconds'] }}">{{ $duration($totals['automatic_seconds']) }}</strong><p class="mb-0">{{ __('playtime.automatic_help') }}</p></section></div>
    </div>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('playtime.correct') }}</h2>
        <p id="playtime-help">{{ __('playtime.help') }}</p>
        <form method="POST" action="{{ route('playtime.store',$entry->id) }}" data-playtime-form aria-describedby="playtime-help">
            @csrf
            <input type="hidden" name="revision" value="{{ $state['revision'] }}">
            <input type="hidden" name="generation" value="{{ $generation }}">
            <div class="row g-3 mb-3">
                @foreach(['hours'=>[intdiv($state['seconds'],3600),87600],'minutes'=>[intdiv($state['seconds']%3600,60),59],'seconds'=>[$state['seconds']%60,59]] as $field=>$values)
                    <div class="col-12 col-sm-4">
                        <label class="form-label" for="playtime-{{ $field }}">{{ __('playtime.'.$field) }}</label>
                        <input class="form-control" type="number" inputmode="numeric" name="{{ $field }}" id="playtime-{{ $field }}" min="0" max="{{ $values[1] }}" step="1" required value="{{ $draft[$field] ?? $values[0] }}" @if(in_array($field,$invalidFields,true)) aria-invalid="true" aria-describedby="playtime-{{ $field }}-error" @endif>
                        @if(in_array($field,$invalidFields,true))<p class="small mt-1 mb-0" id="playtime-{{ $field }}-error">{{ __('playtime.field_invalid') }}</p>@endif
                    </div>
                @endforeach
            </div>
            <button type="submit" class="btn btn-primary">{{ __('playtime.save') }}</button>
        </form>
    </section>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('playtime.files') }}</h2>
        @forelse($totals['files'] as $file=>$seconds)
            <div class="d-flex flex-wrap justify-content-between gap-2"><span>{{ __('playtime.file',['id'=>$file]) }}</span><strong data-playtime-file="{{ $file }}" data-playtime-file-seconds="{{ $seconds }}">{{ $duration($seconds) }}</strong></div>
        @empty
            <p class="mb-0">{{ __('playtime.no_files') }}</p>
        @endforelse
    </section>
</div>
@endsection
