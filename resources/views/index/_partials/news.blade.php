<section class="rm-landing-panel" aria-labelledby="rm-home-news">
    <div class="rm-landing-panel-heading"><h3 id="rm-home-news"><i class="fa fa-newspaper" aria-hidden="true"></i> {{ __('app.news') }}</h3><a href="{{ url('/news') }}">{{ __('home.view_all') }}</a></div>
    <ul class="rm-landing-rows">
        @foreach($news as $new)
            <li class="rm-home-news-card rm-landing-news-row">
                <a href="{{ url('/news', $new->id) }}"><strong>{{ $new->title }}</strong></a>
                @if($new->created_at)<time datetime="{{ $new->created_at->toAtomString() }}">{{ $new->created_at->translatedFormat('d.m.Y') }}</time>@endif
                @if($loop->first)
                    @php($excerpt = \App\Helpers\InlineBoxHelper::plainExcerpt($new->news_md, $new->news_html, 180))
                    @if($excerpt !== '')<p class="rm-home-news-excerpt">{{ $excerpt }}</p>@endif
                @endif
            </li>
        @endforeach
    </ul>
</section>
