@php
    $selected = static function ($name, $fallback = null) {
        $value = old($name, $fallback);
        return is_scalar($value) ? (string)$value : '';
    };
    $notes = old('notes', $file?->notes);
@endphp
<div class="row g-3">
    <div class="col-md-6">
        <x-common.select-field name="filetype" :label="__('app.release_type.title').' *'" required>
            <option value="">{{ __('app.choose_release_type') }}</option>
            @foreach($filetypes as $type)
                <option value="{{ $type->id }}" @selected($selected('filetype',$file?->release_type) === (string)$type->id)>{{ $type->title }}</option>
            @endforeach
        </x-common.select-field>
    </div>
    <div class="col-md-6"><x-common.field name="version" :label="__('app.gamefile_version').' *'" :value="$file?->release_version" required maxlength="255" /></div>
</div>
<fieldset class="mt-3">
    <legend class="h6">{{ __('app.release_date') }} *</legend>
    <div class="row g-3">
        @foreach(['day'=>range(1,31),'month'=>range(1,12),'year'=>range(1900,2100)] as $part=>$options)
            <div class="col-sm-4">
                <x-common.select-field :name="'releasedate_'.$part" :label="__('app.release_date_'.$part)" required>
                    <option value="">{{ __('app.release_date_'.$part) }}</option>
                    @foreach($options as $option)
                        <option value="{{ $option }}" @selected($selected('releasedate_'.$part,$file?->{'release_'.$part}) === (string)$option)>{{ $part === 'month' ? __('app.month.'.$option) : $option }}</option>
                    @endforeach
                </x-common.select-field>
            </div>
        @endforeach
    </div>
</fieldset>
<x-common.select-field name="language" :label="__('app.language')">
    <option value="0">{{ __('app.choose_language') }}</option>
    @foreach($languages as $lang)
        <option value="{{ $lang->id }}" @selected($selected('language',$file?->language_id) === (string)$lang->id)>{{ $lang->name }}</option>
    @endforeach
</x-common.select-field>
<div class="rm-field">
    <label class="form-label" for="notes">{{ __('app.gamefiles_list.notes') }}</label>
    <textarea class="form-control @error('notes') is-invalid @enderror" name="notes" id="notes" rows="4" maxlength="5000" @error('notes') aria-invalid="true" aria-describedby="notes-error" @enderror>{{ is_scalar($notes) ? $notes : '' }}</textarea>
    @error('notes')<div class="invalid-feedback" id="notes-error">{{ $message }}</div>@enderror
</div>
