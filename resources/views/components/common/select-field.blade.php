@props(['name', 'label', 'id' => null, 'error' => null])
@php
    $id = $id ?? $name;
    $message = $error ?? $errors->first($name);
    $described = array_filter([$attributes->get('aria-describedby'), $message ? $id.'-error' : null]);
@endphp
<div class="rm-field">
    <label class="form-label" for="{{ $id }}">{{ $label }}</label>
    <select {{ $attributes->except(['aria-describedby','aria-invalid','value'])->class(['form-select','is-invalid' => $message])->merge(['id' => $id, 'name' => $name]) }}
        @if($message) aria-invalid="true" @endif
        @if($described) aria-describedby="{{ implode(' ', $described) }}" @endif>
        {{ $slot }}
    </select>
    @if($message)<div class="invalid-feedback" id="{{ $id }}-error">{{ $message }}</div>@endif
</div>
