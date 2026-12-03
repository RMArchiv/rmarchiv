@extends('layouts.app')
@section('pagetitle', __('app.users_online'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.users_online')" :eyebrow="__('home.community_kicker')" :description="__('community_users.online_intro')" icon="fa-users">
        {!! Breadcrumbs::render('online') !!}
    </x-common.page-heading>
    @include('users._community-nav')
    <div class="d-grid gap-2">
        @forelse($uo as $u)
            <article class="card" data-community-online>
                <div class="card-body d-flex flex-wrap justify-content-between gap-2">
                    <div class="text-break">
                        <h2 class="h5 mb-1">@if($u->user)<a href="{{ route('users.show', $u->user->id) }}">{{ $u->user->name }}</a>@else{{ __('app.user_not_found') }}@endif</h2>
                        @php($place = \App\Models\UserOnline::publicPlace($u->last_place))
                        <p class="mb-0">{{ __('app.last_page_visit') }}: <a href="{{ $place }}">{{ parse_url($place, PHP_URL_PATH) ?: '/' }}</a></p>
                    </div>
                    @if($u->created_at)<time class="text-muted" datetime="{{ $u->created_at->toAtomString() }}">{{ $u->created_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>@endif
                </div>
            </article>
        @empty
            <div class="card card-body"><x-common.state state="empty" :title="__('community_users.no_online')" /></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $uo->onEachSide(1)->links('vendor.pagination.bootstrap-4') }}</div>
</div>
@endsection
