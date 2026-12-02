<div class="rm-report-reason">{{ $report->reason }}</div>
@foreach(\App\Services\ContentAttachments::names($report->reason) as $filename)
    <a class="rm-report-attachment" href="{{ route('storage.content-attachment', $filename) }}"><i class="fa fa-image" aria-hidden="true"></i> {{ __('content_media.open_image') }} {{ $loop->iteration }}</a>
@endforeach
