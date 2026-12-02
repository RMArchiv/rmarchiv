@extends('layouts.app')
@section('pagetitle', trans('app.add_resource'))
@section('content')
    @php
        // Validation redirects return to GET; restore only scalar submitted values.
        $types = ['gfx', 'sfx', 'scripts', 'tools'];
        $contentTypes = ['url', 'audio', 'video', 'image', 'archive'];
        $categories = [
            'gfx' => ['autotiles'=>'autotiles','backdrop'=>'backdrops','battle'=>'battle','battlecharset'=>'battlecharset','battleweapon'=>'battleweapon','charset'=>'charset','chipset'=>'chipset','faceset'=>'faceset','gameover'=>'gameovers','monster'=>'monster','panorama'=>'panorama','pictures'=>'pictures','title'=>'titles','transition'=>'transition','system'=>'system'],
            'sfx' => ['music'=>'music','sounds'=>'sounds'],
            'scripts' => ['rm2k'=>'rm2k','rm2k3'=>'rm2k3','rmxp'=>'rmxp','rmvx'=>'rmvx','rmmv'=>'rmmv'],
            'tools' => ['rtp'=>'rtp','audio'=>'audio','video'=>'video','gfx'=>'gfx','text'=>'text','misc'=>'misc'],
        ];
        $request = $request ?? null;
        $value = function ($key) use ($request) {
            $input = isset($request) ? $request->input($key) : old($key);
            return is_scalar($input) ? (string) $input : '';
        };
        $type = $value('type');
        $category = $value('cat');
        $contentType = $value('content_type');
        $step = isset($request) ? (int) $value('step') : max(1, min(4, (int) $value('step') - 1));
        if ($errors->has('type') || !in_array($type, $types, true)) $step = 1;
        elseif ($errors->has('cat') || $category === '') $step = min($step, 2);
        elseif ($errors->hasAny(['title','desc','msg','content_type']) || !in_array($contentType, $contentTypes, true)) $step = min($step, 3);
    @endphp
    <div id="content" class="container">
        <x-common.page-heading :title="__('app.add_resource')" :eyebrow="__('app.resources')" icon="fa-box-archive">
            <x-slot:actions>
                <a class="btn btn-outline-secondary" href="{{ route('resources') }}">{{ __('app.cancel') }}</a>
            </x-slot:actions>
        </x-common.page-heading>
        <x-common.form-errors />
        <form method="POST" action="{{ $step === 4 ? route('resources.store') : route('resources.create_steps') }}" class="rm-resource-wizard">
            @csrf
            <input type="hidden" name="step" value="{{ $step + 1 }}">
            @if($step > 1)<input type="hidden" name="type" value="{{ $type }}">@endif
            @if($step > 2)<input type="hidden" name="cat" value="{{ $category }}">@endif
            @if($step === 4)
                <input type="hidden" name="title" value="{{ $value('title') }}">
                <input type="hidden" name="desc" value="{{ $value('desc') }}">
                <input type="hidden" name="msg" value="{{ $value('desc') }}">
                <input type="hidden" name="content_type" value="{{ $contentType }}">
            @endif
            <div class="card rm-editorial-form">
                <div class="card-header">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="fw-semibold">{{ __('app.step') }} {{ $step }} / 4</span>
                        <span class="text-muted">
                            @if($step > 1){{ __('app.'.$type) }}@endif
                            @if($step > 2) / {{ isset($categories[$type][$category]) ? __('app.'.$categories[$type][$category]) : $category }}@endif
                        </span>
                    </div>
                    <x-common.progressbar :percent="$step * 25" :label="__('app.step').' '.$step.' / 4'" />
                </div>
                <div class="card-body">
                    @if($step === 1)
                        <x-common.select-field name="type" :label="__('app.type')" required>
                            <option disabled value="" @selected(!in_array($type, $types, true))>{{ __('app.choose_type') }}</option>
                            @foreach($types as $option)
                                <option value="{{ $option }}" @selected($type === $option)>{{ __('app.'.$option) }}</option>
                            @endforeach
                        </x-common.select-field>
                    @elseif($step === 2)
                        <x-common.select-field name="cat" :label="__('app.category')" required>
                            <option disabled value="" @selected(!isset($categories[$type][$category]))>{{ __('app.choose_category') }}</option>
                            @foreach($categories[$type] as $option => $label)
                                <option value="{{ $option }}" @selected($category === $option)>{{ __('app.'.$label) }}</option>
                            @endforeach
                        </x-common.select-field>
                    @elseif($step === 3)
                        <x-common.field name="title" :label="__('app.resource_title')" :value="$value('title')" required maxlength="255" />
                        <div class="rm-field">
                            <label for="desc" class="form-label">{{ __('app.description') }}</label>
                            <textarea name="desc" id="desc" rows="8" maxlength="4000" required
                                class="form-control @error('desc') is-invalid @enderror"
                                @error('desc') aria-invalid="true" aria-describedby="desc-error" @enderror>{{ $value('desc') }}</textarea>
                            @error('desc')<div class="invalid-feedback" id="desc-error">{{ $message }}</div>@enderror
                        </div>
                        <x-common.select-field name="content_type" :label="__('app.content_type')" required>
                            <option disabled value="" @selected(!in_array($contentType, $contentTypes, true))>{{ __('app.choose_content_type') }}</option>
                            @foreach($contentTypes as $option)
                                <option value="{{ $option }}" @selected($contentType === $option)>{{ __('app.'.$option) }}</option>
                            @endforeach
                        </x-common.select-field>
                    @elseif($contentType === 'url')
                        <x-common.field name="url" type="url" :label="__('app.url')" :value="$value('url')" required maxlength="1000" />
                    @else
                        <div role="group" aria-labelledby="rm-resource-upload-label">
                            <span id="rm-resource-upload-label" class="form-label">{{ __('app.upload_file') }}</span>
                            <div id="fine-uploader"></div>
                        </div>
                    @endif
                </div>
                <div class="card-footer rm-form-actions">
                    <button class="btn btn-primary" type="submit">{{ __($step === 4 ? 'app.submit' : 'app.next') }}</button>
                </div>
            </div>
        </form>
    </div>
    @if($step === 4 && $contentType !== 'url')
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
        var uploader = new qq.FineUploader({
            debug: false,
            autoUpload: true,
            element: document.getElementById('fine-uploader'),
            chunking: {
                enabled: false,
                concurrent: {
                    enabled: true
                },
                success: {
                    endpoint: "/resources/upload",
                }
            },
            resume: {
                enabled: true
            },
            request: {
                endpoint: "/resources/upload",
                customHeaders: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            },
            multiple: false,
            deleteFile: {
                enabled: true,
                endpoint: "/resources/upload",
            },
            retry: {
                enableAuto: true
            },
            text: {
                uploadButton: @json(__('resource_upload.choose'))
            },
            callbacks: {
                onComplete: function (id, fileName, responseJSON) {
                    if (responseJSON.success) {
                        var uuidNode = document.createElement("input")
                        var filenameNode = document.createElement("input")
                        var extNode = document.createElement("input")

                        uuidNode.setAttribute("type","hidden")
                        filenameNode.setAttribute("type","hidden")
                        extNode.setAttribute("type","hidden")
                        uuidNode.setAttribute("name","uuid")
                        filenameNode.setAttribute("name","filename")
                        extNode.setAttribute("name","ext")
                        uuidNode.setAttribute("value",responseJSON.uuid)
                        filenameNode.setAttribute("value",responseJSON.uploadName)
                        extNode.setAttribute("value",responseJSON.ext)

                        let uploader = document.querySelector("#fine-uploader");
                        uploader.querySelectorAll('input[name="uuid"], input[name="filename"], input[name="ext"]').forEach(node => node.remove());
                        uploader.append(uuidNode);
                        uploader.append(filenameNode);
                        uploader.append(extNode);
                    }
                }
            }
        });
        // FineUploader creates the native file input dynamically.
        document.querySelectorAll('#fine-uploader input[type=file]').forEach(input => {
            input.setAttribute('aria-label', @json(__('resource_upload.choose')));
        });
    </script>
    @endif
@endsection