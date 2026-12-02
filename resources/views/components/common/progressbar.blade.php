@props(['percent' => 0, 'hasText' => false, 'label' => null])
@php
    $value = min(100, max(0, is_numeric($percent) ? (float) $percent : 0));
    $width = number_format($value, 2, '.', '');
@endphp
<div class="progress" role="progressbar" aria-label="{{ $label ?? __('design.progress') }}"
     aria-valuenow="{{ $width }}" aria-valuemin="0" aria-valuemax="100">
    <div class="progress-bar border" style="width: {{ $width }}%;">
        @if($hasText){{ $width.'%' }}@endif
    </div>
</div>
