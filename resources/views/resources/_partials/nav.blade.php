<nav class="rm-resource-nav" aria-label="{{ __('app.resources_overview') }}">
    @foreach(['' => 'app.resources_overview', 'gfx' => 'app.gfx', 'sfx' => 'app.sfx', 'scripts' => 'app.scripts', 'tools' => 'app.tools'] as $type => $label)
        @php($active = $type === '' ? request()->is('resources') : request()->is('resources/'.$type, 'resources/'.$type.'/*'))
        <a href="{{ url('/resources'.($type === '' ? '' : '/'.$type)) }}" @if($active) class="rm-resource-active" aria-current="{{ request()->is('resources'.($type === '' ? '' : '/'.$type)) ? 'page' : 'location' }}" @endif>{{ __($label) }}</a>
    @endforeach
    @if(auth()->check() && !auth()->user()->isBanned() && app(\App\Services\ResourceFavorites::class)->enabledFor(auth()->user()))
        <a data-resource-favorites-nav href="{{ route('resource-favorites.index') }}">{{ __('resource_favorites.title') }}</a>
    @endif
    @if(auth()->check() && !auth()->user()->isBanned() && app(\App\Services\ResourceCollections::class)->enabledFor(auth()->user()))
        <a data-resource-collections-nav href="{{ route('resource-collections.index') }}">{{ __('resource_collections.title') }}</a>
    @endif
</nav>
