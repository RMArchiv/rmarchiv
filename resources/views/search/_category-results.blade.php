<div class="card">
    @forelse($results as $result)
        @php
            $href = match($category) {
                'developers' => route('developer.show.sorted',[$result->id]),
                'resources' => route('resources.show',[$result->type,$result->cat,$result->id]),
                'forum' => (!empty($referenceGame) || !$result->title_match) && $result->matched_post_id
                    ? \App\Models\BoardPost::permalink($result->id, $result->matched_post_id)
                    : route('board.thread.show',[$result->id]),
            };
        @endphp
        <article class="card-body border-bottom text-break" data-category-result="{{ $category }}:{{ $result->id }}">
            <h3 class="h5 mb-1"><a href="{{ $href }}">{{ $result->title }}</a></h3>
            @if($category === 'resources')
                <p class="small text-muted mb-1">{{ $result->type }} · {{ $result->cat }}</p>
                <p class="mb-0">{{ \Illuminate\Support\Str::limit(strip_tags($result->desc_md ?? ''),180) }}</p>
            @elseif($category === 'forum')
                <p class="small text-muted mb-1"><a href="{{ route('board.cat.show', $result->cat_id) }}">{{ $result->category_title }}</a></p>
                @if($result->matched_post_id)
                    <p class="mb-1 text-break" data-forum-search-excerpt>{{ $result->matched_excerpt }}</p>
                    <a class="small" data-forum-search-hit href="{{ \App\Models\BoardPost::permalink($result->id, $result->matched_post_id) }}">{{ __('forum_search.matching_post') }}</a>
                @endif
            @endif
        </article>
    @empty
        <div class="card-body"><x-common.state state="empty" :title="__('app.search_nothing_found')" /></div>
    @endforelse
    @if($results->hasPages())
        <div class="card-footer">{{ $results->links('vendor.pagination.bootstrap-4') }}</div>
    @endif
</div>
