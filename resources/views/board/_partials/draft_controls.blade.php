<fieldset hidden data-forum-draft="{{ $draftKey }}" class="border rounded p-2 my-3"
    data-draft-saved="{{ __('forum_draft.saved') }}"
    data-draft-restored="{{ __('forum_draft.restored') }}"
    data-draft-deleted="{{ __('forum_draft.deleted') }}"
    data-draft-cleared="{{ __('forum_draft.cleared') }}"
    data-draft-available="{{ __('forum_draft.available') }}"
    data-draft-not-empty="{{ __('forum_draft.not_empty') }}"
    data-draft-limit="{{ __('forum_draft.limit') }}"
    data-draft-unavailable="{{ __('forum_draft.unavailable') }}"
    data-draft-confirm="{{ __('forum_draft.confirm_clear') }}">
    <legend class="float-none w-auto px-1 fs-6">{{ __('forum_draft.title') }}</legend>
    <p class="small" id="forum-draft-help">{{ __('forum_draft.help') }}</p>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-secondary" aria-describedby="forum-draft-help" data-draft-save>{{ __('forum_draft.save') }}</button>
        <button type="button" class="btn btn-secondary" aria-describedby="forum-draft-help" data-draft-restore disabled>{{ __('forum_draft.restore') }}</button>
        <button type="button" class="btn btn-secondary" data-draft-delete disabled>{{ __('forum_draft.delete') }}</button>
    </div>
    <p class="small mb-0 mt-2" role="status" data-draft-status></p>
</fieldset>
