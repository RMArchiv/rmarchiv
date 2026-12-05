@extends('layouts.app')
@section('pagetitle', __('library.privacy_title'))
@section('content')
<div class="container" data-library-privacy>
    <x-common.page-heading :title="__('library.privacy_title')" :description="__('library.privacy_help')" icon="fa-shield">
        <x-slot:actions>
            <a class="btn btn-primary" href="{{ route('library.all-privacy') }}">{{ __('p04privacy.title') }}</a>
            <a class="btn btn-secondary" href="{{ route('library.export') }}">{{ __('library.export') }}</a>
            <a class="btn btn-secondary" href="{{ route('lists.export') }}">{{ __('collections.export') }}</a>
            <a class="btn btn-secondary" href="{{ route('playtime.privacy') }}">{{ __('playtime.privacy_title') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('library_removed'))<p role="status" class="alert alert-success">{{ __('library.removed') }}</p>@endif
    @forelse($entries as $entry)
        <article class="card card-body mb-3" data-library-privacy-game="{{ $entry->game_id }}">
            <h2 class="h5">{{ __('library.entry_id',['id'=>$entry->game_id]) }}</h2>
            <details>
                <summary>{{ __('library.remove') }}</summary>
                <form method="POST" action="{{ route('library.remove',$entry->game_id) }}" class="mt-2">
                    @csrf
                    <label class="form-check-label"><input type="checkbox" class="form-check-input" name="confirm" value="1" required> {{ __('library.confirm') }}</label>
                    <button class="btn btn-danger d-block mt-2" type="submit">{{ __('library.remove') }}</button>
                </form>
            </details>
        </article>
    @empty
        <p data-library-privacy-empty>{{ __('library.empty') }}</p>
    @endforelse
    {{ $entries->links() }}
</div>
@endsection
