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
        referrerpolicy="no-referrer" allow="fullscreen; gamepad" allowfullscreen
        style="display:block;width:100%;height:min(75vh,720px);border:0;background:#000"></iframe>
    </section>
</div>
<script>
(() => {
    'use strict';
    const frame = document.getElementById('mv-frame');
    const status = document.getElementById('mv-status');
    const channel = @json($bridge);
    const saveUrl = @json(route('playermv.saves', $gamefileid));
    const csrf = @json(csrf_token());
    const ticket = @json($ticket);
    const headers = {'X-CSRF-TOKEN':csrf, 'Accept':'application/json','Content-Type':'application/json',
        'X-MV-Ticket':ticket,'X-MV-Bridge':channel};
    const errors = [@json(trans('app.player_save_error')), @json(trans('app.player_load_error'))];
    let requested = false;
    let loaded = false;
    let pending = 0;
    let queue = Promise.resolve();
    const timeout = setTimeout(() => { status.textContent = errors[1]; }, 30000);
    const reply = (data) => frame.contentWindow.postMessage({channel, ...data}, '*');
    window.addEventListener('message', async event => {
        if (event.source !== frame.contentWindow || event.origin !== 'null'
            || !event.data || event.data.channel !== channel) return;
        const message = event.data;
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
                status.textContent = errors[1];
                reply({type:'failed'});
            }
        } else if (message.type === 'initialized' && loaded) {
            clearTimeout(timeout);
            status.textContent = '';
        } else if (message.type === 'init-failed') {
            clearTimeout(timeout);
            status.textContent = errors[1];
        } else if (message.type === 'save') {
            const reject = () => {
                status.textContent = errors[0];
                reply({type:'save-failed', id:message.id});
            };
            if (!loaded || !Number.isInteger(message.slot) || message.slot < 1 || message.slot > 99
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
    frame.src = @json($frameUrl);
})();
</script>
@endsection
