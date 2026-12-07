<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="referrer" content="no-referrer">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline' 'unsafe-eval' blob:; connect-src blob: data:; img-src blob: data:; media-src blob: data:; font-src blob: data:; style-src 'unsafe-inline' blob:; object-src 'none'; base-uri 'none'; form-action 'none'; frame-src 'none'; child-src 'none'; worker-src 'none'; manifest-src 'none'">
    <style>body{margin:0;background:#000}</style>
    <script>{!! file_get_contents(resource_path('assets/js/mvRuntimeSandbox.js')) !!}</script>
    @include('playermv.runtime-hook')
</head>
<body>
<script>
(() => {
    'use strict';
    const load=window.rmLoadMvArchive, start=window.rmStartMvBridge;
    delete window.rmLoadMvArchive;
    delete window.rmStartMvBridge;
    const channel=@json($frameChannel), parentOrigin=@json($parentOrigin);
    window.addEventListener('load',async()=>{
        try {await load({channel,parentOrigin});start();}
        catch (_) {parent.postMessage({channel,type:'init-failed'},parentOrigin);}
    },{once:true});
})();
</script>
</body>
</html>
