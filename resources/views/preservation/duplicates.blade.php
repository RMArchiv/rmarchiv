@extends('layouts.app')
@section('pagetitle', __('preservation.duplicates_title'))
@section('content')
<div class="container" data-duplicate-review>
    <x-common.page-heading :title="__('preservation.duplicates_title')" :description="__('preservation.duplicates_help')" icon="fa-copy">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('games.index') }}">{{ __('preservation.back_catalog') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    @if(session('duplicate_saved'))
        <p class="alert alert-success" role="status">{{ __('preservation.duplicate_saved') }}</p>
    @endif
    <p>{{ __('preservation.duplicates_notice') }}</p>
    @forelse($items as $item)
        <section class="card card-body mb-3">
            <h2 class="h5">{{ __('preservation.duplicate_group') }} {{ $loop->iteration + ($groups->currentPage()-1)*20 }}</h2>
            @if($item['truncated']) <p class="alert alert-warning">{{ __('preservation.duplicate_truncated') }}</p> @endif
            @foreach($item['pairs'] as $pair)
                <article class="border-top py-3" data-duplicate-pair="{{ $pair['left']->file_id }}-{{ $pair['right']->file_id }}">
                    <h3 class="h6 text-break">
                        <a href="{{ route('preservation.status',$pair['left']->game_id) }}">{{ $pair['left']->game_title }}</a>
                        · {{ __('preservation.file') }} #{{ $pair['left']->file_id }}
                        /
                        <a href="{{ route('preservation.status',$pair['right']->game_id) }}">{{ $pair['right']->game_title }}</a>
                        · {{ __('preservation.file') }} #{{ $pair['right']->file_id }}
                    </h3>
                    <p class="small">{{ __('preservation.duplicate_checked') }} {{ $pair['left']->checked_at }} / {{ $pair['right']->checked_at }}</p>
                    @if($pair['review'])
                        <p data-review-current="{{ $pair['current'] ? 'yes' : 'no' }}">
                            {{ __('preservation.duplicate_'.($pair['current'] ? 'review_current' : 'review_old')) }}:
                            {{ __('preservation.duplicate_decision_'.$pair['review']->decision) }}
                            · {{ __('preservation.actor_id',['id'=>$pair['review']->recorded_by]) }}
                            · {{ $pair['review']->created_at }}
                        </p>
                        <p class="text-break" style="white-space:pre-wrap">{{ $pair['review']->reason }}</p>
                    @else
                        <p>{{ __('preservation.duplicate_unreviewed') }}</p>
                    @endif
                    @if($pair['history']->isNotEmpty())
                        <details class="mb-3" data-review-history>
                            <summary>{{ __('preservation.duplicate_history') }} ({{ $pair['history']->count() }})</summary>
                            <ol class="mt-2">
                                @foreach($pair['history'] as $entry)
                                    <li class="mb-2 text-break" data-review-revision="{{ $entry->revision }}">
                                        {{ __('preservation.duplicate_decision_'.$entry->decision) }}
                                        · {{ __('preservation.actor_id',['id'=>$entry->recorded_by]) }}
                                        · {{ $entry->created_at }}
                                        <p class="mb-0" style="white-space:pre-wrap">{{ $entry->reason }}</p>
                                    </li>
                                @endforeach
                            </ol>
                        </details>
                    @endif
                    <details>
                        <summary>{{ __('preservation.duplicate_review_action') }}</summary>
                        <form class="mt-3" method="POST" action="{{ route('preservation.duplicates.review',[$pair['left']->file_id,$pair['right']->file_id]) }}">
                            @csrf
                            <input type="hidden" name="left_check_id" value="{{ $pair['left']->receipt_id }}">
                            <input type="hidden" name="right_check_id" value="{{ $pair['right']->receipt_id }}">
                            <input type="hidden" name="revision" value="{{ $pair['review']->revision ?? 0 }}">
                            <label class="form-label" for="decision-{{ $pair['left']->file_id }}-{{ $pair['right']->file_id }}">{{ __('preservation.duplicate_decision') }}</label>
                            <select class="form-select mb-3" id="decision-{{ $pair['left']->file_id }}-{{ $pair['right']->file_id }}" name="decision" required>
                                @foreach(['same_content','distinct_release','needs_investigation'] as $decision)
                                    <option value="{{ $decision }}">{{ __('preservation.duplicate_decision_'.$decision) }}</option>
                                @endforeach
                            </select>
                            <label class="form-label" for="reason-{{ $pair['left']->file_id }}-{{ $pair['right']->file_id }}">{{ __('preservation.reason') }}</label>
                            <textarea class="form-control mb-3" id="reason-{{ $pair['left']->file_id }}-{{ $pair['right']->file_id }}" name="reason" maxlength="500" required></textarea>
                            <div class="form-check mb-3">
                                <input class="form-check-input" id="confirm-{{ $pair['left']->file_id }}-{{ $pair['right']->file_id }}" type="checkbox" name="confirm" value="1" autocomplete="off" required>
                                <label class="form-check-label" for="confirm-{{ $pair['left']->file_id }}-{{ $pair['right']->file_id }}">{{ __('preservation.duplicate_confirm') }}</label>
                            </div>
                            <button class="btn btn-primary" type="submit">{{ __('preservation.duplicate_review_action') }}</button>
                        </form>
                    </details>
                </article>
            @endforeach
        </section>
    @empty
        <p class="card card-body" data-duplicate-empty>{{ __('preservation.duplicate_empty') }}</p>
    @endforelse
    {{ $groups->links() }}
</div>
@endsection
