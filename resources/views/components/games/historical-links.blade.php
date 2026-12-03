@props(['links'])
<section id="game-links" class="card mt-4 rm-detail-section" aria-labelledby="rm-history-links-heading" tabindex="-1">
    <h2 class="card-header h5 mb-0" id="rm-history-links-heading">{{ __('game_share.links') }}</h2>
    <div class="card-body">
        <p class="small text-muted">{{ __('game_share.links_intro') }}</p>
        @if(!$links)
            <p class="text-muted mb-0" data-historical-empty>{{ __('game_share.empty') }}</p>
        @else
            <ul class="list-group list-group-flush">
                @foreach($links as $kind=>$link)
                    <li class="list-group-item px-0 text-break" data-historical-kind="{{ $kind }}">
                        <div class="fw-semibold">{{ __('game_share.'.$kind) }}</div>
                        @if($link)
                            <a class="d-inline-flex align-items-center rm-historical-link" data-historical-link href="{{ $link }}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">
                                <span>{{ parse_url($link, PHP_URL_HOST) }} · {{ __('game_share.open') }}</span>
                                <i class="fa fa-arrow-up-right-from-square ms-2" aria-hidden="true"></i>
                            </a>
                        @else
                            <p class="small text-muted mb-0" data-historical-invalid>{{ __('game_share.invalid') }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
