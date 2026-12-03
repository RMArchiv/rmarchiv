<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="{{ __('community_users.navigation') }}">
    @foreach(['users'=>__('app.users'), 'users/online'=>__('app.users_online'), 'users/activity'=>__('app.user_activities')] as $path=>$label)
        <a href="{{ url($path) }}" class="btn {{ request()->is($path) ? 'btn-primary' : 'btn-secondary' }}" @if(request()->is($path)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
