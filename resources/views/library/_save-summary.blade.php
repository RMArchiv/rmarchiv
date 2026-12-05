@if(isset($saveSummaries[$state->game_id]))
    @php
        $summary = $saveSummaries[$state->game_id];
    @endphp
    <div class="border-top pt-3 mt-2" data-library-save-summary data-save-file="{{ $summary['file_id'] }}" data-save-slots="{{ $summary['slots'] }}">
        <p class="fw-semibold mb-1"><i class="fa fa-save" aria-hidden="true"></i> {{ __('library.saves_count',['slots'=>$summary['slots'],'versions'=>$summary['versions']]) }}</p>
        <p class="small mb-1">
            {{ __('library.latest_save') }}:
            @if($summary['saved_at'])
                <time datetime="{{ $summary['saved_at']->toAtomString() }}">{{ $summary['saved_at']->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>
            @else
                {{ __('library.save_date_unknown') }}
            @endif
        </p>
        <p class="small mb-2">
            {{ __('library.save_version',['id'=>$summary['file_id']]) }}
            @if($summary['version'] !== null && $summary['version'] !== '') · {{ $summary['version'] }} @endif
            · {{ __('library.save_availability.'.$summary['availability']) }}
        </p>
        @if(isset($resumeCandidates[$state->game_id]))
            @php($resume = $resumeCandidates[$state->game_id])
            <p class="small mb-2" data-library-resume-details>{{ __('library.resume_slot',['slot'=>$resume['slot'],'file'=>$resume['file_id']]) }}@if($resume['version']) · {{ $resume['version'] }}@endif</p>
            <p class="small text-muted">{{ __('library.resume_check') }} {{ __('library.resume_session_help') }}</p>
            <a class="btn btn-primary" data-library-resume href="{{ route('library.resume',$resume['save_id']) }}"><i class="fa fa-gamepad" aria-hidden="true"></i> {{ __('library.resume') }}</a>
        @else
            <p class="small text-muted mb-2">{{ __('library.resume_unverified') }}</p>
        @endif
        <a class="btn btn-secondary" href="{{ action('SavegameManagerController@show',$summary['file_id']) }}" data-library-save-manager>{{ __('library.manage_version_saves') }}</a>
    </div>
@else
    <p class="small text-muted mt-2 mb-1" data-library-no-save>{{ __('library.no_saves') }}</p>
@endif
