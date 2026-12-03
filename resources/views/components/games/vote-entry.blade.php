@props(['game','vote','current'=>false'])
@php
    $hasComment = \App\Support\GameReviews::hasComment($vote);
@endphp
<article id="{{ $hasComment ? 'v' : 'c' }}{{ $vote->id }}" class="rm-discussion-entry" data-game-review data-vote-id="{{ $vote->id }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="text-break">
            @if($vote->user)
                <a href="{{ url('users',$vote->user_id) }}" class="fw-semibold">{{ $vote->user->name }}</a>
            @else
                <span class="fw-semibold">{{ __('app.user_not_found') }}</span>
            @endif
            @if($vote->created_at)
                <time class="small text-muted ms-1" datetime="{{ $vote->created_at->toAtomString() }}">{{ $vote->created_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>
            @endif
        </div>
        @unless($hasComment)
            @include('reports._partials.report-button', ['reportType'=>'comment','reportId'=>$vote->id,'reportLabel'=>$game->title])
        @endunless
    </div>
    <div class="mt-2">
        @if(\App\Support\GameReviews::isValidVote($vote))
            <strong><i class="fa {{ $vote->vote_up == 1 ? 'fa-thumbs-up' : 'fa-thumbs-down' }}" aria-hidden="true"></i> {{ $vote->vote_up == 1 ? __('game_reviews.positive') : __('game_reviews.negative') }}</strong>
            @if(!$current)<span class="small text-muted ms-2">{{ __('game_reviews.historical') }}</span>@endif
        @else
            <span class="small text-muted">{{ __('game_reviews.ambiguous') }}</span>
        @endif
    </div>
</article>
