@extends('layouts.app')
@section('pagetitle', __('preservation.provenance'))
@section('content')
<div class="container" data-archive-sources>
    <x-common.page-heading :title="__('preservation.provenance')" :description="$game->title" icon="fa-book">
        <x-slot:actions>
            <a class="btn btn-primary" data-source-create href="{{ route('preservation.sources.create',$game->id) }}">{{ __('preservation.add_source') }}</a>
            <a class="btn btn-secondary" href="{{ route('preservation.status',$game->id) }}">{{ __('preservation.title') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('preservation.provenance_help') }}</p>
    @if(session('archive_source_saved'))
        <p class="alert alert-success" role="status">{{ __('preservation.source_saved') }}</p>
    @endif
    @forelse($sources as $source)
        <article class="card card-body mb-3" data-archive-source="{{ $source->id }}">
            <h2 class="h5 text-break">#{{ $source->id }} · {{ $source->source_label }}</h2>
            <p data-source-state="{{ $source->withdrawn_at ? 'withdrawn' : $source->status }}">
                <strong>{{ __('preservation.source_'.$source->status) }}</strong>
                @if($source->withdrawn_at) · {{ __('preservation.source_withdrawn') }} @endif
                · {{ __('preservation.source_private') }}
            </p>
            <dl class="row mb-2">
                <dt class="col-sm-4">{{ __('preservation.kind') }}</dt><dd class="col-sm-8">{{ __('preservation.kind_'.$source->kind) }}</dd>
                <dt class="col-sm-4">{{ __('preservation.file') }}</dt><dd class="col-sm-8">{{ $source->gamefile_id ? '#'.$source->gamefile_id : __('preservation.unspecified') }}</dd>
                <dt class="col-sm-4">{{ __('preservation.source_date') }}</dt><dd class="col-sm-8">{{ $source->source_date ?? __('preservation.unspecified') }}</dd>
                <dt class="col-sm-4">{{ __('preservation.original_name') }}</dt><dd class="col-sm-8 text-break">{{ $source->original_name ?? __('preservation.unspecified') }}</dd>
                <dt class="col-sm-4">{{ __('preservation.source_url') }}</dt><dd class="col-sm-8 text-break">{{ $source->source_url ?? __('preservation.unspecified') }}</dd>
                <dt class="col-sm-4">{{ __('preservation.recorded') }}</dt><dd class="col-sm-8">{{ $source->created_at }} · {{ __('preservation.actor_id',['id'=>$source->recorded_by ?? '—']) }}</dd>
                @if($source->reviewed_at)
                    <dt class="col-sm-4">{{ __('preservation.reviewed') }}</dt><dd class="col-sm-8">{{ $source->reviewed_at }} · {{ __('preservation.actor_id',['id'=>$source->reviewed_by ?? '—']) }}</dd>
                @endif
                @if($source->supersedes_id)
                    <dt class="col-sm-4">{{ __('preservation.replaces') }}</dt><dd class="col-sm-8">#{{ $source->supersedes_id }}</dd>
                @endif
                @if($source->withdrawn_at)
                    <dt class="col-sm-4">{{ __('preservation.source_withdrawn') }}</dt><dd class="col-sm-8">{{ $source->withdrawn_at }} · {{ __('preservation.actor_id',['id'=>$source->withdrawn_by ?? '—']) }}</dd>
                    <dt class="col-sm-4">{{ __('preservation.reason') }}</dt><dd class="col-sm-8 text-break">{{ $source->withdrawal_reason==='superseded' ? __('preservation.superseded') : $source->withdrawal_reason }}</dd>
                @endif
            </dl>
            @if($source->kind==='original_file')
                <p class="small" data-original-binding="{{ $originalStates[$source->id] ?? 'unbound' }}">{{ __('preservation.original_binding_'.($originalStates[$source->id] ?? 'unbound')) }}</p>
            @endif
            <h3 class="h6">{{ __('preservation.evidence') }}</h3>
            <p class="text-break" style="white-space:pre-wrap">{{ $source->evidence }}</p>
            @if(!$source->withdrawn_at)
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <a class="btn btn-secondary" href="{{ route('preservation.sources.correct',[$game->id,$source->id]) }}" data-source-correct>{{ __('preservation.correct') }}</a>
                    @if($source->status==='pending')
                        @if((int)$source->recorded_by !== (int)Auth::id())
                            <form method="POST" action="{{ route('preservation.sources.review',[$game->id,$source->id]) }}" class="d-flex flex-wrap gap-2">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $source->revision }}">
                                <button class="btn btn-primary" name="decision" value="approve" type="submit" @disabled(($originalStates[$source->id] ?? null)==='stale')>{{ __('preservation.approve') }}</button>
                                <button class="btn btn-secondary" name="decision" value="reject" type="submit">{{ __('preservation.reject') }}</button>
                            </form>
                        @else
                            <p class="small mb-0">{{ __('preservation.second_reviewer') }}</p>
                        @endif
                    @endif
                </div>
                <details class="mt-3">
                    <summary>{{ __('preservation.withdraw') }}</summary>
                    <form method="POST" class="mt-2" action="{{ route('preservation.sources.withdraw',[$game->id,$source->id]) }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $source->revision }}">
                        <label class="form-label" for="reason-{{ $source->id }}">{{ __('preservation.reason') }}</label>
                        <input class="form-control mb-2" id="reason-{{ $source->id }}" name="reason" maxlength="500" required>
                        <div class="form-check mb-2"><input class="form-check-input" id="withdraw-{{ $source->id }}" type="checkbox" name="confirm" value="1" autocomplete="off" required><label class="form-check-label" for="withdraw-{{ $source->id }}">{{ __('preservation.withdraw_confirm') }}</label></div>
                        <button class="btn btn-danger" type="submit">{{ __('preservation.withdraw') }}</button>
                    </form>
                </details>
            @endif
        </article>
    @empty
        <p class="card card-body" data-source-empty>{{ __('preservation.no_sources') }}</p>
    @endforelse
    {{ $sources->links() }}
</div>
@endsection
