@extends('layouts.app')
@section('pagetitle', $thread->subject)
@section('content')
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="page-header">
                    <h1>{{ $thread->subject }}</h1>
                    {!! Breadcrumbs::render('messages.show', $thread) !!}
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12 mb-3">
                <div class="card">
                    <div class="card-header">{{ $messages->links('vendor.pagination.bootstrap-4') }}</div>
                    <div class="card-body">
                        <ul class="media-list">
                            @foreach($messages as $post)
                                <li class="media" id="c{{ $post->id }}">
                                    <div class="media-body active">
                                        <div class="media">
                                            <a class="float-start me-3" href="#">
                                                <img width="32px" class="media-object img-rounded" src="//{{ config('app.avatar_path') }}?size=160&gender=male&id={{ $post->user_id }}">
                                            </a>
                                            <div class="media-body">
                                                {!! \App\Helpers\InlineBoxHelper::renderMarkdown($post->body) !!}
                                                <br>
                                                <small class="text-muted">
                                                    <a href='{{ url('users', $post->user_id) }}' class='user'>{{ ($post->user?->name ?? '#'.$post->user_id) }}</a>
                                                    <span> • </span>
                                                    <a href='{{ route('messages.show', [$thread->id]) }}#c{{ $post->id }}'><time datetime='{{ $post->created_at }}' title='{{ $post->created_at }}'>{{ \Carbon\Carbon::parse($post->created_at)->diffForHumans() }}</time></a>
                                                </small>
                                                <hr>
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
        <div class="row">
            <form method="POST" action="{{route('messages.update', $thread->id)}}">
                @method("PUT")
                @csrf
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header">
                            {{ trans('app.post_a_reply') }}
                        </div>
                        <div class="card-body">
                            @include('_partials.markdown_editor', ['uploadUrl' => route('attachment.message', [], false)])
                            <p class="form-text">{{ __('message_media.help') }}</p>
                            <div class="mt-2 w-100 d-flex justify-content-between align-items-center gap-4">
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
    </div>
@endsection