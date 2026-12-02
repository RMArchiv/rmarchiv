@props(['path', 'label'])
@php($active = request()->is(ltrim($path, '/')) || ($path === '/' && request()->path() === '/'))
<a href="{{ url($path) }}" {{ $attributes->class('rm-nav-link') }} @if($active) aria-current="page" @endif>{{ $label }}{{ $slot }}</a>
