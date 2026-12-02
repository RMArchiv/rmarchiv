@php
    $action = str_replace('App\\Http\\Controllers\\', '', Route::currentRouteAction());
    $sortOptions = [
        'title' => 'app.title',
        'developer.name' => 'app.developer',
        'release_date' => 'app.release_date',
        'created_at' => 'app.created_at',
        'voteup' => 'app.rate_up',
        'votedown' => 'app.rate_down',
        'avg' => 'app.avg',
        'views' => 'app.popularity',
        'comments' => 'app.comments',
    ];
@endphp
<li class="list-group-item action">
    <span class="text-capitalize">{{ trans('app.sort.order_by') }}:</span>
    @foreach($sortOptions as $column => $label)
        @php
            $selected = $orderby === $column;
            $nextDirection = $selected && $direction === 'asc' ? 'desc' : 'asc';
            $params = isset($id) ? [$id, $column, $nextDirection] : [$column, $nextDirection];
            if (isset($term)) {
                $params[] = $term;
            }
            $sortUrl = match ($action) {
                'GameController@index' => route('games.index.sorted', [$column, $nextDirection]),
                'SearchController@index' => route('search.index.sorted', [$column, $nextDirection, $term ?? '']),
                'DeveloperController@show' => route('developer.show.sorted', [$id, $column, $nextDirection]),
                default => action($action, $params),
            };
        @endphp
        @unless($loop->first)<span> • </span>@endunless
        <a class="{{ $selected ? ($direction === 'asc' ? 'activated' : 'activated reverse') : '' }}"
           href="{{ $sortUrl . App\Helpers\MiscHelper::getQueryString() }}">
            @if($column === 'voteup' || $column === 'votedown')
                <img src="/assets/{{ $column === 'voteup' ? 'rate_up' : 'rate_down' }}.gif" alt="{{ trans($label) }}">
            @else
                {{ trans($label) }}
            @endif
        </a>
    @endforeach
</li>
