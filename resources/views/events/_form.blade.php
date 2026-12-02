@php
    $editing = isset($event);
    $settings = $editing ? $event->settings : null;
    $format = fn ($date, $pattern) => $date ? \Carbon\Carbon::parse($date)->format($pattern) : '';
@endphp
<x-common.form-errors />
<form class="rm-event-form" method="POST" action="{{ $editing ? route('events.update', $event->id) : route('events.store') }}">
    @csrf
    @if($editing) @method('PUT') @endif
    <section class="card rm-editorial-form mb-3" aria-labelledby="event-basics">
        <h2 class="card-header h5 mb-0" id="event-basics">{{ __('events.basics') }}</h2>
        <div class="card-body">
            <x-common.field name="title" :label="__('events.name')" :value="$event->title ?? ''" required maxlength="255" />
            <label class="form-label mt-3" for="desc">{{ __('app.description') }}</label>
            @include('_partials.markdown_editor', ['editorName'=>'desc','editorError'=>$errors->has('desc'),'edit_text'=>$event->description ?? '', 'uploadUrl'=>route('attachment.content', ['context'=>'event'], false)])
            @error('desc')<div class="text-danger" id="desc-error">{{ $message }}</div>@enderror
            <p class="form-text">{{ __('content_media.event_help') }}</p>
            <div class="row g-3">
                <div class="col-md-6"><x-common.field name="start" type="datetime-local" :label="__('events.start')" :value="$format($event->start_date ?? null, 'Y-m-d\TH:i')" required /></div>
                <div class="col-md-6"><x-common.field name="end" type="datetime-local" :label="__('events.end')" :value="$format($event->end_date ?? null, 'Y-m-d\TH:i')" required /></div>
            </div>
        </div>
    </section>
    <section class="card rm-editorial-form" aria-labelledby="event-settings">
        <h2 class="card-header h5 mb-0" id="event-settings">{{ __('events.registration_settings') }}</h2>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6"><x-common.field name="slots" type="number" :label="__('events.slots')" :value="$settings->slots ?? 0" :help="__('events.slots_help')" min="0" max="100000" step="1" required /></div>
                <div class="col-md-6"><x-common.field name="price" type="number" :label="__('events.price')" :value="$settings->reg_price ?? 0" :help="__('events.price_help')" min="0" max="100000" step="1" required /></div>
            </div>
            <input type="hidden" name="reg_allowed" value="0">
            <div class="form-check my-3"><input class="form-check-input" type="checkbox" name="reg_allowed" id="reg_allowed" value="1" @checked(in_array(old('reg_allowed', $settings->reg_allowed ?? 0), [1,'1','on'], true))><label class="form-check-label" for="reg_allowed">{{ __('events.allow_registration') }}</label></div>
            <div class="row g-3">
                <div class="col-md-6"><x-common.field name="reg_start" type="date" :label="__('events.reg_start')" :value="$format($settings->reg_start_date ?? null, 'Y-m-d')" required /></div>
                <div class="col-md-6"><x-common.field name="reg_end" type="date" :label="__('events.reg_end')" :value="$format($settings->reg_end_date ?? null, 'Y-m-d')" required /></div>
            </div>
        </div>
        <div class="card-footer rm-form-actions">
            <a class="btn btn-secondary" href="{{ $editing ? route('events.show', $event->id) : route('events') }}">{{ __('app.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ __('app.submit') }}</button>
        </div>
    </section>
</form>
