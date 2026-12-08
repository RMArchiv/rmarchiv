@extends('errors.layout')
@section('title', __('privacy_delivery.title'))
@section('kicker', __('privacy_delivery.kicker'))
@section('description', __('privacy_delivery.' . ($stage === 'operator' || $stage === 'issued' ? 'operator_intro' : 'intro')))
@section('additional_styles')
        .rm-delivery-form{display:grid;gap:.8rem;margin:1.2rem 0}
        .rm-delivery-form label{display:block;font-weight:600}
        .rm-delivery-form input:not([type=checkbox]),.rm-delivery-form select,.rm-delivery-code{width:100%;min-width:0;max-width:100%;padding:.55rem .65rem;background:var(--rm-bg);color:var(--rm-fg);border:1px solid var(--rm-border);border-radius:var(--rm-radius);font:inherit}
        .rm-delivery-form input[type=checkbox]{margin-right:.45rem}
        .rm-delivery-form button{justify-self:start;max-width:100%;white-space:normal;text-align:left}
        .rm-delivery-notice{border-left:3px solid var(--rm-accent);padding:.5rem .85rem}
        .rm-delivery-link{color:var(--rm-accent)}
        .rm-delivery-code{font-family:monospace;overflow-wrap:anywhere;white-space:pre-wrap;user-select:all}
@endsection
@section('actions')
    @if(!empty($failed))
        <p class="rm-delivery-notice" role="alert" data-privacy-error>{{ __('privacy_delivery.failed') }}</p>
    @endif
    @if($stage === 'login')
        <form method="POST" action="{{ route('privacy-delivery.authenticate') }}" class="rm-delivery-form" data-privacy-login>
            @csrf
            <div>
                <label for="privacy-subject">{{ __('privacy_delivery.subject') }}</label>
                <input id="privacy-subject" name="subject" inputmode="numeric" pattern="[1-9][0-9]{0,18}" maxlength="19" required autocomplete="off">
            </div>
            <div>
                <label for="privacy-code">{{ __('privacy_delivery.code') }}</label>
                <input id="privacy-code" name="password" type="password" autocomplete="off" minlength="64" maxlength="64" pattern="[a-f0-9]{64}" required>
            </div>
            <button type="submit" class="rm-error-action">{{ __('privacy_delivery.sign_in') }}</button>
        </form>
        <p>{{ __('privacy_delivery.contact') }}</p>
    @elseif($stage === 'download')
        <p class="rm-delivery-notice">{{ __('privacy_delivery.once') }}</p>
        <form method="POST" action="{{ route('privacy-delivery.download') }}" class="rm-delivery-form" data-privacy-download>
            @csrf
            <button type="submit" class="rm-error-action">{{ __('privacy_delivery.download') }}</button>
        </form>
    @elseif($stage === 'operator')
        @if(!empty($revoked))
            <p role="status">{{ __('privacy_delivery.revoked') }}</p>
        @endif
        <h2>{{ __('privacy_delivery.issue') }}</h2>
        <form method="POST" action="{{ route('privacy-delivery.issue') }}" class="rm-delivery-form" data-privacy-issue>
            @csrf
            <div>
                <label for="issue-subject">{{ __('privacy_delivery.subject') }}</label>
                <input id="issue-subject" name="subject" inputmode="numeric" pattern="[1-9][0-9]{0,18}" maxlength="19" required autocomplete="off">
            </div>
            <div>
                <label for="issue-name">{{ __('privacy_delivery.subject_name') }}</label>
                <input id="issue-name" name="subject_name" maxlength="255" autocomplete="off" required>
            </div>
            <div>
                <label for="issue-case">{{ __('privacy_delivery.case') }}</label>
                <input id="issue-case" name="case" pattern="[a-zA-Z0-9\-]{1,48}" maxlength="48" autocomplete="off" required>
            </div>
            <div>
                <label for="issue-method">{{ __('privacy_delivery.method') }}</label>
                <select id="issue-method" name="method" required>
                    <option value="">{{ __('privacy_delivery.choose') }}</option>
                    <option value="known-contact">{{ __('privacy_delivery.known') }}</option>
                    <option value="alternative-community">{{ __('privacy_delivery.alternative') }}</option>
                </select>
            </div>
            <label><input type="checkbox" name="verified" value="1" required>{{ __('privacy_delivery.verified') }}</label>
            <div>
                <label for="issue-password">{{ __('privacy_delivery.operator_password') }}</label>
                <input id="issue-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
            </div>
            <button type="submit" class="rm-error-action">{{ __('privacy_delivery.issue') }}</button>
        </form>
        <h2>{{ __('privacy_delivery.revoke') }}</h2>
        <form method="POST" action="{{ route('privacy-delivery.revoke') }}" class="rm-delivery-form" data-privacy-revoke>
            @csrf
            <div>
                <label for="revoke-subject">{{ __('privacy_delivery.subject') }}</label>
                <input id="revoke-subject" name="subject" inputmode="numeric" pattern="[1-9][0-9]{0,18}" maxlength="19" required autocomplete="off">
            </div>
            <div>
                <label for="revoke-password">{{ __('privacy_delivery.operator_password') }}</label>
                <input id="revoke-password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
            </div>
            <button type="submit" class="rm-error-action">{{ __('privacy_delivery.revoke') }}</button>
        </form>
    @elseif($stage === 'issued')
        <p class="rm-delivery-notice" data-privacy-issued>{{ __('privacy_delivery.issued') }}</p>
        <p>{{ __('privacy_delivery.subject') }}: <strong data-privacy-subject>{{ $grant['subject'] }}</strong></p>
        <p>{{ __('privacy_delivery.code') }}:</p>
        <p class="rm-delivery-code" data-privacy-code>{{ $grant['code'] }}</p>
        <p>{{ __('privacy_delivery.expires') }}: <time datetime="{{ gmdate('c', $grant['expires']) }}">{{ gmdate('Y-m-d H:i:s', $grant['expires']) }} UTC</time></p>
        <a class="rm-delivery-link" href="{{ route('privacy-delivery.operator') }}">{{ __('privacy_delivery.back') }}</a>
    @endif
@endsection
