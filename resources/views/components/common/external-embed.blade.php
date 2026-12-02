@props(['provider', 'url'])
<div data-external-embed data-provider="{{ $provider }}" data-src="{{ $url }}" class="w-100">
    <div data-embed-placeholder class="p-3 text-center">
        <p>{{ __('external-embed.notice', ['provider' => $provider]) }}</p>
        <button type="button" class="btn btn-primary" data-embed-load>{{ __('external-embed.load', ['provider' => $provider]) }}</button>
        <noscript><p class="mt-2">{{ __('external-embed.javascript') }}</p></noscript>
    </div>
    <div data-embed-target></div>
    <button type="button" class="btn btn-secondary mt-2" data-embed-unload hidden>{{ __('external-embed.unload') }}</button>
</div>
