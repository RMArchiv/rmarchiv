@php
    $noteError = $errors->getBag('reportNote'.$report->id)->first('closed_remarks');
    $noteValue = $noteError ? old('closed_remarks', $report->closed_remarks) : $report->closed_remarks;
    $noteValue = is_scalar($noteValue) ? $noteValue : '';
@endphp
<form method="POST" action="{{ $noteAction }}" class="mt-3">
    @csrf
    <label class="form-label" for="report-note-{{ $report->id }}">{{ $noteLabel }}</label>
    <textarea class="form-control mb-2 @if($noteError) is-invalid @endif" id="report-note-{{ $report->id }}" name="closed_remarks" rows="3" maxlength="5000" @if($noteError) aria-invalid="true" aria-describedby="report-note-{{ $report->id }}-error" @endif>{{ $noteValue }}</textarea>
    @if($noteError)<div class="invalid-feedback d-block" id="report-note-{{ $report->id }}-error">{{ $noteError }}</div>@endif
    <button type="submit" class="btn btn-secondary">{{ __('reports.save_note') }}</button>
</form>
