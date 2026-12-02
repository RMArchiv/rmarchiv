<section class="rm-home-section" aria-labelledby="rm-home-news">
    <div class="rm-home-section-heading">
        <h2 id="rm-home-news">{{ __('app.news') }}</h2>
        <a href="{{ url('/news') }}">{{ __('home.view_all') }}</a>
    </div>
    <div class="rm-home-news-grid">
        @foreach($news as $new)
            @php($excerpt = \App\Helpers\InlineBoxHelper::plainExcerpt($new->news_md, $new->news_html, 180))
            <article class="rm-home-news-card">
                <h3><a href="{{ url('/news', $new->id) }}">{{ $new->title }}</a></h3>
                @if($excerpt !== '')
                    <p class="rm-home-news-excerpt">{{ $excerpt }}</p>
                @endif
                <div class="rm-home-news-meta">
                    @if($new->created_at)
                        <time datetime="{{ $new->created_at->toAtomString() }}">{{ $new->created_at->translatedFormat('d.m.Y') }}</time>
                    @endif
                    @if($new->user)
                        <a href="{{ url('users', $new->user->id) }}">{{ $new->user->name }}</a>
                    @endif
                    <span>{{ __('app.comments') }}: {{ $new->comments_count }}</span>
                    <a href="{{ url('/news', $new->id) }}" aria-label="{{ __('home.read_news', ['title' => $new->title]) }}">{{ __('home.read_more') }}</a>
                </div>
            </article>
        @endforeach
    </div>
</section>
