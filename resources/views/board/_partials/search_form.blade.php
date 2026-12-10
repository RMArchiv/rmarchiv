<form action="{{ route('board.search') }}" method="GET" role="search" aria-label="{{ __('forum_search.title') }}" class="card card-body mb-3" data-forum-search>
    @if($searchCategory)
        <input type="hidden" name="category_id" value="{{ $searchCategory->id }}">
    @endif
    <label for="forum-search-term" class="form-label">{{ $searchCategory ? __('forum_search.in_category', ['category' => $searchCategory->title]) : __('forum_search.title') }}</label>
    <div class="d-flex flex-wrap gap-2">
        <input id="forum-search-term" name="term" type="search" class="form-control flex-grow-1 w-auto" minlength="2" maxlength="255" required value="{{ $searchTerm }}" placeholder="{{ __('forum_search.placeholder') }}">
        <button type="submit" class="btn btn-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('app.search') }}</button>
    </div>
    @if($searchCategory)
        <a class="small mt-2 align-self-start" href="{{ route('board.search', $searchTerm === '' ? [] : ['term' => $searchTerm]) }}">{{ __('forum_search.all_forums') }}</a>
    @endif
</form>
