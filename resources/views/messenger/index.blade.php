@extends('layouts.app')
@section('pagetitle', trans('app.private_massages'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.private_massages')" :eyebrow="__('navigation.account')" icon="fa-envelope">
            <x-slot:actions>
                <x-common.iconbutton icon="fa fa-plus" class="btn-primary" :href="route('messages.create')">{{ __('app.create_new_pm') }}</x-common.iconbutton>
            </x-slot:actions>
            {!! Breadcrumbs::render('messages') !!}
        </x-common.page-heading>
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        {{ $threads->links('vendor.pagination.bootstrap-4') }}
                    </div>
                    <ul class="list-group">
                        @forelse($threads as $thread)
                            <li @class(['list-group-item', 'rm-pm-thread', 'rm-pm-unread' => $thread->isUnread($currentUserId)])>
                                <a class="rm-pm-count" href="{{ route('messages.show', $thread->id) }}"><span class="badge badge-info">{{ $thread->messages()->count() }}</span></a>
                                @if($creator = $thread->creator())
                                    @if($creator->id)
                                        <a class="rm-pm-avatar" href="{{ url('users', $creator->id) }}"><img class="media-object me-3" width="42" height="42" src="//{{ config('app.avatar_path') }}?size=42&gender=male&id={{ $creator->id }}" alt="{{ $creator->name }}"></a>
                                    @endif
                                @endif
                                <div class="thread-info">
                                    <div class="media-heading">
                                        <a href="{{ route('messages.show', $thread->id) }}">
                                            <span @if($thread->isUnread($currentUserId) === true) style="font-weight: bold;" @endif>
                                                @if($thread->subject == '')
                                                    {{ trans('app.no_subject') }}
                                                @else
                                                    {{ $thread->subject }}
                                                @endif
                                            </span>
                                        </a>
                                    </div>
                                    <div class="rm-pm-meta">
                                        @if($thread->isUnread($currentUserId) === true)
                                            <div>
                                        <span class="rm-status-badge" data-state="info">
                                                {{ trans('app.new_message_available') }}
                                        </span>
                                            </div>
                                        @endif
                                        {{ trans('app.created_at') }}
                                        <time datetime='{{ $thread->created_at }}' title='{{ $thread->created_at }}'>{{ \Carbon\Carbon::parse($thread->created_at)->diffForHumans() }}</time>
                                        <span> • </span>
                                        {{ trans('app.last_reply_at') }}
                                        <time datetime='{{ $thread->updated_at }}' title='{{ $thread->updated_at  }}'>{{ \Carbon\Carbon::parse($thread->updated_at)->diffForHumans() }}</time>
                                        <span> • </span>
                                        {{ trans('app.participants') }}:
                                        @foreach(App\Models\MessengerParticipant::whereThreadId($thread->id)->get() as $pp)
                                            @php $user = \App\Models\User::whereId($pp->user_id)->first() @endphp
                                            @continue(!$user)
                                            <a href='{{ url('users', $user->id) }}' class='usera' title="{{ $user->name }}">
                                                <img width="16px" class="img-rounded" src='//{{ config('app.avatar_path') }}?size=16&gender=male&id={{ $user->id }}' alt="{{ $user->name }}"/>
                                            </a> <a href='{{ url('users', $user->id) }}' class='user'>{{ $user->name }}</a>
                                        @endforeach
                                    </div>
                                </div>
                            </li>
                        @empty
                            <li class="list-group-item">{{ __('design.empty_messages') }}</li>
                        @endforelse
                    </ul>
                    <div class="card-footer">
                        {{ $threads->links('vendor.pagination.bootstrap-4') }}
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection