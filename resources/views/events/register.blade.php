@extends('layouts.app')
@section('pagetitle', __('events.register').': '.$event->title)
@section('content')
<div class="container">
    <x-common.page-heading :title="__('events.register')" :eyebrow="$event->title" icon="fa-calendar">{!! Breadcrumbs::render('events.register', $event) !!}</x-common.page-heading>
    <section class="card rm-event-form">
        <h2 class="card-header h5 mb-0">{{ $event->title }}</h2>
        <div class="card-body">
            @include('events._facts')
            @include('events._capacity')
            @if($reg_user->isNotEmpty())
                <p class="mt-3">{{ __('events.registered') }}</p>
            @elseif($event->registrationStatus() === 'open')
                <p class="mt-3">{{ __('events.confirm') }}</p>
            @else
                <p class="mt-3">{{ __('events.registration_'.$event->registrationStatus()) }}</p>
            @endif
        </div>
        <div class="card-footer">
            <form method="POST" action="{{ route('events.register.store', $event->id) }}" class="rm-form-actions">
                @csrf
                <a class="btn btn-secondary" href="{{ route('events.show', $event->id) }}">{{ __('app.cancel') }}</a>
                @if($reg_user->isEmpty() && $event->registrationStatus() === 'open')<button class="btn btn-primary" type="submit">{{ __('events.register') }}</button>@endif
            </form>
        </div>
    </section>
</div>
@endsection
