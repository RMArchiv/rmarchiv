@extends('layouts.app')
@section('pagetitle', __('lost_games.reviews_title'))
@section('content')
<div class="container" data-lost-game-reviews>
    <x-common.page-heading :title="__('lost_games.reviews_title')" :description="$entry->title" icon="fa-search">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('preservation.lost-games.show', $entry->id) }}">{{ __('lost_games.moderation_title') }}</a>
            <a class="btn btn-secondary" href="{{ route('preservation.lost-games.hints', $entry->id) }}">{{ __('lost_games.hints_title') }}</a>
            <a class="btn btn-secondary" href="{{ route('preservation.sources', $entry->id) }}">{{ __('preservation.provenance') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    <p>{{ __('lost_games.reviews_help') }}</p>
    @if(session('lost_review_saved'))
        <p class="alert alert-success" role="status">{{ __('lost_games.saved') }}</p>
    @endif
    @if($active && !$pending)
        <section class="card card-body mb-3">
            <h2 class="h5">{{ __('lost_games.review_propose') }}</h2>
            @if($hints->isNotEmpty() && $sources->isNotEmpty())
                <form method="POST" action="{{ route('preservation.lost-games.reviews.propose', $entry->id) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $current->revision }}">
                    <label class="form-label" for="recovery-hint-id">{{ __('lost_games.review_hint') }}</label>
                    <select class="form-select mb-3" id="recovery-hint-id" name="hint_id" required>
                        <option value="" selected disabled>{{ __('lost_games.choose') }}</option>
                        @foreach($hints as $hint)
                            <option value="{{ $hint->id }}">{{ __('lost_games.hint_number', ['id'=>$hint->id]) }} — {{ \Illuminate\Support\Str::limit($hint->hint, 100) }}</option>
                        @endforeach
                    </select>
                    <label class="form-label" for="recovery-source">{{ __('lost_games.review_source') }}</label>
                    <select class="form-select mb-3" id="recovery-source" name="source" required>
                        <option value="" selected disabled>{{ __('lost_games.choose') }}</option>
                        @foreach($sources as $source)
                            <option value="{{ $source->id }}:{{ $source->revision }}">#{{ $source->id }} · {{ $source->revision }} — {{ $source->source_label }}</option>
                        @endforeach
                    </select>
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" id="recovery-propose-confirm" name="confirm" value="1" required>
                        <label class="form-check-label" for="recovery-propose-confirm">{{ __('lost_games.review_confirm') }}</label>
                    </div>
                    <button class="btn btn-primary" type="submit">{{ __('lost_games.review_propose') }}</button>
                </form>
            @else
                <p>{{ __('lost_games.review_no_candidates') }}</p>
            @endif
            <nav aria-label="{{ __('lost_games.review_hint') }}">{{ $hints->links('vendor.pagination.bootstrap-4') }}</nav>
            <nav aria-label="{{ __('lost_games.review_source') }}">{{ $sources->links('vendor.pagination.bootstrap-4') }}</nav>
        </section>
    @endif
    <section aria-labelledby="recovery-history-heading">
        <h2 class="h5" id="recovery-history-heading">{{ __('lost_games.history') }}</h2>
        @forelse($history as $review)
            <article class="card card-body mb-3" data-recovery-review="{{ $review->id }}">
                <h3 class="h6">#{{ $review->id }} · {{ __('lost_games.review_'.$review->state) }}</h3>
                <p class="text-break">{{ __('lost_games.hint_revision', ['revision'=>$review->revision]) }} · {{ __('lost_games.hint_number', ['id'=>$review->hint_id]) }} · {{ __('lost_games.review_source') }} #{{ $review->source_id }} / {{ $review->source_revision }}</p>
                <p class="small">{{ $review->created_at }} @if($review->reviewed_at) → {{ $review->reviewed_at }} @endif</p>
                @if($actions[$review->id]['reject'])
                    <form method="POST" action="{{ route('preservation.lost-games.reviews.review', [$entry->id,$review->id]) }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $review->revision }}">
                        <label class="form-label" for="decision-{{ $review->id }}">{{ __('lost_games.action') }}</label>
                        <select class="form-select mb-3" name="decision" id="decision-{{ $review->id }}" required>
                            <option value="" disabled selected>{{ __('lost_games.choose') }}</option>
                            @if($actions[$review->id]['approve'])<option value="approve">{{ __('lost_games.review_approve') }}</option>@endif
                            <option value="reject">{{ __('lost_games.review_reject') }}</option>
                        </select>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="confirm-{{ $review->id }}" name="confirm" value="1" required>
                            <label class="form-check-label" for="confirm-{{ $review->id }}">{{ __('lost_games.review_confirm') }}</label>
                        </div>
                        <button class="btn btn-primary" type="submit">{{ __('lost_games.save') }}</button>
                    </form>
                @endif
            </article>
        @empty
            <p>{{ __('lost_games.review_empty') }}</p>
        @endforelse
        {{ $history->links('vendor.pagination.bootstrap-4') }}
    </section>
</div>
@endsection
