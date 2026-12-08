<article class="card rm-gamefile-card" aria-labelledby="rm-gamefile-{{ $gf->id }}" data-archive-active="{{ $gf->id }}">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="text-muted small">#{{ $gf->id }} · {{ $gf->gamefiletype?->title ?? '–' }}</div>
            <h3 class="h5 mb-0" id="rm-gamefile-{{ $gf->id }}">{{ __('app.gamefile_version') }} {{ $gf->release_version }}</h3>
        </div>
        @if($gf->forbidden)<span class="rm-report-status text-warning">{{ __('app.download_deleted') }}</span>@endif
    </div>
    <div class="card-body">
        <dl class="rm-gamefile-meta">
            <div><dt>{{ __('app.release_date') }}</dt><dd>{{ sprintf('%04d-%02d-%02d', $gf->release_year, $gf->release_month, $gf->release_day) }}</dd></div>
            <div><dt>{{ __('app.language') }}</dt><dd>{{ $gf->language?->name ?? '–' }}</dd></div>
            <div><dt>{{ __('app.gamefiles_list.size') }}</dt><dd>{{ round($gf->filesize/1024/1024,2) }} MiB · {{ strtoupper($gf->extension) }}</dd></div>
            <div><dt>{{ __('app.downloads') }}</dt><dd>{{ $gf->downloadcount ?? 0 }}</dd></div>
            <div><dt>{{ __('app.gamefiles_list.uploader') }}</dt><dd>@if($gf->user)<a href="{{ action('UserController@show', $gf->user->id) }}">{{ $gf->user->name }}</a>@else – @endif</dd></div>
            <div><dt>{{ __('app.gamefiles_list.added') }}</dt><dd>@if($gf->created_at)<time datetime="{{ $gf->created_at->toAtomString() }}">{{ $gf->created_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>@else – @endif</dd></div>
        </dl>
        <x-games.checksum :checksum="$checksums[$gf->id] ?? null" :file-id="$gf->id" />
        @if($gf->notes)<h4 class="h6">{{ __('app.gamefiles_list.notes') }}</h4><p class="rm-gamefile-notes">{{ $gf->notes }}</p>@endif
        @if($gf->forbidden && $gf->reason)<p class="rm-gamefile-notes">{{ $gf->reason }}</p>@endif
    </div>
    <div class="card-footer rm-form-actions">
        @if($gf->forbidden)
            @can('moderate', $gf)
                <form method="POST" action="{{ route('gamefiles.restore', $gf->id) }}">@csrf<button type="submit" class="btn btn-secondary">{{ __('app.restore_gamefile') }}</button></form>
            @endcan
        @else
            @can('download', $gf)<a class="btn btn-primary" href="{{ route('gamefiles.download', [$gf->id,time()]) }}">{{ __('app.download') }}</a>@endcan
            @if($gf->player_index_exists)
                @can('play', $gf)<a class="btn btn-secondary" href="{{ route('player.run', $gf->id) }}">{{ __('app.play') }}</a>@endcan
            @endif
            @can('update', $gf)<a class="btn btn-secondary" href="{{ route('gamefiles.edit', [$game->id,$gf->id]) }}">{{ __('app.edit') }}</a>@endcan
        @endif
        @can('delete', $gf)
            <form method="POST" action="{{ route('gamefiles.delete', [$game->id,$gf->id]) }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ __('app.archive_withdraw_confirm') }}">
                @csrf<button type="submit" class="btn btn-outline-danger">{{ __('app.archive_withdraw') }}</button>
            </form>
        @endcan
    </div>
</article>
