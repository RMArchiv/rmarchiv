@php
    $privateLibrary = request()->is('staff/archive') || (isset($developer) && $developer instanceof \App\Models\Developer && $developer->internal_qa) || isset($resumeSave) || request()->has('resume-save-id') || ($playtimeTracking ?? false) || request()->is('player/*','playermv/*','savegames/*','savegame/*','preservation','preservation/*','playtime','playtime/*','library','library/*','lists/create','lists/*/edit') || (request()->is('lists/*') && (isset($list) && !$list->isPubliclyVisible() || isset($owner) && (int)Auth::id() === (int)$owner->id));
    $privateSearch = \App\Support\SearchResponsePrivacy::matches(request());
    $publicSite = !$privateLibrary && !$privateSearch && \App\Support\SiteEnvironment::isPublic(request());
    $canonical = ($privateLibrary || $privateSearch) ? null : (isset($gameShare) ? $gameShare['url'] : \App\Support\SiteEnvironment::canonical(request()));
    $pageTitle = html_entity_decode(trim(strip_tags($__env->yieldContent('pagetitle'))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $siteTitle = 'rmarchiv.de :: your online rpgmaker resource';
    $fullTitle = $pageTitle === '' ? $siteTitle : $pageTitle.' :: '.$siteTitle;
    $pageLocale = app()->getLocale();
@endphp
<!DOCTYPE html>
<html data-rm-theme="modern" xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', $pageLocale) }}">
<head>
    <meta charset="utf-8" />
    <meta http-equiv="content-type" content="text/html; charset=utf-8" />

    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="author" content="Marcel 'ryg' Hering" />

    <title>{{ $fullTitle }}</title>

    @if($publicSite && !($gameShare['restricted'] ?? false))
        <?= Meta::tag('robots'); ?>
    @else
        <meta name="robots" content="noindex, nofollow">
    @endif

    <meta property="og:site_name" content="rmarchiv.de">
    <meta property="og:title" content="{{ $gameShare['title'] ?? $fullTitle }}">
    <meta name="twitter:title" content="{{ $gameShare['title'] ?? $fullTitle }}">
    <meta property="og:locale" content="{{ ['de' => 'de_DE', 'en' => 'en_US', 'es' => 'es_ES'][$pageLocale] ?? 'de_DE' }}">
    @if($canonical !== null)
        <meta property="og:url" content="{{ $canonical }}">
        <link rel="canonical" href="{{ $canonical }}">
    @endif
    @if(isset($gameShare))
        <meta name="description" content="{{ $gameShare['description'] }}">
        <meta property="og:description" content="{{ $gameShare['description'] }}">
        <meta name="twitter:description" content="{{ $gameShare['description'] }}">
        <meta property="og:type" content="website">
        <meta name="twitter:card" content="summary">
        @if($gameShare['image'])
            <meta property="og:image" content="{{ $gameShare['image'] }}">
            <meta name="twitter:image" content="{{ $gameShare['image'] }}">
        @endif
    @else
        <?= Meta::tag('description'); ?>
        <?= Meta::tag('image'); ?>
    @endif

    <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon"/>

    @if(file_exists(public_path('build/manifest.json')))
        @vite('resources/assets/js/app.js')
        @vite('resources/assets/sass/app.scss')
    @else
        <link rel="stylesheet" href="{{ asset('css/app.css') }}">
        <script src="{{ asset('js/app.js') }}" defer></script>
    @endif
    <script type="text/javascript">
        <!--
        var pixelWidth = screen.width;
        var rmarchiv = {};
        rmarchiv.isMobile = false;
        //-->
    </script>
</head>
<body data-forum-draft-scope="{{ Auth::check() && !Auth::user()->isBanned() && request()->hasSession() ? hash('sha256', 'forum-drafts-v1:'.request()->session()->getId().':'.Auth::id()) : '' }}">
@php
    try {
        if (!$privateLibrary && !$privateSearch) {
            \App\Helpers\DatabaseHelper::setOnline(Request::url());
        }
    } catch (\Throwable $e) {
    }
@endphp

{{--  @include('_partials.header') --}}
@include('_partials.navigation', ['part' => 'toppart'])
<main id="rm-main-content" tabindex="-1">

@if(Auth::check())
    @if(Auth::user()->isBanned())
        <div class="rm-page-content">
            <div class="container">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header">
                            Du wurdest gebannt.
                        </div>
                        <div class="card-body">
                            <p>Der Grund für den Bann:</p>
                            <p>{{ Auth::user()->bans()->latest()->first()->comment }}</p>
                        </div>
                        <div class="card-footer">
                            Automatisches entsperren am: {{ Auth::user()->bans()->latest()->first()->expired_at }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @else
        @if(Route::currentRouteName() == 'home')
            @yield('content')
        @else
            <div class="rm-page-content">
                @yield('content')
            </div>
        @endif
    @endif
@else
    @if(Route::currentRouteName() == 'home')
        @yield('content')
    @else
        <div class="rm-page-content">
            @yield('content')
        </div>
    @endif
@endif


{{-- @include('_partials.navigation', ['part' => 'bottompart']) --}}
</main>
@include('_partials.footer')

@include('cookie-consent::index')
@include('reports._partials.report-modal')

</body>

<!--[if lt IE 9]><script src="http://ie7-js.googlecode.com/svn/version/2.1(beta4)/IE9.js"></script><![endif]-->
<!--[if IE]><script src="http:////html5shiv.googlecode.com/svn/trunk/html5.js"></script><![endif]-->

@if($publicSite)
<!-- Matomo -->
<script type="text/javascript">
	var _paq = window._paq || [];
	/* tracker methods like "setCustomDimension" should be called before "trackPageView" */
	@if(Auth::check())
	_paq.push(['setUserId', '{{ Auth::user()->id }}'])
	@endif
	_paq.push(['trackPageView']);
	_paq.push(['enableLinkTracking']);
	(function() {
		var u="https://stats.rmarchiv.de/";
		_paq.push(['setTrackerUrl', u+'matomo.php']);
		_paq.push(['setSiteId', '1']);
		var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
		g.type='text/javascript'; g.async=true; g.defer=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
	})();
</script>
<!-- End Matomo Code -->
@endif
</html>
