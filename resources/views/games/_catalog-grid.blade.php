<div class="col-12">
    <ul class="list-group mb-3">
        @include('_partials.tables.game_table_head')
    </ul>
    <div>{{ $games->links('vendor.pagination.bootstrap-4') }}</div>
    @if($games->isNotEmpty())
        <ul class="rm-catalog-grid list-unstyled" aria-label="{{ __('app.games') }}">
            @foreach($games as $game)
                @php
                    $file = $game->gamefiles->filter(fn ($file) => !$file->trashed() && (int) $file->forbidden === 0)
                        ->sortByDesc('id')->first();
                @endphp
                <li class="rm-catalog-tile card" data-catalog-game="{{ $game->id }}">
                    <a class="rm-catalog-tile-media" href="{{ route('games.show',$game->id) }}" aria-label="{{ $game->title }}">
                        @if($game->catalog_preview_slot)
                            <img src="{{ route('screenshot.preview',[$game->id,$game->catalog_preview_slot,240]) }}"
                                srcset="{{ route('screenshot.preview',[$game->id,$game->catalog_preview_slot,240]) }} 240w, {{ route('screenshot.preview',[$game->id,$game->catalog_preview_slot,480]) }} 480w"
                                sizes="(max-width: 575px) 90vw, (max-width: 991px) 45vw, 300px"
                                width="320" height="240" alt="" loading="lazy" decoding="async">
                        @else
                            <span class="rm-catalog-tile-placeholder" aria-hidden="true"><i class="fa fa-gamepad"></i></span>
                        @endif
                    </a>
                    <div class="card-body d-flex flex-column gap-2">
                        <h2 class="h5 mb-0"><a href="{{ route('games.show',$game->id) }}">{{ $game->title }}</a></h2>
                        @if($game->subtitle)<p class="small text-muted mb-0">{{ $game->subtitle }}</p>@endif
                        <div class="rm-catalog-meta">
                            @if($game->maker)<span>{{ $game->maker->title }}</span>@endif
                            @if($game->language)<span>{{ $game->language->name }}</span>@endif
                            @if($game->catalogReleaseDate())<span>{{ $game->catalogReleaseDate() }}</span>@endif
                        </div>
                        @if($game->catalogDevelopers->isNotEmpty())<div class="rm-catalog-meta"><x-util.devlinks :developers="$game->catalogDevelopers" /></div>@endif
                        <p class="small mb-0" data-catalog-file-state="{{ $file ? 'recorded' : 'missing' }}">
                            @if($file)
                                <i class="fa fa-file-archive" aria-hidden="true"></i> {{ __('catalog_ui.file_recorded') }}
                                @if($file->gamefiletype) · {{ $file->gamefiletype->title }}@endif
                                @if($file->release_version) · {{ __('app.gamefile_version') }} {{ $file->release_version }}@endif
                            @else
                                {{ __('catalog_ui.no_file_recorded') }}
                            @endif
                        </p>
                        <div class="rm-catalog-meta">
                            <span><i class="fa fa-thumbs-up" aria-hidden="true"></i> <span class="visually-hidden">{{ __('app.rate_up') }}</span>{{ $game->voteup ?? 0 }}</span>
                            <span><i class="fa fa-thumbs-down" aria-hidden="true"></i> <span class="visually-hidden">{{ __('app.rate_down') }}</span>{{ $game->votedown ?? 0 }}</span>
                        </div>
                        @if(isset($libraryMarkers))
                            @include('library._markers')
                        @endif
                        <div class="d-flex flex-wrap gap-2 mt-auto pt-2">
                            <a class="btn btn-primary" href="{{ route('games.show',$game->id) }}">{{ __('catalog_ui.details') }}</a>
                            @if($file)
                                <a class="btn btn-secondary" href="{{ route('games.show',$game->id) }}#game-downloads">{{ __('catalog_ui.versions') }}</a>
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @else
        <x-common.state state="empty" :title="__('app.search_nothing_found')" />
    @endif
    <div>{{ $games->links('vendor.pagination.bootstrap-4') }}</div>
</div>
