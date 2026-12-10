<div class="rm-brand">
    @php($logo = \App\Support\HeaderLogo::current())
    <a class="rm-brand-link" href="{{ url('/') }}" aria-label="{{ __('navigation.home') }} – RMArchiv">
        @if($logo)
            <img class="rm-header-logo" height="64" src="{{ route('logo.show', $logo['logoid']) }}" alt="{{ $logo['title'] }}">
        @else
            <span class="rm-brand-fallback">RMArchiv</span>
        @endif
    </a>
    @if($logo)
        <div class="rm-logo-credit">{{ $logo['title'] }} · @if($logo['id'])<a href="{{ url('users', $logo['id']) }}">{{ $logo['name'] }}</a>@endif</div>
    @endif
</div>
