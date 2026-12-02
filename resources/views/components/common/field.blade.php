@props(['name', 'label', 'id' => null, 'type' => 'text', 'value' => null, 'help' => null, 'restore' => true, 'errorKey' => null, 'error' => null])
@php
    $id = $id ?? $name;
    $key = $errorKey ?? $name;
    $message = $error ?? $errors->first($key);
    $described = array_filter([$attributes->get('aria-describedby'), $help ? $id.'-help' : null, $message ? $id.'-error' : null]);
    // Never echo a submitted password or challenge response.
    $fieldValue = $type === 'password' ? '' : ($restore ? old($name, $value) : $value);
    $fieldValue = is_scalar($fieldValue) ? $fieldValue : '';
@endphp
<div class="rm-field">
    <label class="form-label" for="{{ $id }}">{{ $label }}</label>
    @isset($before){{ $before }}@endisset
    <input {{ $attributes->except(['aria-describedby', 'aria-invalid', 'value'])->class(['form-control', 'is-invalid' => $message])->merge(['type' => $type, 'id' => $id, 'name' => $name]) }}
        @if($type !== 'password') value="{{ $fieldValue }}" @endif
        @if($message) aria-invalid="true" @endif
        @if($described) aria-describedby="{{ implode(' ', $described) }}" @endif>
    @if($help)<div id="{{ $id }}-help" class="form-text">{{ $help }}</div>@endif
    @if($message)<div id="{{ $id }}-error" class="invalid-feedback">{{ $message }}</div>@endif
</div>
