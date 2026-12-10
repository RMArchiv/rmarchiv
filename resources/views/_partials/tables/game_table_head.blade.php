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
    if ($action === 'SearchController@index') $sortOptions = ['relevance'=>'discovery_ui.relevance'] + $sortOptions;
@endphp
<li class="list-group-item rm-catalog-sorting action">
    <span class="text-capitalize">{{ trans('app.sort.order_by') }}:</span>
    @foreach($sortOptions as $column => $label)
        @php
            $selected = $orderby === $column;
            $nextDirection = $column !== 'relevance' && $selected && $direction === 'asc' ? 'desc' : 'asc';
            $params = isset($id) ? [$id, $column, $nextDirection] : [$column, $nextDirection];
            if (isset($term)) {
                $params[] = $term;
            }
            $sortUrl = match ($action) {
                'GameController@index' => route('games.index.sorted', [$column, $nextDirection]),
                'SearchController@index' => \App\Support\GameSearch::resultUrl($term ?? '', $column, $nextDirection),
                'DeveloperController@show' => route('developer.show.sorted', [$id, $column, $nextDirection]),
                default => action($action, $params),
            };
        @endphp
        <a @if($selected) aria-current="true" @endif class="{{ $selected ? ($direction === 'asc' ? 'activated' : 'activated reverse') : '' }}"
           href="{{ $sortUrl . ($action === 'GameController@index' ? ($filters ? '?'.http_build_query($filters) : '') : ($action === 'SearchController@index' ? '' : App\Helpers\MiscHelper::getQueryString())) }}">
            @if($column === 'voteup' || $column === 'votedown')
                <i class="fa {{ $column === 'voteup' ? 'fa-thumbs-up' : 'fa-thumbs-down' }}" aria-hidden="true"></i> {{ __($label) }}
            @else
                {{ trans($label) }}
            @endif
            @if($selected)<i class="fa {{ $direction === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down' }}" aria-hidden="true"></i><span class="visually-hidden">{{ __('design.sort_'.$direction) }}</span>@endif
        </a>
    @endforeach
</li>
