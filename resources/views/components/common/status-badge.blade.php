@props(['state' => 'info', 'label' => null])
@php
    $icons = ['success' => 'fa-circle-check', 'error' => 'fa-circle-exclamation', 'warning' => 'fa-triangle-exclamation',
        'info' => 'fa-circle-info', 'disabled' => 'fa-ban', 'forbidden' => 'fa-lock'];
    $state = array_key_exists($state, $icons) ? $state : 'info';
@endphp
<span {{ $attributes->class('rm-status-badge') }} data-state="{{ $state }}"><i class="fa {{ $icons[$state] }}" aria-hidden="true"></i> {{ $label ?? __('design.'.$state) }}</span>
