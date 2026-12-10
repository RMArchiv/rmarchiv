@php($reaction = $postReactions[$post->id] ?? ['total' => 0, 'own' => false])
<div class="d-flex flex-wrap align-items-center gap-2 mt-3" data-forum-reaction="{{ $post->id }}">
    <span class="small" data-reaction-count="{{ $reaction['total'] }}">{{ trans_choice('forum_reaction.count', $reaction['total'], ['count' => $reaction['total']]) }}</span>
    @if(Auth::check() && !Auth::user()->isBanned() && ($reaction['own'] || Gate::allows('reply', $post->thread)))
        <form method="POST" action="{{ route('board.post.reaction', [$post->thread_id, $post->id]) }}" class="m-0">
            @csrf
            <input type="hidden" name="enabled" value="{{ $reaction['own'] ? 0 : 1 }}">
            <button type="submit" class="btn btn-sm btn-secondary" aria-pressed="{{ $reaction['own'] ? 'true' : 'false' }}" aria-label="{{ __('forum_reaction.label', ['action' => $reaction['own'] ? __('forum_reaction.remove') : __('forum_reaction.add'), 'post' => $post->id]) }}">
                {{ $reaction['own'] ? __('forum_reaction.remove') : __('forum_reaction.add') }}
            </button>
        </form>
    @endif
</div>
