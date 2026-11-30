<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('app.account_suspended') }} — RMArchiv</title>
    <style>body{background:#00001a;color:#ffffe0;font:1rem/1.6 system-ui,sans-serif;margin:0;padding:2rem}main{max-width:42rem;margin:10vh auto;background:#112942;padding:2rem;border:1px solid #215285}button{background:#ffbf00;color:#00001a;padding:.7rem 1rem;border:0;cursor:pointer;font:inherit}button:focus-visible{outline:2px solid white;outline-offset:3px}</style>
</head>
<body><main>
    <h1>{{ __('app.account_suspended') }}</h1>
    <p>{{ __('app.account_suspended_description') }}</p>
    <form method="POST" action="{{ url('/logout') }}">@csrf<button type="submit">{{ __('app.logout') }}</button></form>
</main></body>
</html>
