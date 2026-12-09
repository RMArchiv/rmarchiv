<li class="list-group-item d-flex flex-wrap align-items-start gap-2" data-forum-overview-category="{{ $cat->id }}">
    @if($cat->posts_count > 0 && $cat->last_user)
        <a href="{{ url('users', $cat->last_user->id) }}" class="flex-shrink-0">
            <img width="42" height="42" src="//{{ config('app.avatar_path') }}?size=42&gender=male&id={{ $cat->last_user->id }}" alt="{{ $cat->last_user->name }}">
        </a>
    @endif
    <div class="flex-grow-1 text-break">
        <h3 class="h6 mb-1">
            <a href="{{ route('board.cat.show', $cat->id) }}">{{ $cat->title }}</a>
        </h3>
        @if($cat->posts_count > 0 && $cat->last_user)
            <div class="small text-muted">
                {{ trans('app.last_reply') }}
                <time datetime="{{ $cat->last_created_at }}" title="{{ $cat->last_created_at }}">{{ \Carbon\Carbon::parse($cat->last_created_at)->diffForHumans() }}</time>
                {{ trans('app.by') }}
                <a href="{{ url('users', $cat->last_user->id) }}">{{ $cat->last_user->name }}</a>
            </div>
        @endif
    </div>
    <span class="small text-muted" data-forum-post-count="{{ $cat->posts_count }}">{{ trans_choice('forum_overview.post_count', $cat->posts_count, ['count' => $cat->posts_count]) }}</span>
</li>
