@extends('layouts.app')
@section('pagetitle', __('app.awards'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.awards')" :eyebrow="__('home.community_kicker')" icon="fa-trophy">
            {!! Breadcrumbs::render('awards') !!}
            @can('create', \App\Models\Game::class)
                <x-slot:actions><a class="btn btn-primary" href="{{ route('awards.create') }}">{{ __('app.add_award') }}</a></x-slot:actions>
            @endcan
        </x-common.page-heading>
        <div class="rm-award-sections">
            @forelse($awards->groupBy('year') as $year => $entries)
                <section class="card" aria-labelledby="rm-award-year-{{ $loop->index }}">
                    <h2 class="card-header h5 mb-0" id="rm-award-year-{{ $loop->index }}">{{ $year }}</h2>
                    <ul class="list-group list-group-flush">
                        @foreach($entries as $entry)
                            <li class="list-group-item rm-award-index-row">
                                <div>
                                    <a class="rm-directory-name" href="{{ route('awards.show', $entry->id) }}">{{ $entry->title }}</a>
                                    @if($entry->awardpage)<div class="text-muted small">{{ $entry->awardpage->title }}</div>@endif
                                </div>
                                @if($entry->month >= 1 && $entry->month <= 12)<span class="text-muted">{{ __('app.month.'.$entry->month) }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <x-common.state state="empty" :title="__('awards.empty')" />
            @endforelse
        </div>
    </div>
@endsection
