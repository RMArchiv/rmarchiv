<div class="card rm-shout-widget mt-3">
    @include('shoutbox._entries')
    <div class="card-footer">
        @permission(('create-shoutbox'))
            @if(!Auth::user()->isBanned())
                <form method="POST" action="{{ action('ShoutboxController@store') }}" class="rm-shout-form">
                    @csrf
                    <x-common.field name="shout" id="onelinermsg" :label="__('shoutbox.message')" :help="__('shoutbox.limit')" :placeholder="__('app.shoutbox_placeholder')" maxlength="300" required />
                    <div class="rm-form-actions">
                        <button class="btn btn-primary" type="submit">{{ __('app.submit') }}</button>
                        <a href="{{ action('ShoutboxController@index') }}" class="btn btn-outline-secondary">{{ __('shoutbox.history') }}</a>
                    </div>
                </form>
            @else
                <a href="{{ action('ShoutboxController@index') }}">{{ __('shoutbox.history') }}</a>
            @endif
        @else
            <a href="{{ action('ShoutboxController@index') }}">{{ __('shoutbox.history') }}</a>
        @endpermission
    </div>
</div>
