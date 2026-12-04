@extends('layouts.app')
@section('pagetitle', __('library.edit'))
@section('content')
<div class="container" data-library-edit>
    <x-common.page-heading :title="__('library.edit')" :description="$entry->title" icon="fa-bookmark">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('games.show',$entry->id) }}">{{ __('app.games') }}: {{ $entry->title }}</a><a class="btn btn-secondary" href="{{ route('library.index') }}">{{ __('library.title') }}</a></x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('library.private') }}</p>
    @if(config('playtime.enabled') === true)<p><a class="btn btn-secondary" data-playtime-link href="{{ route('playtime.show',$entry->id) }}"><i class="fa fa-clock-o" aria-hidden="true"></i> {{ __('playtime.title') }}</a></p>@endif
    @if(session('library_saved'))<p role="status" class="alert alert-success" data-library-saved>{{ __('library.saved') }}</p>@endif
    @if($invalid)<p role="alert" class="alert alert-danger">{{ __('library.invalid') }}</p>@endif
    <section class="card card-body mb-3">
        <form method="POST" action="{{ route('library.store',$entry->id) }}" data-library-form>
            @csrf
            <label class="form-label" for="library-edit-status">{{ __('library.status') }}</label>
            <select class="form-select mb-3" name="status" id="library-edit-status">
                <option value="">{{ __('library.statuses.none') }}</option>
                @foreach(\App\Models\UserGameState::STATUSES as $status)<option value="{{ $status }}" @selected($state?->status===$status)>{{ __('library.statuses.'.$status) }}</option>@endforeach
            </select>
            <div class="form-check mb-3"><input type="checkbox" class="form-check-input" name="favorite" value="1" id="library-edit-favorite" @checked($state?->favorite)><label for="library-edit-favorite" class="form-check-label">{{ __('library.favorite') }}</label></div>
            <label for="library-edit-note" class="form-label">{{ __('library.note') }}</label>
            <textarea name="note" id="library-edit-note" class="form-control mb-2" rows="5" aria-describedby="library-note-help">{{ $state?->note }}</textarea>
            <p class="small text-muted" id="library-note-help">{{ __('library.note_help') }}</p>
            <button type="submit" class="btn btn-primary">{{ __('library.save') }}</button>
        </form>
    </section>
    @if($state)
        <section class="card card-body"><h2 class="h5">{{ __('library.remove') }}</h2>
            <form method="POST" action="{{ route('library.remove',$entry->id) }}">
                @csrf
                <label class="form-check-label"><input type="checkbox" class="form-check-input" name="confirm" value="1" required> {{ __('library.confirm') }}</label>
                <button class="btn btn-danger mt-2 d-block" type="submit">{{ __('library.remove') }}</button>
            </form>
        </section>
    @endif
</div>
@endsection
