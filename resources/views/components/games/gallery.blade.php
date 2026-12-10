@props(['game','screenshots','videoUrl'=>null,'maxScreenshotCount'=>16])
<div class="row">
                                <div class="col-md-12">
                                    <div class="card">
                                        <div class="card-body">
                                            <div id="screenshot-carousel-fade" class="carousel w-100 h-100 slide carousel-fade" data-game-gallery aria-label="{{ __('gallery.title') }}">
                                                @if(count($screenshots) > 0)
                                                <div class="carousel-content-container position-relative">
                                                    <div class="carousel-inner">
                                                        @foreach($screenshots as $screen)
                                                            @php($i = $screen->screenshot_id)
                                                            <div class="{{'carousel-item ' . ($loop->first ? 'active':'')}}">
                                                                <a class="d-block" data-gallery-trigger data-gallery-slot="{{ $i }}" href="{{ route('screenshot.show', [$game->id,$i,$i,'strict'=>1]) }}" aria-label="{{ __('design.gallery_image',['number'=>$i]) }} – {{ __('app.show_original_size') }}">
                                                                <img onerror="this.onerror=null; this.src='/assets/no_image.png'"  class="d-block w-100 rm-feature-preview" width="960" height="720" @if(!$loop->first) loading="lazy" @endif decoding="async" src='{{ route('screenshot.preview', [$game->id, $i, 960]) }}'
                                                                            alt="{{ __('design.gallery_image', ['number' => $i]) }}"/>
                                                                </a>
                                                            <div class="mt-2 d-flex gap-2 flex-wrap">
                                                                <x-common.iconbutton data-gallery-open data-gallery-slot="{{ $i }}" data-gallery-label="{{ __('design.gallery_image', ['number'=>$i]) }}" showtextfrom="lg" icon="fa fa-expand" :href="route('screenshot.show', [$game->id, $i, $i,'strict'=>1])">{{ trans('app.show_original_size') }}</x-common.iconbutton>
                                                                @if(Auth::check() && Auth::user()->hasPermission('create-game-screenshots') && !Auth::user()->isBanned())
                                                                    <x-common.iconbutton showtextfrom="lg" icon="fa fa-upload" :href="route('screenshot.create', [$game->id, $i])">{{ $i==1 ? trans('app.upload.replace.titlescreen') : trans('app.upload.replace.screenshot')}}</x-common.iconbutton>
                                                                @endif
                                                            </div>
                                                        </div>
                                                        @endforeach
                                                    @if($videoUrl)
                                                            <div class="carousel-item w-100 h-fit">
                                                                <x-common.external-embed provider="YouTube" :url="$videoUrl" />
                                                            </div>
                                                    @endif
                                                    </div>
                                                    @if(count($screenshots) > 1 || $videoUrl)
                                                        <button class="carousel-control-prev" style="max-height: 90%" type="button" data-bs-target="#screenshot-carousel-fade" data-bs-slide="prev">
                                                            <span style="text-shadow: 0px 0px 10px rgba(0, 0, 0, 1);" class="bg-black w-auto rounded-pill p-1  fa fa-arrow-left" aria-hidden="true"></span>
                                                            <span class="visually-hidden">{{ __('design.previous_image') }}</span>
                                                        </button>
                                                        <button class="carousel-control-next" style="max-height: 90%" type="button" data-bs-target="#screenshot-carousel-fade" data-bs-slide="next">
                                                            <span style="text-shadow: 0px 0px 10px rgba(0, 0, 0, 1);" class="bg-black w-auto rounded-pill p-1  fa fa-arrow-right" aria-hidden="true"></span>
                                                            <span class="visually-hidden">{{ __('design.next_image') }}</span>
                                                        </button>
                                                    @endif
                                                </div>
                                                @else
                                                <p class="text-muted text-center mb-2" data-gallery-empty>{{ __('gallery.empty') }}</p>
                                                <img class="d-block w-100 rm-feature-preview" width="960" height="720" decoding="async" src='/assets/no_image.png'
                                                    alt='{{ trans('app.titlescreen') }}' title='{{ trans('app.titlescreen') }}'/>
                                                    @if($videoUrl)
                                                        <x-common.external-embed provider="YouTube" :url="$videoUrl" />
                                                    @endif
                                                @endif
                                                <div class="rm-game-thumbnails">
                                                    @foreach($screenshots as $screen)
                                                            @php($i = $screen->screenshot_id)
                                                        <button type="button" data-bs-target="#screenshot-carousel-fade" data-bs-slide-to="{{ $loop->index }}"  class="rm-game-thumbnail carousel-control {{' ' . ($loop->first ? 'active':'')}} btn btn-link p-0" @if($loop->first) aria-current="true" @endif>
                                                            <img  onerror="this.onerror=null; this.src='/assets/no_image.png'" class="w-100 d-block rm-gallery-preview" width="240" height="180" loading="lazy" decoding="async" src='{{ route('screenshot.preview', [$game->id, $i, 240]) }}'
                                                                        alt="{{ __('design.gallery_image', ['number' => $i]) }}"/>
                                                        </button>
                                                    @endforeach
                                                    @if($videoUrl && count($screenshots) > 0)
                                                        <button type="button" aria-label="{{ trans('app.trailer') }}" data-bs-target="#screenshot-carousel-fade" data-bs-slide-to="{{count($screenshots)}}"  class="rm-game-thumbnail position-relative d-flex align-items-center justify-content-center btn btn-secondary">
                                                        <i class="fa fa-video fs-4"></i>
                                                        </button>
                                                    @endif

                                                    @if(Auth::check() && Auth::user()->hasPermission('create-game-screenshots') && !Auth::user()->isBanned())
                                                        @php($freeSlot = collect(range(1, $maxScreenshotCount))->diff($screenshots->pluck('screenshot_id'))->first() ?? 1)
                                                        <a href="{{ route('screenshot.create', [$game->id, $freeSlot]) }}" aria-label="{{ __('game_edit_ui.screenshots') }}" title="{{ __('game_edit_ui.screenshots') }}" class="rm-game-thumbnail d-flex align-items-center justify-content-center btn btn-secondary">
                                                            <i class="fa fa-images fs-4" aria-hidden="true"></i>
                                                        </a>
                                                    @endif

@if(Auth::check() && !$videoUrl)
                                                        @can('update', $game)
                                                        <a href="{{ route('games.edit', ['game' => $game->id]) }}#trailer" aria-label="{{ __('app.trailer') }}" class="rm-game-thumbnail position-relative d-flex align-items-center justify-content-center btn btn-secondary">
                                                        <i class="fa fa-video fs-4"></i>
                                                            <div class="w-100 h-100 position-absolute top-0">
                                                            <div style="width:12px; height:13px" class="me-1 end-0 bg-black fs-4 position-absolute">
                                                            </div>
                                                            <i style="font-size:15px !important" class="end-0 text-white fs-4 fa fa-square-plus position-absolute"></i>
                                                            </div>
                                                        </a>
                                                        @endcan
                                                    @endif
                                                </div>
                                                @if($screenshots->isNotEmpty())
                                                    <noscript>
                                                        <p class="mt-3">{{ __('gallery.original_links') }}</p>
                                                        <ul>
                                                            @foreach($screenshots as $screen)
                                                                <li><a href="{{ route('screenshot.show', [$game->id,$screen->screenshot_id,$screen->screenshot_id,'strict'=>1]) }}">{{ __('design.gallery_image',['number'=>$screen->screenshot_id]) }}</a></li>
                                                            @endforeach
                                                        </ul>
                                                    </noscript>
                                                    <dialog class="rm-gallery-dialog" data-gallery-dialog aria-labelledby="rm-gallery-title">
                                                        <header class="rm-gallery-toolbar">
                                                            <h2 class="h5 mb-0" id="rm-gallery-title">{{ __('gallery.title') }}</h2>
                                                            <button type="button" class="btn btn-secondary" data-gallery-close autofocus>{{ __('gallery.close') }}</button>
                                                        </header>
                                                        <div class="rm-gallery-stage" data-gallery-stage tabindex="0" aria-label="{{ __('gallery.image_area') }}">
                                                            <img data-gallery-original alt="" hidden>
                                                            <p data-gallery-loading role="status" hidden>{{ __('gallery.loading') }}</p>
                                                            <p data-gallery-error role="status" hidden>{{ __('gallery.unavailable') }}</p>
                                                        </div>
                                                        <footer class="rm-gallery-toolbar">
                                                            <button type="button" class="btn btn-secondary" data-gallery-prev>{{ __('design.previous_image') }}</button>
                                                            <span data-gallery-position aria-live="polite" class="small"></span>
                                                            <button type="button" class="btn btn-secondary" data-gallery-next>{{ __('design.next_image') }}</button>
                                                            <button type="button" class="btn btn-secondary" data-gallery-zoom aria-pressed="false">{{ __('gallery.original_pixels') }}</button>
                                                            <a class="btn btn-secondary" data-gallery-link>{{ __('gallery.open_original') }}</a>
                                                        </footer>
                                                    </dialog>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
