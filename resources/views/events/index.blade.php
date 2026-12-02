@extends('layouts.app')
@section('pagetitle', __('events.title'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('events.title')" :eyebrow="__('home.community_kicker')" :description="__('events.intro')" icon="fa-calendar">
        <x-slot:actions>@can('create', \App\Models\Event::class)<a class="btn btn-primary" href="{{ route('events.create') }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ __('events.create') }}</a>@endcan</x-slot:actions>
        {!! Breadcrumbs::render('events') !!}
    </x-common.page-heading>
    <div class="rm-event-summary">
        <div><i class="fa fa-calendar" aria-hidden="true"></i><strong>{{ $active->count() }}</strong><span>{{ __('events.upcoming_section') }}</span></div>
        <div><i class="fa fa-history" aria-hidden="true"></i><strong>{{ $past->count() }}</strong><span>{{ __('events.past_section') }}</span></div>
        <div><i class="fa fa-user-check" aria-hidden="true"></i><strong>{{ $active->where('viewer_registered', true)->count() }}</strong><span>{{ __('events.my_active') }}</span></div>
    </div>
    <nav class="rm-event-jump" aria-label="{{ __('events.title') }}">
        <a href="#events-active">{{ __('events.upcoming_section') }}</a><a href="#events-past">{{ __('events.past_section') }}</a>
    </nav>
    @foreach(['active'=>$active, 'past'=>$past] as $group=>$entries)
        <section class="rm-event-section" aria-labelledby="events-{{ $group }}">
            <h2 id="events-{{ $group }}">{{ __('events.'.($group === 'active' ? 'upcoming_section' : 'past_section')) }}</h2>
            <div class="rm-event-grid">
                @forelse($entries as $event)
                    @include('events._card')
                @empty
                    <div class="card card-body rm-event-empty"><x-common.state state="empty" :title="__('events.'.($group === 'active' ? 'no_upcoming' : 'no_past'))" /></div>
                @endforelse
            </div>
        </section>
    @endforeach
</div>
@endsection
