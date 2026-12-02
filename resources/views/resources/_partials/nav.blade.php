<nav class="rm-resource-nav" aria-label="{{ __('app.resources_overview') }}">
    @foreach(['' => 'app.resources_overview', 'gfx' => 'app.gfx', 'sfx' => 'app.sfx', 'scripts' => 'app.scripts', 'tools' => 'app.tools'] as $type => $label)
        @php($active = $type === '' ? request()->is('resources') : request()->is('resources/'.$type, 'resources/'.$type.'/*'))
        <a href="{{ url('/resources'.($type === '' ? '' : '/'.$type)) }}" @if($active) class="rm-resource-active" aria-current="{{ request()->is('resources'.($type === '' ? '' : '/'.$type)) ? 'page' : 'location' }}" @endif>{{ __($label) }}</a>
    @endforeach
</nav>
