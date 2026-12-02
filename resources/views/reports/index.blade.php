@extends('layouts.app')
@section('pagetitle', 'benutzer reports')
@section('content')
    <div id="content">
        @if(count($reports) > 0)
            <div id="prodpagecontainer">
                <h2>benutzer reports</h2>
                <table id="rmarchivbox_newslist" class="boxtable pagedtable">
                    <thead>
                    <tr class="sortable">
                        <th>{{ trans('app.user') }}</th>
                        <th>{{ trans('app.date') }}</th>
                        <th>{{ trans('app.reports.reported_game') }}</th>
                        <th>{{ trans('app.reports.user_reason') }}</th>
                        <th>{{ trans('app.reports.state') }}</th>
                        <th>{{ trans('app.reports.note') }}</th>
                        <th>{{ trans('app.reports.last_change_from') }}</th>
                        <th>{{ trans('app.reports.last_change_by') }}</th>
                        <th>{{ trans('app.reports.actions') }}</th>
                    </tr>
                    </thead>
                    @foreach($reports as $r)
                        <tr>
                            <td>
                                <a href="{{ url('/user', $r->user_id) }}" class="usera" title="{{ ($r->user?->name ?? '#'.$r->user_id) }}">
                                    <img src="//{{ config('app.avatar_path') }}?gender=male&amp;id={{ $r->user_id }}" alt="{{ ($r->user?->name ?? '#'.$r->user_id) }}" class="avatar">
                                </a> <a href="{{ url('/user', $r->user_id) }}" class="user">{{ ($r->user?->name ?? '#'.$r->user_id) }}</a>
                            </td>
                            <td><time datetime='{{ $r->created_at }}' title='{{ $r->created_at }}'>{{ \Carbon\Carbon::parse($r->created_at)->diffForHumans() }}</time></td>
                            <td>{{ $r->reportedSubject() }}</td>
                            <td>
                                {{ $r->reason }}
                                @foreach(\App\Services\ContentAttachments::names($r->reason) as $filename)
                                    <div><a href="{{ route('storage.content-attachment', $filename) }}">{{ __('content_media.open_image') }} {{ $loop->iteration }}</a></div>
                                @endforeach
                            </td>
                            <td>{{ $r->closed }}</td>
                            <td>{{ $r->closed_remarks }}</td>
                            <td><time datetime='{{ $r->closed_at }}' title='{{ $r->closed_at }}'>{{ \Carbon\Carbon::parse($r->closed_at)->diffForHumans() }}</time></td>
                            <td>
                                @if($r->closed == 1 && $r->user_closed)
                                    <a href="{{ url('/user', $r->user_closed->id) }}" class="usera" title="{{ $r->user_closed->name }}">
                                        <img src="//{{ config('app.avatar_path') }}?gender=male&amp;id={{ $r->user_closed->id }}" alt="{{ $r->user_closed->name }}" class="avatar">
                                    </a> <a href="{{ url('/user', $r->user_closed->id) }}" class="user">{{ $r->user_closed->name }}</a>
                                @endif
                            </td>
                            <td>
                                @if($r->content_type === 'game' && \Illuminate\Support\Facades\Gate::allows('moderate', $r))
                                    @if($r->closed == 1)
                                        <form method="POST" action="{{ action('ReportController@open_ticket', $r->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-secondary">{{ trans('app.reopen_report') }}</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ action('ReportController@close_ticket', $r->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-secondary">{{ trans('app.close') }}</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>

        @else
            <h2>{{ trans('app.reports.user_empty_reports') }}</h2>
        @endif
    </div>
@endsection