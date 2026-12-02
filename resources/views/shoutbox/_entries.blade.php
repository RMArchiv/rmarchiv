<ul class="list-group list-group-flush rm-shout-list">
    @forelse($shoutbox as $shout)
        <li class="list-group-item rm-shout-entry">
            <div class="rm-shout-meta">
                @if($shout->user)
                    <a href="{{ url('users', $shout->user->id) }}" class="rm-shout-author">
                        <img width="28" height="28" loading="lazy" decoding="async" src="//{{ config('app.avatar_path') }}?gender=male&id={{ $shout->user->id }}" alt="" class="avatar">
                        <span>{{ $shout->user->name }}</span>
                    </a>
                @else
                    <span>{{ __('shoutbox.unknown_author') }}</span>
                @endif
                <time datetime="{{ $shout->created_at->toAtomString() }}" title="{{ $shout->created_at }}">{{ $shout->created_at->diffForHumans() }}</time>
            </div>
            <div class="rm-editorial-prose rm-shout-body">
                {!! \App\Helpers\InlineBoxHelper::renderMarkdown($shout->shout_md, $shout->shout_html, false) !!}
            </div>
        </li>
    @empty
        <li class="list-group-item"><x-common.state state="empty" :title="__('shoutbox.empty')" /></li>
    @endforelse
</ul>
