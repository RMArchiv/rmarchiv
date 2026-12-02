<div class="card rm-editorial-form">
    <div class="card-body">
        <x-common.field name="cat" :label="__('app.faq_category')" :value="$faqEntry->cat" required maxlength="255" autocomplete="off" />
        <x-common.field name="title" :label="__('app.faq_question')" :value="$faqEntry->title" required maxlength="255" />
        <div class="rm-field">
            <label class="form-label" for="msg">{{ __('faq.answer') }}</label>
            @include('_partials.markdown_editor', ['edit_text' => $faqEntry->desc_md, 'editorError' => $errors->first('msg')])
            @error('msg')<div class="invalid-feedback d-block" id="msg-error">{{ $message }}</div>@enderror
        </div>
    </div>
    <div class="card-footer rm-form-actions">
        <a href="{{ url('faq') }}" class="btn btn-secondary">{{ __('app.cancel') }}</a>
        <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
    </div>
</div>
