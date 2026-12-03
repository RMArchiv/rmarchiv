@extends('layouts.app')
@section('pagetitle', __('app.user_activities'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.user_activities')" :eyebrow="__('home.community_kicker')" :description="__('community_users.activity_intro')" icon="fa-history">
        {!! Breadcrumbs::render('user.activities') !!}
    </x-common.page-heading>
    @include('users._community-nav')
    <div class="d-grid gap-2">
        @forelse($obyx as $o)
            <article class="card" data-community-activity>
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <h2 class="h5 mb-1 text-break">@if($o->user)<a href="{{ route('users.show', $o->user->id) }}">{{ $o->user->name }}</a>@else{{ __('app.user_not_found') }}@endif</h2>
                        @if($o->created_at)<time class="text-muted" datetime="{{ $o->created_at->toAtomString() }}" title="{{ $o->created_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}">{{ $o->created_at->copy()->locale(app()->getLocale())->diffForHumans() }}</time>@endif
                    </div>
                    @if($o->obyx)
                        <p class="mb-0 text-break"><strong>{{ $o->obyx->value }} {{ __('app.obyx_for') }}</strong>: {{ $o->obyx->reason_visible }}</p>
                    @else
                        <p class="text-muted mb-0">{{ __('community_users.activity_unavailable') }}</p>
                    @endif
                </div>
            </article>
        @empty
            <div class="card card-body"><x-common.state state="empty" :title="__('community_users.no_activity')" /></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $obyx->onEachSide(1)->links('vendor.pagination.bootstrap-4') }}</div>
</div>
@endsection
