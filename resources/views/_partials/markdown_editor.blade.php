@once
    @vite('resources/assets/js/ckeditorSetup.js')
@endonce
@csrf
<div class="mt-2 editor-container__editor">
    <textarea @if(!empty($editorError)) aria-invalid="true" aria-describedby="{{ ($editorName ?? 'msg').'-error' }}" @endif class="editor form-control" name="{{ $editorName ?? 'msg' }}" id="{{ $editorName ?? 'msg' }}" rows="6" data-rmarchiv-editor data-upload-url="{{ $uploadUrl ?? '/attachment/upload' }}" data-csrf-token="{{ csrf_token() }}">{{ ($restoreEditor ?? true) ? old($editorName ?? 'msg', $edit_text ?? '') : ($edit_text ?? '') }}</textarea>
</div>
