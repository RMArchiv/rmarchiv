@extends('layouts.app')
@section('pagetitle', $thread->subject)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$thread->subject ?: __('app.no_subject')" :eyebrow="__('app.private_massages')" icon="fa-envelope">
            <x-slot:actions>
                <x-common.iconbutton icon="fa fa-arrow-left" :href="route('messages')">{{ __('app.private_massages') }}</x-common.iconbutton>
                @can('reply', $thread)
                    <a href="#pm-reply" class="btn btn-primary">{{ __('design.reply') }}</a>
                @endcan
            </x-slot:actions>
            {!! Breadcrumbs::render('messages.show', $thread) !!}
        </x-common.page-heading>
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">{{ $messages->links('vendor.pagination.bootstrap-4') }}</div>
                    <div class="card-body">
                        <ul class="list-unstyled rm-pm-conversation">
                            @foreach($messages as $post)
                                <li @class(['rm-pm-message', 'rm-pm-own' => (int) $post->user_id === (int) Auth::id()]) id="c{{ $post->id }}">
                                    <div class="media-body active">
                                        <div class="media">
                                            <a class="float-start me-3" href="{{ url('users', $post->user_id) }}">
                                                <img width="32px" class="media-object img-rounded" src="//{{ config('app.avatar_path') }}?size=160&gender=male&id={{ $post->user_id }}" alt="{{ $post->user?->name ?? '#'.$post->user_id }}">
                                            </a>
                                            <div class="media-body rm-editorial-prose">
                                                {!! \App\Helpers\InlineBoxHelper::renderMarkdown($messageBodies[$post->id]) !!}
                                                <br>
                                                <small class="text-muted">
                                                    <a href='{{ url('users', $post->user_id) }}' class='user'>{{ ($post->user?->name ?? '#'.$post->user_id) }}</a>
                                                    <span> • </span>
                                                    <a href='{{ route('messages.show', [$thread->id]) }}#c{{ $post->id }}'><time datetime='{{ $post->created_at }}' title='{{ $post->created_at }}'>{{ \Carbon\Carbon::parse($post->created_at)->diffForHumans() }}</time></a>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="card-footer">{{ $messages->links('vendor.pagination.bootstrap-4') }}</div>
                </div>
            </div>
        </div>
        @can('reply', $thread)
        <div class="row" id="pm-reply">
            <form method="POST" action="{{route('messages.update', $thread->id)}}">
                @method("PUT")
                @csrf
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header">
                            {{ trans('app.post_a_reply') }}
                        </div>
                        <div class="card-body">
                            <x-common.form-errors />
                            <label class="form-label" for="msg">{{ __('app.message') }}</label>
                            @include('_partials.markdown_editor', ['uploadUrl' => route('attachment.message', [], false)])
                            <p class="form-text">{{ __('message_media.help') }}</p>
                            <div class="mt-2 w-100 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                <i class="fa fa-users"></i>
                                @foreach(App\Models\MessengerParticipant::whereThreadId($thread->id)->whereNotIn("user_id", [Auth::id()])->get() as $pp)
                                    @php $user = \App\Models\User::whereId($pp->user_id)->first() @endphp
                                    @continue(!$user)
                                    <a href='{{ url('users', $user->id) }}' class='usera' title="{{ $user->name }}">
                                        <img width="16px" class="img-rounded" src='//{{ config('app.avatar_path') }}?size=16&gender=male&id={{ $user->id }}' alt="{{ $user->name }}"/>
                                    </a> <a href='{{ url('users', $user->id) }}' class='user'>{{ $user->name }}</a>
                                @endforeach
                                </div>
                                <div class="d-inline-flex gap-1">
                                    <button class="btn btn-secondary" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#collapseAddUsers" aria-expanded="false"
                                        aria-controls="collapseAddUsers">
                                        <div class="lh-1">{{ trans('app.add_additional_users') }}</div>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="collapse" id="collapseAddUsers">
                            <div class="card-body d-flex flex-column gap-2 ">
                                {{ trans("app.add_additional_users")}}
                                <x-messenger.recipients :users="$users" :latestUsers="array()" :preselect="array()"/>
                            </div>
                        </div>
                        <div class="card-footer">
                            <button type="submit" value="submit" class="btn btn-primary">{{ trans('app.submit') }}</button>
                        </div>
                    </div>
                </div>
        </form>
        </div>
        @endcan
    </div>
@endsection