<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-rm-theme="modern">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') — RMArchiv</title>
    <style>
        :root{color-scheme:dark;--rm-bg:#0c1525;--rm-surface:#14243b;--rm-fg:#f5f6e8;--rm-muted:#c1cede;--rm-accent:#ffd36b;--rm-border:#4a6986;--rm-radius:.8rem}
        :root[data-rm-theme=classic]{--rm-bg:#00001a;--rm-surface:#112942;--rm-fg:#ffffe0;--rm-muted:#b6c4d6;--rm-accent:#ffbf00;--rm-border:#215285;--rm-radius:0}
        *{box-sizing:border-box}body{margin:0;padding:clamp(1rem,5vw,3rem);background:var(--rm-bg);color:var(--rm-fg);font:1rem/1.6 system-ui,sans-serif}
        main{max-width:42rem;margin:clamp(1rem,10vh,6rem) auto;background:var(--rm-surface);padding:clamp(1rem,4vw,2rem);border:1px solid var(--rm-border);border-radius:var(--rm-radius);overflow-wrap:anywhere}
        h1{font-size:clamp(1.5rem,5vw,2.1rem);line-height:1.2;margin:.5rem 0 1rem}
        .rm-error-kicker{color:var(--rm-accent);font-weight:700;letter-spacing:.08em;text-transform:uppercase;font-size:.8rem}
        .rm-error-action{display:inline-block;background:var(--rm-accent);color:#172337;border:0;border-radius:var(--rm-radius);padding:.65rem 1rem;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}
        :focus-visible{outline:2px solid var(--rm-accent);outline-offset:3px}
        footer{max-width:42rem;margin:auto;color:var(--rm-muted)}select{font:inherit;background:var(--rm-surface);color:var(--rm-fg);border:1px solid var(--rm-border);padding:.35rem;max-width:100%}
        [hidden]{display:none!important}
        @yield('additional_styles')
    </style>
    <script>try{if(localStorage.getItem('rmarchiv.theme.v1')==='classic')document.documentElement.dataset.rmTheme='classic'}catch(_){}</script>
</head>
<body>
<main id="rm-main-content">
    <div class="rm-error-kicker">RMArchiv · @yield('kicker')</div>
    <h1>@yield('title')</h1>
    <p>@yield('description')</p>
    @yield('actions')
</main>
<footer id="rm-error-theme" hidden>
    <label for="rm-theme-footer">{{ __('error_ui.theme') }}</label>
    <select id="rm-theme-footer"><option value="modern">Modern</option><option value="classic">Classic</option></select>
</footer>
<script>
(() => {
    const select=document.getElementById('rm-theme-footer');
    select.value=document.documentElement.dataset.rmTheme;
    document.getElementById('rm-error-theme').hidden=false;
    select.addEventListener('change',()=>{
        const theme=select.value==='classic'?'classic':'modern';
        document.documentElement.dataset.rmTheme=theme;
        try{localStorage.setItem('rmarchiv.theme.v1',theme)}catch(_){}
    });
})();
</script>
</body>
</html>
