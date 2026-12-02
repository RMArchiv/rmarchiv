@props(['href' => null, 'icon' => '', 'showtextfrom' => null])
@php
    $label = trim(strip_tags((string) $slot));
    $hasVariant = preg_match('/\bbtn-(?:primary|secondary|success|danger|warning|info|light|dark|link|outline-[a-z]+)\b/', $attributes->get('class', ''));
    $classes = ['p-2 btn d-flex flex-row align-items-center gap-2', 'btn-secondary' => !$hasVariant];
    $textClass = in_array($showtextfrom, ['sm', 'md', 'lg', 'xl', 'xxl'], true) ? 'd-none d-'.$showtextfrom.'-block' : '';
@endphp
@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes)->merge(['aria-label' => $label]) }}>
        <i class="w-auto {{ $icon }}" aria-hidden="true"></i>
        <span class="{{ $textClass }}">{{ $slot }}</span>
    </a>
@else
    <button {{ $attributes->class($classes)->merge(['type' => 'button', 'aria-label' => $label]) }}>
        <i class="w-auto {{ $icon }}" aria-hidden="true"></i>
        <span class="{{ $textClass }}">{{ $slot }}</span>
    </button>
@endif
