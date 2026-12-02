<dl class="rm-event-facts">
    @foreach(['start'=>$event->start_date, 'end'=>$event->end_date, 'reg_start'=>$event->settings->reg_start_date, 'reg_end'=>$event->settings->reg_end_date] as $key=>$date)
        <div><dt>{{ __('events.'.$key) }}</dt><dd>@if($date)<time datetime="{{ \Carbon\Carbon::parse($date)->toAtomString() }}">{{ \Carbon\Carbon::parse($date)->locale(app()->getLocale())->isoFormat(str_starts_with($key, 'reg_') ? 'LL' : 'LLL') }}</time>@else – @endif</dd></div>
    @endforeach
    <div><dt>{{ __('events.price') }}</dt><dd>{{ (float)$event->settings->reg_price === 0.0 ? __('events.free') : number_format((float)$event->settings->reg_price, 0, ',', ' ').' €' }}</dd></div>
</dl>
