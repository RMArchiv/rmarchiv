@props(['state' => 'info', 'title' => null, 'announce' => false])
@php
    $icons = ['empty' => 'fa-inbox', 'loading' => 'fa-hourglass-half', 'error' => 'fa-circle-exclamation',
        'forbidden' => 'fa-lock', 'disabled' => 'fa-ban', 'success' => 'fa-circle-check', 'info' => 'fa-circle-info'];
    $state = array_key_exists($state, $icons) ? $state : 'info';
@endphp
<div {{ $attributes->class('rm-state') }} data-state="{{ $state }}" @if($announce) role="{{ $state === 'error' ? 'alert' : 'status' }}" @endif>
    <div class="rm-state-heading"><i class="fa {{ $icons[$state] }}" aria-hidden="true"></i><span>{{ $title ?? __('design.'.$state) }}</span></div>
    @if($slot->isNotEmpty())
        <div class="rm-state-body">{{ $slot }}</div>
    @endif
</div>
