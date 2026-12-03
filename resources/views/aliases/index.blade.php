@extends('layouts.app')
@section('pagetitle', __('aliases.manage'))
@section('content')
<div class="container" data-alias-management>
    <x-common.page-heading :title="__('aliases.title')" :description="$title" :eyebrow="__('aliases.manage')" icon="fa-tag">
        <x-slot:actions><a class="btn btn-secondary" href="{{ $back }}">{{ __('aliases.back') }}</a></x-slot:actions>
    </x-common.page-heading>
    <x-common.form-errors />
    @if(session('alias_success'))
        <x-common.state state="success" :title="session('alias_success')" :announce="true" class="mb-3" />
    @endif
    <p>{{ __('aliases.intro') }}</p>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('aliases.new') }}</h2>
        <form method="POST" action="{{ route('archive-aliases.store', [$kind,$id]) }}" data-alias-create>
            @csrf
            <input type="hidden" name="action" value="create">
            <label for="alias-new-name" class="form-label">{{ __('aliases.name') }}</label>
            <input id="alias-new-name" name="name" class="form-control mb-2" required maxlength="255" value="{{ old('action') === 'create' && is_string(old('name')) ? old('name') : '' }}">
            <label for="alias-new-source" class="form-label">{{ __('aliases.source') }}</label>
            <textarea id="alias-new-source" name="source_note" class="form-control mb-2" rows="3" required maxlength="2000" aria-describedby="alias-new-help">{{ old('action') === 'create' && is_string(old('source_note')) ? old('source_note') : '' }}</textarea>
            <p class="small text-muted" id="alias-new-help">{{ __('aliases.source_help') }}</p>
            <button type="submit" class="btn btn-primary">{{ __('aliases.save') }}</button>
        </form>
    </section>
    @forelse($aliases as $alias)
        @php($revision = $revisions->get($alias->id))
        <section class="card card-body mb-3" data-alias-row="{{ $alias->id }}">
            <h2 class="h5 text-break">{{ $alias->name }}</h2>
            <p class="small" data-alias-status>{{ $alias->published_at !== null && $alias->published_at <= now()->toDateTimeString() ? __('aliases.published') : __('aliases.draft') }}</p>
            <form method="POST" action="{{ route('archive-aliases.store', [$kind,$id]) }}" data-alias-edit>
                @csrf
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="alias_id" value="{{ $alias->id }}">
                <input type="hidden" name="revision" value="{{ $revision->id ?? 0 }}">
                <label for="alias-name-{{ $alias->id }}" class="form-label">{{ __('aliases.name') }}</label>
                <input id="alias-name-{{ $alias->id }}" name="name" class="form-control mb-2" required maxlength="255" value="{{ $alias->name }}">
                <label for="alias-source-{{ $alias->id }}" class="form-label">{{ __('aliases.source') }}</label>
                <textarea id="alias-source-{{ $alias->id }}" name="source_note" class="form-control mb-2" rows="3" required maxlength="2000" aria-describedby="alias-new-help">{{ $revision->source_note ?? '' }}</textarea>
                <button type="submit" class="btn btn-secondary">{{ __('aliases.save') }}</button>
            </form>
            <div class="mt-3 pt-3 border-top">
                <p class="small mb-1">{{ __('aliases.preview') }}:</p>
                <p class="text-break mb-2"><strong>{{ $alias->name }}</strong> → {{ $title }}</p>
                @if($alias->published_at === null && trim($revision->source_note ?? '') !== '')
                    <p class="small">{{ __('aliases.public_help') }}</p>
                    <form method="POST" action="{{ route('archive-aliases.store', [$kind,$id]) }}" data-alias-publish>
                        @csrf
                        <input type="hidden" name="action" value="publish">
                        <input type="hidden" name="alias_id" value="{{ $alias->id }}">
                        <input type="hidden" name="revision" value="{{ $revision->id ?? 0 }}">
                        <button type="submit" class="btn btn-primary">{{ __('aliases.publish') }}</button>
                    </form>
                @elseif($alias->published_at !== null)
                    <form method="POST" action="{{ route('archive-aliases.store', [$kind,$id]) }}" data-alias-revoke>
                        @csrf
                        <input type="hidden" name="action" value="revoke">
                        <input type="hidden" name="alias_id" value="{{ $alias->id }}">
                        <input type="hidden" name="revision" value="{{ $revision->id ?? 0 }}">
                        <button type="submit" class="btn btn-secondary">{{ __('aliases.revoke') }}</button>
                    </form>
                @endif
            </div>
        </section>
    @empty
        <p>{{ __('aliases.empty') }}</p>
    @endforelse
    {{ $aliases->appends(request()->only('history_page'))->links() }}
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('aliases.history') }}</h2>
        @forelse($history as $event)
            <details class="border-top py-2" data-alias-audit>
                <summary class="text-break">{{ __('aliases.event_'.$event->action) }} · {{ $event->name }} · {{ $event->created_at }}</summary>
                <p class="small mb-1 mt-2">{{ __('aliases.editor') }}: {{ $event->actor_id }}</p>
                <p class="small text-break mb-0">{{ __('aliases.source') }}: {{ $event->source_note }}</p>
            </details>
        @empty
            <p>{{ __('aliases.history_empty') }}</p>
        @endforelse
        {{ $history->appends(request()->only('page'))->links() }}
    </section>
</div>
@endsection
