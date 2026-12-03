<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="{{ __('permissions_ui.title') }}">
    @foreach(['users/perm/role'=>'roles','users/perm/permissions'=>'permissions','users/perm/user'=>'assignments'] as $path=>$label)
        @php($active = request()->is($path, $path.'/*'))
        <a class="btn {{ $active ? 'btn-primary' : 'btn-secondary' }}" href="{{ url($path) }}" @if($active) aria-current="page" @endif>{{ __('permissions_ui.'.$label) }}</a>
    @endforeach
</nav>
