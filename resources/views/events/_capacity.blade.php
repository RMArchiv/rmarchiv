@php
    $count = (int) $event->users_registered_count;
    $slots = (int) $event->settings->slots;
@endphp
<div class="rm-event-capacity">
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <span>{{ __('events.participants') }}: <strong>{{ $count }}{{ $slots > 0 ? ' / '.$slots : '' }}</strong></span>
        <span>{{ $slots > 0 ? trans_choice('events.free_slots', max(0, $slots-$count), ['count'=>max(0, $slots-$count)]) : __('events.unlimited') }}</span>
    </div>
    @if($slots > 0)<progress value="{{ min($count, $slots) }}" max="{{ $slots }}" aria-label="{{ __('events.participants') }}"></progress>@endif
</div>
