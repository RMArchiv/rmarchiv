@props(['game','overview'])
<section class="card rm-game-downloads" aria-labelledby="rm-release-heading">
    <h2 class="card-header h5 mb-0" id="rm-release-heading">{{ __('release_overview.versions') }}</h2>
    @if(!$overview['hasAvailable'])
        <p class="card-body mb-0 text-muted" data-release-empty>{{ __('release_overview.no_available') }}</p>
    @endif
    @if($overview['recommended'])
        <div class="px-3 pt-3 small text-muted" data-release-ranking>{{ __('release_overview.ranking') }}</div>
    @endif
    <ul class="list-group list-group-flush">
        @foreach($overview['rows'] as $row)
            @php($f = $row['file'])
            @php($recommended = $overview['recommended'] && $overview['recommended']['file']->id === $f->id)
            <li class="list-group-item rm-release-row" data-release-id="{{ $f->id }}" data-release-state="{{ $row['state'] }}" @if($recommended) data-release-recommended @endif>
                <div class="d-flex flex-wrap align-items-baseline gap-2">
                    <h3 class="h6 mb-0 text-break">{{ $f->gamefiletype?->title ?? __('release_overview.unknown_type') }} · {{ $f->release_version ?: __('release_overview.unknown_version') }}</h3>
                    @if($recommended)
                        <span class="rm-release-label"><i class="fa fa-star" aria-hidden="true"></i> {{ __('release_overview.recommended') }}</span>
                    @endif
                </div>
                <dl class="rm-release-meta small mb-2">
                    <div><dt>{{ __('app.release_date') }}</dt><dd>@if($row['date'])<time datetime="{{ $row['date'] }}">{{ $row['date'] }}</time>@else {{ __('release_overview.unknown') }} @endif</dd></div>
                    <div><dt>{{ __('app.language') }}</dt><dd>{{ $f->language?->name ?? __('release_overview.unknown') }}</dd></div>
                    <div><dt>{{ __('app.gamefiles_list.size') }}</dt><dd>{{ $f->filesize > 0 ? \App\Helpers\MiscHelper::getReadableBytes($f->filesize) : __('release_overview.unknown') }} · {{ strtoupper($f->extension ?? '') }}</dd></div>
                    <div><dt>{{ __('app.downloads') }}</dt><dd>{{ number_format((int) $f->downloadcount, 0, ',', ' ') }}</dd></div>
                </dl>
                <x-games.checksum :checksum="$row['checksum'] ?? null" :file-id="$f->id" />
                @if($row['state'] === 'available')
                    <a class="btn {{ $recommended ? 'btn-primary' : 'btn-secondary' }} down_l rm-game-download-link" data-release-download href="{{ route('gamefiles.download', [$f->id,time()]) }}" aria-label="{{ __('app.download') }}: {{ $f->gamefiletype?->title }} {{ $f->release_version }}"><i class="fa fa-download" aria-hidden="true"></i> {{ __('app.download') }}</a>
                @elseif($row['state'] === 'forbidden')
                    <x-common.status-badge state="forbidden" :label="__('release_overview.forbidden')" />
                    @if($f->reason)<p class="small mt-2 mb-0 text-break">{{ $f->reason }}</p>@endif
                @else
                    <p class="small text-muted mb-0">{{ __('release_overview.'.$row['state']) }}</p>
                @endif
            </li>
        @endforeach
    </ul>
    @if($overview['legacyPlayer'])
        <div class="card-body border-top">
            <h3 class="h6">{{ __('release_overview.browser_play') }}</h3>
            <p class="small text-muted">{{ __('release_overview.player_unverified') }}</p>
            @auth
                @can('play', $overview['legacyPlayer'])
                    <a class="btn btn-secondary" data-legacy-player href="{{ action('Player2kController@index', $overview['legacyPlayer']->id) }}"><i class="fa fa-gamepad" aria-hidden="true"></i> {{ __('release_overview.try_player') }}</a>
                @endcan
            @else
                <a class="btn btn-secondary" href="{{ route('login') }}" data-player-login>{{ __('release_overview.player_login') }}</a>
            @endauth
        </div>
    @elseif($overview['legacyPlayerUnavailable'])
        <div class="card-body border-top" data-player-unavailable>
            <h3 class="h6">{{ __('release_overview.browser_play') }}</h3>
            <p class="small text-muted mb-0">{{ __('release_overview.player_metadata_unavailable') }}</p>
        </div>
    @endif
    @can('update', $game)
        <div class="card-footer"><a href="{{ action('GameFileController@create', $game->id) }}">{{ __('app.gamefile_list_and_add') }}</a></div>
    @endcan
</section>
