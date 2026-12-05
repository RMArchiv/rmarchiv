@extends('layouts.app')
@section('pagetitle', __('library.year_title'))
@section('content')
<div class="container" data-library-year="{{ $year }}">
    <x-common.page-heading :title="__('library.year_title').' '.$year" :description="__('library.year_intro')" icon="fa-calendar">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('library.index') }}">{{ __('library.title') }}</a>
            <a class="btn btn-secondary" href="{{ route('playtime.privacy') }}">{{ __('playtime.privacy_title') }}</a>
        </x-slot:actions>
    </x-common.page-heading>
    <section class="card card-body mb-3">
        <form method="GET" action="{{ route('library.year') }}" class="row g-3 align-items-end">
            <div class="col-sm-6"><label class="form-label" for="review-year">{{ __('library.year_select') }}</label>
                <select id="review-year" name="year" class="form-select">
                    @for($y=$currentYear;$y>=\App\Services\LibraryYearReview::FIRST_YEAR;$y--)
                        <option value="{{ $y }}" @selected($year===$y)>{{ $y }}</option>
                    @endfor
                </select>
            </div>
            <div class="col-sm-6"><button class="btn btn-primary" type="submit">{{ __('library.year_show') }}</button></div>
        </form>
        <p class="small text-muted mt-3 mb-0">{{ __('library.year_timezone',['zone'=>$timezone]) }} @if($year===$currentYear){{ __('library.year_running') }}@endif</p>
    </section>
    @php($duration = fn($seconds) => __('playtime.duration',['hours'=>intdiv((int)$seconds,3600),'minutes'=>intdiv((int)$seconds%3600,60),'seconds'=>(int)$seconds%60]))
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-lg-3"><section class="card card-body h-100"><h2 class="h5">{{ __('library.year_added') }}</h2><strong class="h3" data-year-added="{{ $added }}">{{ $added }}</strong><p class="small mb-0">{{ __('library.year_added_help') }}</p></section></div>
        <div class="col-sm-6 col-lg-3"><section class="card card-body h-100"><h2 class="h5">{{ __('library.year_saves') }}</h2><strong class="h3" data-year-saves="{{ $saved }}">{{ $saved }}</strong><p class="small mb-0">{{ __('library.year_saves_help') }}</p></section></div>
        <div class="col-sm-6 col-lg-3"><section class="card card-body h-100"><h2 class="h5">{{ __('library.year_games') }}</h2><strong class="h3" data-year-games="{{ $summary->games }}">{{ $summary->games }}</strong></section></div>
        <div class="col-sm-6 col-lg-3"><section class="card card-body h-100"><h2 class="h5">{{ __('library.year_time') }}</h2><strong class="h3 text-break" data-year-seconds="{{ $summary->seconds }}">{{ $duration($summary->seconds) }}</strong></section></div>
    </div>
    <section class="card card-body mb-3">
        <h2 class="h5">{{ __('library.year_top') }}</h2>
        @forelse($top as $game)
            <div class="d-flex flex-wrap justify-content-between gap-2 py-2" data-year-game="{{ $game->id }}">
                <a class="text-break" href="{{ route('games.show',$game->id) }}">{{ $game->title }}</a>
                <span>{{ $duration($game->seconds) }}</span>
            </div>
        @empty
            <p data-year-empty>{{ __('library.year_empty') }}</p>
        @endforelse
        <p class="small mb-0">{{ __('library.year_limits') }}</p>
        @if($unallocated>0)<p class="small mt-2 mb-0" data-year-unallocated="{{ $unallocated }}">{{ __('library.year_unallocated',['count'=>$unallocated]) }}</p>@endif
    </section>
    <section class="card card-body mb-3" aria-labelledby="year-months-heading">
        <h2 class="h5" id="year-months-heading">{{ __('library.year_months') }}</h2>
        <p class="small">{{ __('library.year_month_help') }}</p>
        <div class="row g-2" data-year-months>
            @foreach($months as $number=>$month)
                <div class="col-12 col-sm-6 col-lg-4">
                    <div class="border rounded p-2 h-100" data-year-month="{{ $number }}" data-month-seconds="{{ $month['seconds'] }}" data-month-status="{{ $month['status'] }}" data-month-unallocated="{{ $month['unallocated'] }}">
                        <h3 class="h6 mb-1">{{ $month['label'] }}</h3>
                        @if($month['status']!=='future' && ($month['seconds']>0 || $month['unallocated']>0))
                            <p class="mb-1 text-break">{{ $duration($month['seconds']) }}</p>
                        @endif
                        <p class="small mb-0">{{ __('library.year_month_'.$month['status']) }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
    <section class="card card-body mb-3" hidden data-year-share
        data-heading="{{ __('library.year_title') }} {{ $year }} · RMArchiv"
        data-period="{{ __('library.year_timezone',['zone'=>$timezone]) }}{{ $year===$currentYear ? ' '.__('library.year_running') : '' }}"
        data-limits="{{ __('library.year_limits') }}{{ $unallocated>0 ? ' '.__('library.year_unallocated',['count'=>$unallocated]) : '' }}"
        data-copy-success="{{ __('library.year_share_copied') }}" data-copy-failure="{{ __('library.year_share_copy_failed') }}">
        <h2 class="h5">{{ __('library.year_share_title') }}</h2>
        <p>{{ __('library.year_share_help') }}</p>
        <fieldset class="mb-3">
            <legend class="h6">{{ __('library.year_share_select') }}</legend>
            @foreach(['added'=>['year_added',$added],'saves'=>['year_saves',$saved],'games'=>['year_games',$summary->games],'time'=>['year_time',$duration($summary->seconds)]] as $key=>$field)
                <div class="form-check">
                    <input type="checkbox" class="form-check-input" autocomplete="off" id="year-share-{{ $key }}" data-year-share-field="{{ $key }}" data-share-line="{{ __('library.'.$field[0]) }}: {{ $field[1] }}{{ in_array($key,['added','saves'],true) ? ' ('.__('library.'.$field[0].'_help').')' : '' }}">
                    <label class="form-check-label" for="year-share-{{ $key }}">{{ __('library.'.$field[0]) }}</label>
                </div>
            @endforeach
        </fieldset>
        <label class="form-label" for="year-share-preview">{{ __('library.year_share_preview') }}</label>
        <textarea class="form-control mb-3" id="year-share-preview" data-year-share-preview rows="8" readonly placeholder="{{ __('library.year_share_empty') }}"></textarea>
        <button type="button" class="btn btn-primary align-self-start" data-year-share-copy disabled><i class="fa fa-copy" aria-hidden="true"></i> {{ __('library.year_share_copy') }}</button>
        <p class="small mt-2 mb-0" role="status" data-year-share-status></p>
    </section>
    <noscript><p class="small">{{ __('library.year_share_nojs') }}</p></noscript>
</div>
@endsection
