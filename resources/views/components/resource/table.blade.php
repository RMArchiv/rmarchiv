<div class="rm-resource-table" id="content">
    @isset($type)
        <x-common.page-heading :title="$title" :eyebrow="__('home.archive')" icon="fa-folder-open" />
        @include('resources.'. $type .'._partials.nav')
    @endisset
    @php
        $parameters = request()->query->all();
        $filters = request()->attributes->get('resource_listing_filters', ['content_type' => '', 'contributor' => '']);
        $sorts = array_keys(\App\Http\Controllers\ResourceController::LIST_SORTS);
        $currentSort = is_string($parameters['sort'] ?? null) && in_array($parameters['sort'], $sorts, true) ? $parameters['sort'] : 'created_at';
        $currentDirection = is_string($parameters['direction'] ?? null) && strtolower($parameters['direction']) === 'asc' ? 'asc' : 'desc';
        $layout = ($parameters['view'] ?? null) === 'grid' ? 'grid' : 'list';
        $sortLink = fn (string $column) => request()->fullUrlWithQuery([
            'sort' => $column, 'direction' => $currentSort === $column && $currentDirection === 'asc' ? 'desc' : 'asc', 'page' => 1,
        ]);
    @endphp
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <nav class="d-flex flex-wrap gap-2" aria-label="{{ __('resource_ui.layout') }}">
            @foreach(['list', 'grid'] as $mode)
                <a class="btn {{ $layout === $mode ? 'btn-primary' : 'btn-secondary' }}" href="{{ request()->fullUrlWithQuery(['view' => $mode]) }}" data-resource-view="{{ $mode }}" @if($layout === $mode) aria-current="true" @endif>{{ __('resource_ui.'.$mode) }}</a>
            @endforeach
        </nav>
        <form method="get" action="{{ url()->current() }}" class="d-flex flex-wrap align-items-end gap-2">
            <input type="hidden" name="view" value="{{ $layout }}">
            <div>
                <label for="resource-sort">{{ __('resource_ui.sort') }}</label>
                <select id="resource-sort" name="sort" class="form-select">
                    @foreach($sorts as $column)
                        <option value="{{ $column }}" @selected($currentSort === $column)>{{ __('resource_ui.'.$column) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="resource-direction">{{ __('resource_ui.direction') }}</label>
                <select id="resource-direction" name="direction" class="form-select">
                    <option value="asc" @selected($currentDirection === 'asc')>{{ __('resource_ui.asc') }}</option>
                    <option value="desc" @selected($currentDirection === 'desc')>{{ __('resource_ui.desc') }}</option>
                </select>
            </div>
            <div>
                <label for="resource-content-type">{{ __('resource_ui.content_type') }}</label>
                <select id="resource-content-type" name="content_type" class="form-select">
                    <option value="">{{ __('resource_ui.all_content_types') }}</option>
                    @foreach(\App\Http\Controllers\ResourceController::CONTENT_TYPES as $kind)
                        <option value="{{ $kind }}" @selected($filters['content_type'] === $kind)>{{ __('resource_ui.kind_'.$kind) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="resource-contributor">{{ __('resource_ui.author') }}</label>
                <input id="resource-contributor" name="contributor" type="search" class="form-control" maxlength="255" value="{{ $filters['contributor'] }}" aria-describedby="resource-contributor-help">
            </div>
            @if(\App\Services\ResourceMetadataProjection::enabled())
                @php
                    $metadataFilters = request()->attributes->get('resource_metadata_filters');
                @endphp
                <div>
                    <label for="resource-metadata-maker">{{ __('resource_ui.maker') }}</label>
                    <select id="resource-metadata-maker" name="metadata_maker" class="form-select">
                        <option value="">{{ __('resource_ui.all_makers') }}</option>
                        @foreach(request()->attributes->get('resource_metadata_makers', []) as $maker)
                            <option value="{{ $maker->id }}" @selected($metadataFilters['metadata_maker'] === (string)$maker->id)>{{ $maker->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="resource-metadata-license">{{ __('resource_ui.license_exact') }}</label>
                    <input id="resource-metadata-license" name="metadata_license" type="search" class="form-control" maxlength="255" value="{{ $metadataFilters['metadata_license'] }}">
                </div>
                <div>
                    <label for="resource-metadata-creator">{{ __('resource_ui.creator') }}</label>
                    <input id="resource-metadata-creator" name="metadata_creator" type="search" class="form-control" maxlength="255" value="{{ $metadataFilters['metadata_creator'] }}">
                </div>
                <div class="form-check">
                    <input id="resource-metadata-unknown" type="checkbox" class="form-check-input" name="metadata_unknown_license" value="1" @checked($metadataFilters['metadata_unknown_license'] === '1')>
                    <label class="form-check-label" for="resource-metadata-unknown">{{ __('resource_ui.unknown_license_only') }}</label>
                </div>
                <small class="text-muted w-100">{{ __('resource_ui.metadata_filter_help') }}</small>
            @endif
            <button type="submit" class="btn btn-secondary">{{ __('resource_ui.apply') }}</button>
            <a class="btn btn-secondary" data-resource-reset href="{{ url()->current() . '?' . http_build_query(['view' => $layout, 'sort' => $currentSort, 'direction' => $currentDirection], '', '&', PHP_QUERY_RFC3986) }}">{{ __('resource_ui.reset_filters') }}</a>
            <small id="resource-contributor-help" class="text-muted w-100">{{ __('resource_ui.contributor_help') }}</small>
        </form>
        <span class="text-muted" data-resource-total="{{ $resources->total() }}">{{ __('resource_ui.total', ['count' => $resources->total()]) }}</span>
    </div>
    <div data-resource-layout="{{ $layout }}">
        @if($resources->isEmpty())
            <x-common.state state="empty" :title="__('app.search_nothing_found')" />
        @elseif($layout === 'grid')
            <ul class="rm-catalog-grid list-unstyled" aria-label="{{ $title }}">
                @foreach($resources as $res)
                    @php
                        $avg = ($res->voteup - $res->votedown) / max(1, $res->voteup + $res->votedown);
                        $perc = \App\Helpers\MiscHelper::getPopularity($res->commentcount, $commentsmax);
                    @endphp
                    <li class="rm-catalog-tile card" data-resource-id="{{ $res->resid }}">
                        <div class="card-body d-flex flex-column gap-2">
                            <div class="rm-catalog-meta"><span>{{ $res->restype }}</span><span>{{ $res->rescat }}</span><span>{{ $res->contenttype }}</span></div>
                            <h2 class="h5 mb-0"><a href="{{ route('resources.show', [$res->restype, $res->rescat, $res->resid]) }}">{{ $res->restitle }}</a></h2>
                            <p class="mb-0">{{ __('resource_ui.author') }}: {{ $res->username ?? __('info_ui.unknown_user') }}</p>
                            <p class="small mb-0" data-resource-license="{{ $res->resourceMetadata['license'] === null ? 'unknown' : 'recorded' }}">{{ __('resource_ui.license') }}: {{ $res->resourceMetadata['license'] ?? __('resource_ui.metadata_unknown') }}</p>
                            <p class="small mb-0">{{ __('resource_ui.created_at') }}: <time datetime="{{ $res->rescreatedat }}">{{ \Carbon\Carbon::parse($res->rescreatedat)->diffForHumans() }}</time></p>
                            <div class="rm-catalog-meta">
                                <span>{{ __('resource_ui.upvotes') }}: {{ $res->voteup }}</span>
                                <span>{{ __('resource_ui.downvotes') }}: {{ $res->votedown }}</span>
                                <span>{{ __('resource_ui.rating') }}: {{ number_format($avg, 2) }}</span>
                                <span>{{ __('resource_ui.popularity') }}: {{ number_format($perc, 2) }}%</span>
                                <span>{{ __('resource_ui.comments') }}: {{ $res->commentcount }}</span>
                            </div>
                            <a class="btn btn-primary mt-auto" href="{{ route('resources.show', [$res->restype, $res->rescat, $res->resid]) }}">{{ __('catalog_ui.details') }}</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <div class="card">
                <div class="table-responsive rm-scroll-table" tabindex="0" role="region" aria-label="{{ $title }}">
                    <table id="rmarchiv_prodlist" class="boxtable pagedtable table table-striped">
                        <thead>
                            <tr class="sortable">
                                @foreach($sorts as $column)
                                    <th scope="col" @if($currentSort === $column) aria-sort="{{ $currentDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                        <a href="{{ $sortLink($column) }}">{{ __('resource_ui.'.$column) }}@if($currentSort === $column) <span aria-hidden="true">{{ $currentDirection === 'asc' ? '↑' : '↓' }}</span>@endif</a>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($resources as $res)
                                @php
                                    $avg = ($res->voteup - $res->votedown) / max(1, $res->voteup + $res->votedown);
                                    $perc = \App\Helpers\MiscHelper::getPopularity($res->commentcount, $commentsmax);
                                @endphp
                                <tr data-resource-id="{{ $res->resid }}">
                                    <td>{{ $res->restype }}</td>
                                    <td>{{ $res->rescat }}</td>
                                    <td>{{ $res->username ?? __('info_ui.unknown_user') }}</td>
                                    <td class="date"><time datetime="{{ $res->rescreatedat }}" title="{{ $res->rescreatedat }}">{{ \Carbon\Carbon::parse($res->rescreatedat)->diffForHumans() }}</time></td>
                                    <td><a href="{{ route('resources.show', [$res->restype, $res->rescat, $res->resid]) }}">{{ $res->restitle }}</a><div class="small text-muted" data-resource-license="{{ $res->resourceMetadata['license'] === null ? 'unknown' : 'recorded' }}">{{ __('resource_ui.license') }}: {{ $res->resourceMetadata['license'] ?? __('resource_ui.metadata_unknown') }}</div></td>
                                    <td>{{ $res->contenttype }}</td>
                                    <td class="votes">{{ $res->voteup }}</td>
                                    <td class="votes">{{ $res->votedown }}</td>
                                    <td class="votes">{{ number_format($avg, 2) }} <img src="/assets/rate_{{ $avg > 0 ? 'up' : ($avg < 0 ? 'down' : 'neut') }}.gif" alt="" /></td>
                                    <td><div class="innerbar_solo" style="width: {{ $perc }}%" title="{{ number_format($perc, 2) }}%"><span>{{ $perc }}</span></div></td>
                                    <td>{{ $res->commentcount }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
        <div class="mt-3">{{ $resources->links('vendor.pagination.bootstrap-4') }}</div>
    </div>
</div>
