@extends('layouts.app')
@section('pagetitle', __('app.reported_comments'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.reported_comments')" :eyebrow="__('navigation.administration')" :description="__('reports.moderation_intro')" icon="fa-flag" />
    <div class="rm-report-list">
        @forelse($reports as $report)
            <article class="card rm-report-card" aria-labelledby="report-{{ $report->id }}-title">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div><div class="text-muted small">{{ $report->reportTypeLabel() }} · #{{ $report->id }}</div><h2 class="h5 mb-0" id="report-{{ $report->id }}-title">{{ $report->reportedSubject() }}</h2></div>
                    <span class="rm-report-status" data-status="{{ $report->closed ? 'closed' : 'open' }}">{{ $report->closed ? __('reports.closed') : __('reports.open') }}</span>
                </div>
                <div class="card-body">
                    @include('reports._meta')
                    @if($report->reportedExcerpt())
                        <h3 class="h6">{{ __('app.original_post') }}</h3>
                        <p class="rm-report-reason text-muted">{{ $report->reportedExcerpt() }}</p>
                    @endif
                    <h3 class="h6">{{ __('reports.reason') }}</h3>
                    @include('reports._reason')
                    @if($report->reportedUrl())<p class="mt-2"><a href="{{ $report->reportedUrl() }}">{{ __('app.show_original') }}</a></p>@else<p class="text-muted">{{ __('app.not_available') }}</p>@endif
                    @php
                        $noteError = $errors->getBag('reportNote'.$report->id)->first('closed_remarks');
                        $noteValue = $noteError ? old('closed_remarks', $report->closed_remarks) : $report->closed_remarks;
                        $noteValue = is_scalar($noteValue) ? $noteValue : '';
                    @endphp
                    <form method="POST" action="{{ route('reports.comments.note', $report->id) }}" class="mt-3">
                        @csrf
                        <label class="form-label" for="report-note-{{ $report->id }}">{{ __('reports.note') }}</label>
                        <textarea class="form-control mb-2 @if($noteError) is-invalid @endif" id="report-note-{{ $report->id }}" name="closed_remarks" rows="3" maxlength="5000" @if($noteError) aria-invalid="true" aria-describedby="report-note-{{ $report->id }}-error" @endif>{{ $noteValue }}</textarea>
                        @if($noteError)<div class="invalid-feedback d-block" id="report-note-{{ $report->id }}-error">{{ $noteError }}</div>@endif
                        <button type="submit" class="btn btn-secondary">{{ __('reports.save_note') }}</button>
                    </form>
                </div>
                <div class="card-footer rm-form-actions">
                    <form method="POST" action="{{ route('reports.comments.status', $report->id) }}">
                        @csrf
                        <input type="hidden" name="closed" value="{{ $report->closed ? 0 : 1 }}">
                        <button type="submit" class="btn btn-primary">{{ $report->closed ? __('app.reopen') : __('app.close_report') }}</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="card card-body"><x-common.state state="empty" :title="__('reports.empty')" /></div>
        @endforelse
    </div>
    @if($reports->hasPages())<div class="mt-3">{{ $reports->links('vendor.pagination.bootstrap-4') }}</div>@endif
</div>
@endsection
