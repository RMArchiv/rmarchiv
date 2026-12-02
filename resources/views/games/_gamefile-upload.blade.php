<div class="rm-field rm-gamefile-upload mt-3">
    <h3 class="h6">{{ $replacement ? __('gamefiles_ui.replacement') : __('app.upload_file') }}</h3>
    <p class="form-text" id="gamefile-upload-help">{{ $replacement ? __('gamefiles_ui.replacement_help') : __('gamefiles_ui.upload_help') }}</p>
    <div id="fine-uploader" aria-describedby="gamefile-upload-help"></div>
    <div id="fine-uploader-error" class="text-danger" role="alert">@error('uuid'){{ $message }}@enderror</div>
    <p id="gamefile-upload-status" role="status" class="form-text">{{ $replacement ? __('gamefiles_ui.keep_existing') : __('gamefiles_ui.waiting') }}</p>
    <button type="button" class="btn btn-sm btn-secondary" id="gamefile-upload-reset" hidden>{{ __('gamefiles_ui.reset_selection') }}</button>
    <noscript><p class="text-warning">{{ $replacement ? __('gamefiles_ui.javascript_required') : __('gamefiles_ui.javascript_create') }}</p></noscript>
</div>
<script type="text/template" id="qq-template">
        <div class="qq-uploader-selector qq-uploader qq-gallery" qq-drop-area-text="{{ __('resource_upload.drop') }}">
            <div class="qq-total-progress-bar-container-selector qq-total-progress-bar-container">
                <div role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"
                     class="qq-total-progress-bar-selector qq-progress-bar qq-total-progress-bar"></div>
            </div>
            <div class="qq-upload-drop-area-selector qq-upload-drop-area" qq-hide-dropzone>
                <span class="qq-upload-drop-area-text-selector"></span>
            </div>
            <div class="qq-upload-button-selector qq-upload-button">
                <div>{{ __('resource_upload.choose') }}</div>
            </div>
            <span class="qq-drop-processing-selector qq-drop-processing">
                    <span>{{ __('resource_upload.processing') }}</span>
                    <span class="qq-drop-processing-spinner-selector qq-drop-processing-spinner"></span>
                </span>
            <ul class="qq-upload-list-selector qq-upload-list" role="region" aria-live="polite"
                aria-relevant="additions removals">
                <li>
                    <span role="status" class="qq-upload-status-text-selector qq-upload-status-text"></span>
                    <div class="qq-progress-bar-container-selector qq-progress-bar-container">
                        <div role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"
                             class="qq-progress-bar-selector qq-progress-bar"></div>
                    </div>
                    <span class="qq-upload-spinner-selector qq-upload-spinner"></span>
                    <div class="qq-thumbnail-wrapper">
                        <img alt="" class="qq-thumbnail-selector" qq-max-size="120" qq-server-scale>
                    </div>
                    <button type="button" class="qq-upload-cancel-selector qq-upload-cancel" aria-label="{{ __('resource_upload.cancel') }}">×</button>
                    <button type="button" class="qq-upload-retry-selector qq-upload-retry">
                        <span class="qq-btn qq-retry-icon" aria-hidden="true"></span>
                        {{ __('resource_upload.retry') }}
                    </button>

                    <div class="qq-file-info">
                        <div class="qq-file-name">
                            <span class="qq-upload-file-selector qq-upload-file"></span>
                            <span class="qq-edit-filename-icon-selector qq-btn qq-edit-filename-icon"
                                  aria-label="{{ __('resource_upload.edit') }}"></span>
                        </div>
                        <input class="qq-edit-filename-selector qq-edit-filename" aria-label="{{ __('resource_upload.edit') }}" tabindex="0" type="text">
                        <span class="qq-upload-size-selector qq-upload-size"></span>
                        <button type="button" class="qq-btn qq-upload-delete-selector qq-upload-delete" aria-label="{{ __('resource_upload.delete') }}">
                            <span class="qq-btn qq-delete-icon" aria-hidden="true"></span>
                        </button>
                        <button type="button" class="qq-btn qq-upload-pause-selector qq-upload-pause" aria-label="{{ __('resource_upload.pause') }}">
                            <span class="qq-btn qq-pause-icon" aria-hidden="true"></span>
                        </button>
                        <button type="button" class="qq-btn qq-upload-continue-selector qq-upload-continue" aria-label="{{ __('resource_upload.resume') }}">
                            <span class="qq-btn qq-continue-icon" aria-hidden="true"></span>
                        </button>
                    </div>
                </li>
            </ul>

            <dialog class="qq-alert-dialog-selector">
                <div class="qq-dialog-message-selector"></div>
                <div class="qq-dialog-buttons">
                    <button type="button" class="qq-cancel-button-selector">{{ __('resource_upload.close') }}</button>
                </div>
            </dialog>

            <dialog class="qq-confirm-dialog-selector">
                <div class="qq-dialog-message-selector"></div>
                <div class="qq-dialog-buttons">
                    <button type="button" class="qq-cancel-button-selector">{{ __('resource_upload.no') }}</button>
                    <button type="button" class="qq-ok-button-selector">{{ __('resource_upload.yes') }}</button>
                </div>
            </dialog>

            <dialog class="qq-prompt-dialog-selector">
                <div class="qq-dialog-message-selector"></div>
                <input type="text">
                <div class="qq-dialog-buttons">
                    <button type="button" class="qq-cancel-button-selector">{{ __('resource_upload.cancel') }}</button>
                    <button type="button" class="qq-ok-button-selector">{{ __('resource_upload.ok') }}</button>
                </div>
            </dialog>
        </div>
    </script>

<script type="module">
    const root = document.getElementById('fine-uploader');
    const form = root.closest('form');
    const save = form.querySelector('[data-gamefile-save]');
    const status = document.getElementById('gamefile-upload-status');
    const error = document.getElementById('fine-uploader-error');
    const reset = document.getElementById('gamefile-upload-reset');
    const replacement = @json($replacement);
    const endpoint = @json(route('gamefiles.upload', $uploadGameId, false));
    let selected = null;
    let ready = false;
    const clearMetadata = () => {
        root.querySelectorAll('input[name="uuid"], input[name="filename"], input[name="ext"]').forEach(node => node.remove());
        ready = false;
    };
    const sync = () => { save.disabled = selected === null ? !replacement : !ready; };
    const empty = () => {
        selected = null;
        clearMetadata();
        error.textContent = '';
        status.textContent = replacement ? @json(__('gamefiles_ui.keep_existing')) : @json(__('gamefiles_ui.waiting'));
        reset.hidden = true;
        sync();
    };
    const pending = id => {
        selected = id;
        clearMetadata();
        error.textContent = '';
        status.textContent = @json(__('gamefiles_ui.uploading'));
        reset.hidden = false;
        sync();
    };
    const uploader = new qq.FineUploader({
        debug: false,
        autoUpload: true,
        element: root,
        request: { endpoint, customHeaders: {'X-CSRF-TOKEN': @json(csrf_token())} },
        chunking: {enabled: false},
        multiple: false,
        deleteFile: {enabled: false},
        retry: {enableAuto: true},
        text: {uploadButton: @json(__('resource_upload.choose'))},
        callbacks: {
            onSubmit: function(id) { pending(id); },
            onUpload: function(id) { if (id === selected) pending(id); },
            onCancel: function(id) { if (id === selected) empty(); },
            onError: function(id, name, reason, xhr) {
                if (id !== selected) return;
                clearMetadata();
                error.textContent = xhr?.status === 413 ? @json(__('app.413_error')) : @json(__('gamefiles_ui.failed'));
                status.textContent = '';
                sync();
            },
            onComplete: function(id, fileName, response) {
                if (id !== selected || !response.success || !response.uuid || !response.uploadName || !response.ext) return;
                clearMetadata();
                for (const [name,value] of Object.entries({uuid:response.uuid,filename:response.uploadName,ext:response.ext})) {
                    const field = document.createElement('input');
                    field.type = 'hidden';
                    field.name = name;
                    field.value = value;
                    root.append(field);
                }
                ready = true;
                error.textContent = '';
                status.textContent = @json(__('gamefiles_ui.ready'));
                sync();
            }
        }
    });
    const labelInputs = () => root.querySelectorAll('input[type=file]').forEach(input => input.setAttribute('aria-label', @json(__('resource_upload.choose'))));
    labelInputs();
    new MutationObserver(labelInputs).observe(root,{childList:true,subtree:true});
    reset.addEventListener('click', () => { uploader.reset(); empty(); });
    form.addEventListener('submit', event => { if (save.disabled) event.preventDefault(); });
    sync();
</script>
