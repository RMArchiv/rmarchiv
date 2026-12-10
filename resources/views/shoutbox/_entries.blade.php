<ul class="list-group list-group-flush rm-shout-list">
    @forelse($shoutbox as $shout)
        @php
            $author = data_get($shout, 'user');
            $created = data_get($shout, 'created_at');
            $created = is_string($created) ? \Illuminate\Support\Carbon::parse($created) : $created;
        @endphp
        <li class="list-group-item rm-shout-entry">
            <div class="rm-shout-meta">
                @if($author)
                    <a href="{{ url('users', data_get($author, 'id')) }}" class="rm-shout-author">
                        <img width="28" height="28" loading="lazy" decoding="async" src="//{{ config('app.avatar_path') }}?gender=male&id={{ data_get($author, 'id') }}" alt="" class="avatar">
                        <span>{{ data_get($author, 'name') }}</span>
                    </a>
                @else
                    <span>{{ __('shoutbox.unknown_author') }}</span>
                @endif
                @if($created)<time datetime="{{ $created->toAtomString() }}" title="{{ $created }}">{{ $created->diffForHumans() }}</time>@endif
            </div>
            <div class="rm-editorial-prose rm-shout-body">
                {!! \App\Helpers\InlineBoxHelper::renderMarkdown(data_get($shout, 'shout_md'), data_get($shout, 'shout_html'), false) !!}
            </div>
        </li>
    @empty
        <li class="list-group-item"><x-common.state state="empty" :title="__('shoutbox.empty')" /></li>
    @endforelse
</ul>
