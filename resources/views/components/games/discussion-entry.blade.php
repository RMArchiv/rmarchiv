@props(['game','comment'])
<article id="c{{ $comment->id }}" class="rm-discussion-entry" data-game-entry="{{ $comment->id }}" data-game-comment>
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
    <div class="rm-discussion-body text-break mt-2">
        {!! \App\Helpers\InlineBoxHelper::renderMarkdown($comment->comment_md, $comment->comment_html) !!}
    </div>
</article>
