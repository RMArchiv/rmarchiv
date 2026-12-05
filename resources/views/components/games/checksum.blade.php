@props(['checksum','fileId'])
@if($checksum && $checksum['sha256'])
    <div class="mt-2 mb-2" data-checksum-copy-panel data-copy-success="{{ __('checksum.copied') }}" data-copy-failure="{{ __('checksum.copy_failed') }}">
        <label class="form-label small mb-1" for="rm-checksum-{{ $fileId }}">SHA-256</label>
        <textarea id="rm-checksum-{{ $fileId }}" rows="2" readonly spellcheck="false" class="form-control font-monospace small text-break" data-share-url>{{ $checksum['sha256'] }}</textarea>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
            <span class="small text-muted">{{ __('checksum.checked_at') }}: <time datetime="{{ $checksum['checksum_checked_at'] }}">{{ \Illuminate\Support\Carbon::parse($checksum['checksum_checked_at'])->locale(app()->getLocale())->isoFormat('LLL') }}</time></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-share-copy hidden>{{ __('checksum.copy') }}</button>
        </div>
        <span class="small" role="status" data-share-status></span>
        <p class="small text-muted mb-0">{{ __('checksum.help') }}</p>
    </div>
@endif
