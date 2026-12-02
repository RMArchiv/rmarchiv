<dl class="rm-report-meta">
    <div><dt>{{ __('app.user') }}</dt><dd>@if($report->user)<a href="{{ url('users', $report->user_id) }}">{{ $report->user->name }}</a>@else #{{ $report->user_id }} @endif</dd></div>
    <div><dt>{{ __('app.date') }}</dt><dd>@if($report->created_at)<time datetime="{{ $report->created_at->toAtomString() }}">{{ $report->created_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>@else – @endif</dd></div>
    @if($report->closed_at || $report->user_closed)
        <div><dt>{{ __('app.reports.last_change_from') }}</dt><dd>@if($report->closed_at)<time datetime="{{ \Carbon\Carbon::parse($report->closed_at)->toAtomString() }}">{{ \Carbon\Carbon::parse($report->closed_at)->locale(app()->getLocale())->isoFormat('LLL') }}</time>@else – @endif</dd></div>
        <div><dt>{{ __('app.reports.last_change_by') }}</dt><dd>@if($report->user_closed)<a href="{{ url('users', $report->user_closed->id) }}">{{ $report->user_closed->name }}</a>@else – @endif</dd></div>
    @endif
</dl>
