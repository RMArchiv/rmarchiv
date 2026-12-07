@extends('layouts.app')
@section('pagetitle', trans('app.webplayer').': '.$game->title)
@section('content')
<div class="container">
    <x-common.page-heading :title="$game->title" :description="$game->subtitle" :eyebrow="__('app.webplayer')" icon="fa-gamepad">
        {!! Breadcrumbs::render('webplayer', $game, $gamefileid) !!}
        <x-slot:actions><a class="btn btn-secondary" href="{{ route('games.show', $game) }}">{{ __('error_ui.back_game') }}</a></x-slot:actions>
    </x-common.page-heading>
    <section class="card card-body" aria-label="{{ __('app.webplayer') }}">
    <p id="mv-status" role="status" aria-live="polite">{{ trans('app.player_loading') }}</p>
    <iframe id="mv-frame" title="{{ trans('app.webplayer') }}" sandbox="allow-scripts"
        referrerpolicy="no-referrer" allow="fullscreen; gamepad; camera 'none'; microphone 'none'; geolocation 'none'; payment 'none'; usb 'none'; serial 'none'; clipboard-read 'none'; clipboard-write 'none'" allowfullscreen
        style="display:block;width:100%;height:min(75vh,720px);border:0;background:#000"></iframe>
                    @if($playtimeTracking ?? false)
                        <section class="card-body border-top" hidden data-mv-playtime
                            data-game-id="{{ $game->id }}" data-file-id="{{ $gamefileid }}"
                            data-privacy-url="{{ route('playtime.data.privacy',[],false) }}"
                            data-channel="{{ $frameChannel }}" data-ticket="{{ $ticket }}" data-bridge="{{ $bridge }}"
                            data-start-url="{{ route('playtime.data.mv.start',$gamefileid,false) }}"
                            data-event-url="{{ route('playtime.data.mv.event',$gamefileid,false) }}"
                            data-close-url="{{ route('playtime.data.mv.close',$gamefileid,false) }}"
                            data-csrf="{{ csrf_token() }}"
                            @foreach(['off','arming','waiting','active','paused','stopped','failed','enable','disable'] as $label)
                                data-{{ $label }}-label="{{ __('playtime.tracking_'.$label) }}"
                            @endforeach>
                            <p>{{ __('playtime.tracking_help') }} <a href="{{ route('playtime.privacy') }}">{{ __('playtime.privacy_title') }}</a></p>
                            <button type="button" class="btn btn-secondary">{{ __('playtime.tracking_enable') }}</button>
                            <p role="status" aria-live="polite" class="mt-2 mb-0">{{ __('playtime.tracking_off') }}</p>
                        </section>
                    @endif
    </section>
</div>
<script>
(() => {
    'use strict';
    const frame = document.getElementById('mv-frame');
    const status = document.getElementById('mv-status');
    const channel = @json($frameChannel);
    const bridge = @json($bridge);
    const saveUrl = @json(route('playermv.saves', $gamefileid, false));
    const resourceUrl = @json(route('playermv.resource', $gamefileid, false));
    const csrf = @json(csrf_token());
    const ticket = @json($ticket);
    const headers = {'X-CSRF-TOKEN':csrf, 'Accept':'application/json','Content-Type':'application/json',
        'X-MV-Ticket':ticket,'X-MV-Bridge':bridge};
    const errors = [@json(trans('app.player_save_error')), @json(trans('app.player_load_error'))];
    let requested = false;
    let loaded = false;
    let pending = 0;
    let queue = Promise.resolve();
    const failRuntime = () => {
        if (frame.dataset.runtimeState === 'failed') return;
        frame.dataset.runtimeState = 'failed';
        status.textContent = errors[1];
        frame.dispatchEvent(new Event('rm-mv-runtime-failed'));
    };
    const timeout = setTimeout(failRuntime, 30000);
    frame.addEventListener('load', () => { if (frame.dataset.runtimeState === 'initialized') failRuntime(); });
    const reply = (data,transfer=[]) => frame.contentWindow.postMessage({channel, ...data}, '*',transfer);
    const resourceIds=new Set();
    const mimeTypes=new Set(['text/html','application/javascript','text/css','application/json',
        'image/png','image/jpeg','image/gif','image/webp','audio/ogg','audio/mp4','audio/mpeg',
        'audio/wav','font/woff','font/woff2','font/ttf','font/otf','application/octet-stream']);
    let resourceCount=0;
    const memberAllowed=member=>typeof member==='string' && member.length>0
        && new TextEncoder().encode(member).length<=4096
        && !member.startsWith('/') && !member.endsWith('/') && !member.includes('//')
        && !/[\\:\u0000-\u001f\u007f]/.test(member)
        && !member.split('/').some(part=>part==='.'||part==='..');
    async function resource(message) {
        const {id,member}=message;
        const reject=(status=404)=>reply({type:'resource-result',id,status});
        if(Object.keys(message).length!==4||!Number.isSafeInteger(id)||id<1||resourceIds.has(id)
            ||!memberAllowed(member)||resourceIds.size>=8||resourceCount>=100000
            ||frame.dataset.runtimeState==='failed'){reject();return;}
        resourceIds.add(id);resourceCount++;
        const controller=new AbortController();
        const timer=setTimeout(()=>controller.abort(),20000);
        try {
            const response=await fetch(resourceUrl,{method:'POST',credentials:'same-origin',headers,
                body:JSON.stringify({member}),cache:'no-store',redirect:'error',signal:controller.signal});
            if(!response.ok){
                if([401,403,409,419,429,503].includes(response.status))failRuntime();
                reject(response.status);return;
            }
            const mime=response.headers.get('X-MV-Resource-Type');
            const length=Number(response.headers.get('Content-Length')??0);
            if(!mimeTypes.has(mime)||length>64*1024*1024)throw Error('resource');
            const bytes=await response.arrayBuffer();
            if(bytes.byteLength>64*1024*1024||frame.dataset.runtimeState==='failed')throw Error('resource');
            reply({type:'resource-result',id,status:200,mime,bytes},[bytes]);
        }catch(_){reject(503);}finally{clearTimeout(timer);resourceIds.delete(id);}
    }
    window.addEventListener('message', async event => {
        if (event.source !== frame.contentWindow || event.origin !== 'null'
            || !event.data || event.data.channel !== channel) return;
        const message = event.data;
        if (message.type === 'resource') {await resource(message);return;}
        if (message.type === 'ready' && !requested) {
            requested = true;
            try {
                const response = await fetch(saveUrl, {method:'POST', credentials: 'same-origin', headers, cache: 'no-store', redirect: 'error'});
                if (!response.ok) throw new Error('load');
                const saves = await response.json();
                loaded = true;
                reply({type:'loaded', saves});
                // Wait for the engine to confirm that its save hooks are ready.
            } catch (_) {
                failRuntime();
                reply({type:'failed'});
            }
        } else if (message.type === 'initialized' && loaded) {
            clearTimeout(timeout);
            if (frame.dataset.runtimeState !== 'failed') frame.dataset.runtimeState = 'initialized';
            if (frame.dataset.runtimeState === 'initialized') status.textContent = '';
        } else if (message.type === 'init-failed' || (message.type === 'runtime-failed' && Object.keys(message).length === 2)) {
            clearTimeout(timeout);
            failRuntime();
        } else if (message.type === 'save') {
            const reject = () => {
                status.textContent = errors[0];
                reply({type:'save-failed', id:message.id});
            };
            if (!loaded || frame.dataset.runtimeState !== 'initialized' || !Number.isInteger(message.slot) || message.slot < 1 || message.slot > 99
                || typeof message.data !== 'string' || message.data.length > 65535
                || new TextEncoder().encode(message.data).length > 65535
                || !Number.isInteger(message.id) || pending >= 4) { reject(); return; }
            try {
                const data = JSON.parse(message.data);
                if (!data || typeof data.global !== 'string' || typeof data.save !== 'string') throw new Error('format');
            } catch (_) { reject(); return; }
            pending++;
            queue = queue.then(async () => {
            try {
                if (frame.dataset.runtimeState !== 'initialized') throw new Error('runtime');
                const response = await fetch(saveUrl + '/' + message.slot, {
                    method:'POST', credentials:'same-origin', redirect:'error',
                    headers,
                    body:message.data
                });
                if (!response.ok) throw new Error('save');
                reply({type:'saved', id:message.id});
            } catch (_) {
                reject();
            } finally { pending--; }
            });
        }
    });
    frame.srcdoc = @json($frameHtml);
})();
</script>
@endsection
