@once
    @vite('resources/assets/js/ckeditorSetup.js')
@endonce
@csrf
<div class="mt-2 editor-container__editor">
    <textarea class="editor form-control" name="{{ $editorName ?? 'msg' }}" id="{{ $editorName ?? 'msg' }}" rows="6" data-rmarchiv-editor data-upload-url="{{ $uploadUrl ?? '/attachment/upload' }}" data-csrf-token="{{ csrf_token() }}">{{ old($editorName ?? 'msg', $edit_text ?? '') }}</textarea>
</div>
