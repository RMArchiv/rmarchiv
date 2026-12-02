@props(['title' => null])
@if($errors->any())
    <x-common.state state="error" :title="$title ?? __('design.form_error')" :announce="true" class="mb-3">
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </x-common.state>
@endif
