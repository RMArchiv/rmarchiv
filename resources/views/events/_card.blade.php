@php
    $start = \Carbon\Carbon::parse($event->start_date)->locale(app()->getLocale());
    $end = \Carbon\Carbon::parse($event->end_date)->locale(app()->getLocale());
    $status = $event->registrationStatus();
@endphp
<article class="card rm-event-card">
    <div class="card-body">
        <div class="rm-event-card-top">
            <time class="rm-event-date" datetime="{{ $start->toAtomString() }}"><strong>{{ $start->format('d') }}</strong><span>{{ $start->isoFormat('MMM YYYY') }}</span></time>
            <div class="rm-event-statuses">
                <span class="rm-event-status">{{ __('events.phase_'.$event->phase()) }}</span>
                <span class="rm-event-status" data-status="{{ $status }}">{{ __('events.registration_'.$status) }}</span>
                @if($event->viewer_registered)<span class="rm-event-status" data-status="open">{{ __('events.registered') }}</span>@endif
            </div>
        </div>
        <h3 class="h5 mt-3"><a href="{{ route('events.show', $event->id) }}">{{ $event->title }}</a></h3>
        <p class="rm-event-dates"><time datetime="{{ $start->toAtomString() }}">{{ $start->isoFormat('LLL') }}</time> – <time datetime="{{ $end->toAtomString() }}">{{ $end->isoFormat('LLL') }}</time></p>
        <p>{{ \App\Helpers\InlineBoxHelper::plainExcerpt($event->description, null, 200) }}</p>
        @if($event->settings)
            @include('events._capacity')
        @endif
    </div>
    <div class="card-footer rm-form-actions">
        <a class="btn btn-secondary" href="{{ route('events.show', $event->id) }}">{{ __('events.details') }}</a>
        @if($status === 'open' && !$event->viewer_registered)
            @can('register', $event)<a class="btn btn-primary" href="{{ route('events.register', $event->id) }}">{{ __('events.register') }}</a>@endcan
        @endif
    </div>
</article>
