<div class="rm-brand">
    @php
        try {
            $logo = \Illuminate\Support\Facades\Cache::remember('header.random_logo', now()->addMinutes(10), function () {
                return \DB::table('logos')
                    ->leftJoin('users', 'logos.user_id', '=', 'users.id')
                    ->leftJoin('logo_votes', 'logos.id', '=', 'logo_votes.logo_id')
                    ->select(['logos.title', 'logos.filename', 'users.name', 'users.id', 'logos.id as logoid'])
                    ->whereNull('logos.deleted_at')->whereNull('logo_votes.deleted_at')
                    ->whereRaw('(logo_votes.up - logo_votes.down) > 0')
                    ->inRandomOrder()
                    ->first();
            });
        } catch (\Throwable $e) {
            $logo = null;
        }
    @endphp
    <a class="rm-brand-link" href="{{ url('/') }}" aria-label="{{ __('navigation.home') }} – RMArchiv">
        @if($logo)
            <img class="rm-header-logo" height="64" src="{{ route('logo.show', $logo->logoid) }}" alt="{{ $logo->title }}">
        @else
            <span class="rm-brand-fallback">RMArchiv</span>
        @endif
    </a>
    @if($logo)
        <div class="rm-logo-credit">{{ $logo->title }} · @if($logo->id)<a href="{{ url('users', $logo->id) }}">{{ $logo->name }}</a>@endif</div>
    @endif
</div>
