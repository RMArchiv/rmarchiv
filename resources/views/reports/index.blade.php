@extends('layouts.app')
@section('pagetitle', __('reports.title'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('reports.title')" :eyebrow="__('home.community_kicker')" :description="__('reports.overview_intro')" icon="fa-flag" />
    <div class="rm-report-list">
        @forelse($reports as $report)
            <article class="card rm-report-card" aria-labelledby="report-{{ $report->id }}-title">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div><div class="text-muted small">{{ $report->reportTypeLabel() }} · #{{ $report->id }}</div><h2 class="h5 mb-0" id="report-{{ $report->id }}-title">{{ $report->reportedSubject() }}</h2></div>
                    <span class="rm-report-status" data-status="{{ $report->closed ? 'closed' : 'open' }}">{{ $report->closed ? __('reports.closed') : __('reports.open') }}</span>
                </div>
                <div class="card-body">
                    @include('reports._meta')
                    <h3 class="h6">{{ __('reports.reason') }}</h3>
                    @include('reports._reason')
                    @if($report->content_type === 'game')
                        @can('moderate', $report)
                            @include('reports._note-form', ['noteAction' => action('ReportController@remark_ticket', $report->id), 'noteLabel' => __('reports.internal_note')])
                        @endcan
                    @elseif($report->closed_remarks)
                        <h3 class="h6 mt-3">{{ __('app.reports.note') }}</h3>
                        <p class="rm-report-reason mb-0">{{ $report->closed_remarks }}</p>
                    @endif
                </div>
                @if($report->content_type === 'game' && Gate::allows('moderate', $report))
                    <div class="card-footer rm-form-actions">
                        <form method="POST" action="{{ $report->closed ? action('ReportController@open_ticket', $report->id) : action('ReportController@close_ticket', $report->id) }}">
                            @csrf
                            <button type="submit" class="btn btn-secondary">{{ $report->closed ? __('app.reopen_report') : __('app.close') }}</button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <div class="card card-body"><x-common.state state="empty" :title="__('app.reports.user_empty_reports')" /></div>
        @endforelse
    </div>
    @if($reports instanceof \Illuminate\Pagination\LengthAwarePaginator && $reports->hasPages())
        <div class="mt-3">{{ $reports->links('vendor.pagination.bootstrap-4') }}</div>
    @endif
</div>
@endsection
