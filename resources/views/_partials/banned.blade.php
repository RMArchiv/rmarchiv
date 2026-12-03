@role(('banned'))
    <x-common.state state="forbidden" :title="__('app.account_suspended')">
        <p>{{ __('app.account_suspended_description') }}</p>
        <form method="POST" action="{{ url('/logout') }}">@csrf<button class="btn btn-secondary" type="submit">{{ __('app.logout') }}</button></form>
    </x-common.state>
@endrole
