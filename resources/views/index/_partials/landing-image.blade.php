@if(in_array($game->id, $previewGameIds, true))
    <img class="rm-landing-image" src="{{ route('screenshot.preview', [$game->id, 1, $size]) }}" width="{{ $size }}" height="{{ $size * 3 / 4 }}" @unless($eager ?? false) loading="lazy" @endunless decoding="async" alt="">
@else
    <span class="rm-landing-image rm-landing-placeholder" aria-hidden="true"><i class="fa fa-gamepad"></i></span>
@endif
