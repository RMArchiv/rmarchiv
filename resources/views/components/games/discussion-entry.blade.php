@props(['game','comment','review'=>false,'current'=>false])
<article id="c{{ $comment->id }}" class="rm-discussion-entry" data-game-entry="{{ $comment->id }}" @if($review) data-game-review @else data-game-comment @endif>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div class="text-break">
            @if($comment->user)
                <a href="{{ url('users',$comment->user_id) }}" class="fw-semibold">{{ $comment->user->name }}</a>
            @else
                <span class="fw-semibold">{{ __('app.user_not_found') }}</span>
            @endif
            @if($comment->created_at)
                <time class="small text-muted ms-1" datetime="{{ $comment->created_at->toAtomString() }}">{{ $comment->created_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>
            @endif
        </div>
        @include('reports._partials.report-button', ['reportType'=>'comment','reportId'=>$comment->id,'reportLabel'=>$game->title])
    </div>
    @if($review)
        <p class="mt-2 mb-2">
            @if(\App\Support\GameReviews::isValidVote($comment))
                <strong><i class="fa {{ $comment->vote_up == 1 ? 'fa-thumbs-up' : 'fa-thumbs-down' }}" aria-hidden="true"></i> {{ $comment->vote_up == 1 ? __('game_reviews.positive') : __('game_reviews.negative') }}</strong>
                @if(!$current)<span class="small text-muted ms-2">{{ __('game_reviews.historical') }}</span>@endif
            @else
                <span class="small text-muted">{{ __('game_reviews.ambiguous') }}</span>
            @endif
        </p>
    @endif
    <div class="rm-discussion-body text-break mt-2">
        @if($review && trim((string)$comment->comment_md) === '' && trim((string)$comment->comment_html) === '')
            <p class="small text-muted mb-0">{{ __('game_reviews.no_text') }}</p>
        @else
            {!! \App\Helpers\InlineBoxHelper::renderMarkdown($comment->comment_md, $comment->comment_html) !!}
        @endif
    </div>
</article>
