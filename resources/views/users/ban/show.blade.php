@extends('layouts.app')
@section('pagetitle', __('user_pages_ui.moderate'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('user_pages_ui.moderate').' – '.$user->name" :eyebrow="__('navigation.administration')" :description="__('user_pages_ui.moderate_intro')" icon="fa-user-shield">
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('users.show', $user->id) }}">{{ __('user_pages_ui.back') }}</a></x-slot:actions>
    </x-common.page-heading>
    @if(session('status'))<x-common.state state="success" :title="session('status')" :announce="true" class="mb-3" />@endif
    <x-common.form-errors />
    @if($user->isNotBanned())
        <form class="card rm-logo-submit" method="POST" action="{{ action('UserBanController@ban', $user->id) }}" data-ban-form>
            @csrf
            <div class="card-body d-grid gap-3">
                <x-common.state state="info" :title="__('user_pages_ui.active')" />
                <x-common.field name="banreason" :label="__('user_pages_ui.reason')" maxlength="1000" required autocomplete="off" />
                <x-common.select-field name="duration" :label="__('user_pages_ui.duration')" required>
                    <option value="">{{ __('user_pages_ui.choose_duration') }}</option>
                    @foreach(['aday','aweek','amonth','forever'] as $duration)
                        <option value="{{ $duration }}" @selected(old('duration') === $duration || old($duration) !== null)>{{ __('user_pages_ui.'.$duration) }}</option>
                    @endforeach
                </x-common.select-field>
                <p class="mb-0">{{ __('user_pages_ui.ban_warning') }}</p>
            </div>
            <div class="card-footer rm-form-actions">
                <a class="btn btn-secondary" href="{{ route('users.show', $user->id) }}">{{ __('app.cancel') }}</a>
                <details>
                    <summary class="btn btn-outline-danger">{{ __('user_pages_ui.ban') }}</summary>
                    <button class="btn btn-danger mt-2" type="submit">{{ __('user_pages_ui.confirm_ban') }}</button>
                </details>
            </div>
        </form>
    @else
        <section class="card rm-logo-submit" data-ban-status>
            <div class="card-body">
                <x-common.state state="forbidden" :title="__('user_pages_ui.banned')" class="mb-3" />
                <dl class="mb-0">
                    <dt>{{ __('user_pages_ui.reason') }}</dt><dd class="text-break">{{ $ban?->comment ?: __('user_pages_ui.unknown') }}</dd>
                    <dt>{{ __('user_pages_ui.until') }}</dt>
                    <dd>@if(!$ban){{ __('user_pages_ui.unknown') }}@elseif($ban->expired_at)<time datetime="{{ $ban->expired_at->toAtomString() }}">{{ $ban->expired_at->copy()->locale(app()->getLocale())->isoFormat('LLL') }}</time>@else{{ __('user_pages_ui.forever') }}@endif</dd>
                </dl>
            </div>
            <div class="card-footer rm-form-actions">
                <a class="btn btn-secondary" href="{{ route('users.show', $user->id) }}">{{ __('app.cancel') }}</a>
                <details>
                    <summary class="btn btn-outline-danger">{{ __('user_pages_ui.unban') }}</summary>
                    <form class="mt-2" method="POST" action="{{ action('UserBanController@unban', $user->id) }}">
                        @csrf
                        <button class="btn btn-danger" type="submit" name="unban" value="1">{{ __('user_pages_ui.confirm_unban') }}</button>
                    </form>
                </details>
            </div>
        </section>
    @endif
</div>
@endsection
