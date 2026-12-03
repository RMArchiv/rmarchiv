@extends('layouts.app')
@section('pagetitle', __('app.users'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('app.users')" :eyebrow="__('home.community_kicker')" :description="__('community_users.directory_intro')" icon="fa-users">
        {!! Breadcrumbs::render('users') !!}
    </x-common.page-heading>
    @include('users._community-nav')
    <p class="text-muted">{{ trans_choice('community_users.members', $users->total(), ['count'=>$users->total()]) }}</p>
    <div class="row g-3">
        @forelse($users as $user)
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card h-100" data-community-member="{{ $user->id }}">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3">
                            <img class="rounded flex-shrink-0" width="50" height="50" loading="lazy"
                                src="//{{ config('app.avatar_path') }}?size=50&amp;gender=male&amp;id={{ $user->id }}" alt="">
                            <div class="flex-grow-1 text-break">
                                <h2 class="h5 mb-1"><a href="{{ route('users.show', $user->id) }}">{{ $user->name }}</a></h2>
                                <p class="text-muted mb-0">{{ $user->roles->first()?->display_name ?? '—' }}</p>
                            </div>
                        </div>
                        <details class="mt-3">
                            <summary>{{ __('app.userinformation') }}</summary>
                            <dl class="mt-2 mb-0">
                                <dt>{{ __('app.registered_since') }}</dt>
                                <dd>@if($user->created_at)<time datetime="{{ $user->created_at->toAtomString() }}">{{ $user->created_at->copy()->locale(app()->getLocale())->isoFormat('LL') }}</time>@else — @endif</dd>
                                <dt>{{ __('app.board_posts') }}</dt>
                                <dd data-community-post-count>{{ $user->boardposts_count }}</dd>
                            </dl>
                        </details>
                    </div>
                    @auth
                        @if(Auth::id() !== $user->id && !Auth::user()->isBanned() && !$user->isBanned())
                            <div class="card-footer">
                                <a class="btn btn-secondary btn-sm" href="{{ route('messages.create', ['preselect'=>[$user->id]]) }}"><i class="fa fa-envelope" aria-hidden="true"></i> {{ __('app.send_a_pn') }}</a>
                            </div>
                        @endif
                    @endauth
                </article>
            </div>
        @empty
            <div class="col-12"><div class="card card-body"><x-common.state state="empty" :title="__('community_users.no_members')" /></div></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $users->onEachSide(1)->links('vendor.pagination.bootstrap-4') }}</div>
</div>
@endsection
