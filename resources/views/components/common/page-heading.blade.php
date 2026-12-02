@props(['title', 'eyebrow' => null, 'description' => null, 'icon' => null])
<header {{ $attributes->class('rm-page-heading') }}>
    <div class="rm-page-heading-copy">
        @if($eyebrow)
            <span class="rm-landing-kicker">@if($icon)<i class="fa {{ $icon }}" aria-hidden="true"></i>@endif {{ $eyebrow }}</span>
        @endif
        <h1>{{ $title }}</h1>
        @if($description)<p>{{ $description }}</p>@endif
    </div>
    @isset($actions)<div class="rm-page-actions">{{ $actions }}</div>@endisset
    @if($slot->isNotEmpty())<div class="rm-page-breadcrumbs">{{ $slot }}</div>@endif
</header>
