@extends('layouts.app')
@section('pagetitle', trans('app.webplayer').': '.$game->title)
@section('content')
    <div class="container">
        <x-common.page-heading :title="$game->title" :description="$game->subtitle" :eyebrow="__('app.webplayer')" icon="fa-gamepad">
            {!! Breadcrumbs::render('webplayer', $game, $gamefileid) !!}
            <x-slot:actions><a class="btn btn-secondary" href="{{ route('games.show', $game) }}">{{ __('error_ui.back_game') }}</a></x-slot:actions>
        </x-common.page-heading>
        <div class="row">
            <style>
                .rm-easyrpg { --control-color: #b6c4d6; --controls-size: clamp(2.5rem, 9vw, 4.5rem); min-width:0; }
                .rm-easyrpg #viewport { position:relative; width:100%; aspect-ratio:4 / 3; background:#000; touch-action:none; min-width:0; overflow:hidden; }
                .rm-easyrpg #viewport:fullscreen { display:grid; place-items:center; width:100%; height:100%; }
                .rm-easyrpg .unselectable { -webkit-touch-callout:none; user-select:none; }
                .rm-easyrpg #status { overflow-wrap:anywhere; }
                .rm-easyrpg #canvas { display:block; width:100%; max-width:100%; height:100%; object-fit:contain; border:0; image-rendering:pixelated; image-rendering:crisp-edges; }
                .rm-easyrpg #viewport:fullscreen #canvas { width:100%; height:100%; object-fit:contain; }
                .rm-easyrpg #dpad,.rm-easyrpg #apad { position:absolute; bottom:.5rem; touch-action:none; }
                .rm-easyrpg #dpad { left:.5rem; }
                .rm-easyrpg #apad { right:.5rem; }
                .rm-easyrpg #dpad svg { width:calc(2 * var(--controls-size));height:calc(2 * var(--controls-size));fill:var(--control-color); }
                .rm-easyrpg #apad > * { width:var(--controls-size); height:var(--controls-size);background:var(--control-color);border-radius:50%; }
                .rm-easyrpg #apad > :last-child { position:relative;right:var(--controls-size); }
                .rm-easyrpg #dpad rect,.rm-easyrpg #dpad path:not(.active),.rm-easyrpg #apad > *:not(.active) { opacity:.4; }
            </style>
            <div class="col-md-12">
                <div class="card rm-easyrpg">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div id="controls">
                            <button id="controls-fullscreen" type="button" class="btn btn-secondary unselectable" aria-label="{{ __('error_ui.fullscreen') }}">
                                <svg viewBox="0 0 15 15" fill="none" xmlns="http://www.w3.org/2000/svg" width="25" height="25"><path d="M13.5 13.5H10m3.5 0V10m0 3.5l-4-4m.5-8h3.5m0 0V5m0-3.5l-4 4M5 1.5H1.5m0 0V5m0-3.5l4 4m-4 4.5v3.5m0 0H5m-3.5 0l4-4" stroke="currentColor"></path></svg>
                            </button>
                        </div>

                        <div>{{ __('error_ui.player_status') }}: <span id="status" role="status" aria-live="polite">{{ __('app.player_loading') }}</span></div>
                    </div>
                    <div class="card-body text-center">
                        <div id="viewport" role="group" aria-label="{{ __('error_ui.player_controls') }}">
                            <canvas id="canvas" tabindex="0" class="unselectable" aria-label="{{ __('error_ui.canvas') }}"></canvas>

                            <div id="dpad" class="unselectable" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 72 72">
                                    <path id="dpad-up" data-key="ArrowUp" data-key-code="38" d="M48,5.8C48,2.5,45.4,0,42,0H29.9C26.6,0,24,2.4,24,5.8V24h24V5.8z" />
                                    <path id="dpad-right" data-key="ArrowRight" data-key-code="39" d="M66.2,24H48v24h18.2c3.3,0,5.8-2.7,5.8-6V29.9C72,26.5,69.5,24,66.2,24z" />
                                    <path id="dpad-down" data-key="ArrowDown" data-key-code="40" d="M24,66.3c0,3.3,2.6,5.7,5.9,5.7H42c3.3,0,6-2.4,6-5.7V48H24V66.3z" />
                                    <path id="dpad-left" data-key="ArrowLeft" data-key-code="37" d="M5.7,24C2.4,24,0,26.5,0,29.9V42c0,3.3,2.3,6,5.7,6H24V24H5.7z" />
                                    <rect id="dpad-center" x="24" y="24" width="24" height="24" />
                                </svg>
                            </div>

                            <div id="apad" class="unselectable" aria-hidden="true">
                                <div id="apad-escape" data-key="Escape" data-key-code="27"></div>
                                <div id="apad-enter" data-key="Enter" data-key-code="13"></div>
                            </div>
                        </div>
                    </div>
                    @if($playtimeTracking ?? false)
                        <section class="card-body border-top" hidden data-easyrpg-playtime
                            data-game-id="{{ $game->id }}" data-file-id="{{ $gamefileid }}"
                            data-privacy-url="{{ route('playtime.data.privacy',[],false) }}"
                            data-start-url="{{ route('playtime.data.start',[],false) }}"
                            data-event-url="{{ route('playtime.data.event',[],false) }}"
                            data-close-url="{{ route('playtime.data.close',[],false) }}"
                            data-csrf="{{ csrf_token() }}" data-launch-token="{{ $playtimeLaunch }}"
                            @foreach(['off','arming','waiting','active','paused','stopped','failed','enable','disable'] as $label)
                                data-{{ $label }}-label="{{ __('playtime.tracking_'.$label) }}"
                            @endforeach>
                            <p>{{ __('playtime.tracking_help') }} <a href="{{ route('playtime.privacy') }}">{{ __('playtime.privacy_title') }}</a></p>
                            <button type="button" class="btn btn-secondary">{{ __('playtime.tracking_enable') }}</button>
                            <p role="status" aria-live="polite" class="mt-2 mb-0">{{ __('playtime.tracking_off') }}</p>
                        </section>
                    @endif
                    <div class="card-footer">
                        {{ __('error_ui.player_credit') }}
                        <a href="https://easyrpg.org" target="_blank" rel="noopener noreferrer"><img src="/assets/easyrpg-logo.png" alt="EasyRPG" class="img-fluid"></a>
                    </div>
                </div>

                @if(isset($resumeSave))
                    <p class="alert alert-info" data-resume-session-notice>{{ __('library.resume_session_only') }}</p>
                    <div id="rm-easyrpg-resume" hidden data-slot="{{ $resumeSave['slot'] }}" data-save="{{ $resumeSave['payload'] }}"></div>
                @endif
                <p class="alert alert-info" data-legacy-save-notice>{{ __('library.local_save_scope') }}</p>
                <section class="card card-body mb-3" data-local-save-export>
                    <h2 class="h5">{{ __('library.local_download_title') }}</h2>
                    <p>{{ __('library.local_download_help') }}</p>
                    <div class="d-flex flex-wrap gap-2 align-items-end">
                        <div>
                            <label for="rm-local-save-slot" class="form-label">{{ __('library.local_download_slot') }}</label>
                            <select class="form-select" id="rm-local-save-slot">
                                @for($slot=1;$slot<=15;$slot++)
                                    <option value="{{ $slot }}">{{ $slot }}</option>
                                @endfor
                            </select>
                        </div>
                        <button type="button" class="btn btn-secondary" id="rm-local-save-download">{{ __('library.local_download') }}</button>
                        <a class="btn btn-secondary" href="{{ url('/savegames/manager/game/'.$gamefileid) }}">{{ __('app.savegame_manager') }}</a>
                    </div>
                    <p class="mt-2 mb-0" role="status" id="rm-local-save-status" data-missing="{{ __('library.local_download_missing') }}"></p>
                </section>
                <div id="rm-easyrpg-storage" hidden data-scope="{{ $storageScope }}" data-failure="{{ __('library.local_save_failed') }}"></div>
                <script async type="text/javascript" src="/index.js?v=rm-local-v1"></script>

                <script>
                    document.getElementById('rm-local-save-download').addEventListener('click', event => {
                        if (!event.isTrusted) return;
                        const status = document.getElementById('rm-local-save-status');
                        try {
                            const slot = Number(document.getElementById('rm-local-save-slot').value);
                            if (!Number.isInteger(slot) || slot < 1 || slot > 15
                                || typeof FS === 'undefined' || typeof Module === 'undefined' || !Module.calledRun || ABORT) throw new Error('not ready');
                            const name = 'Save'+String(slot).padStart(2,'0')+'.lsd';
                            const bytes = FS.readFile('Save/'+name);
                            if (bytes.length < 13 || bytes[0] !== 11
                                || new TextDecoder().decode(bytes.subarray(1,12)) !== 'LcfSaveData') throw new Error('invalid save');
                            const url = URL.createObjectURL(new Blob([bytes],{type:'application/octet-stream'}));
                            const link = document.createElement('a');
                            link.href = url; link.download = name;
                            document.body.appendChild(link);
                            link.click(); link.remove();
                            setTimeout(()=>URL.revokeObjectURL(url),1000);
                            status.textContent = '';
                        } catch (_) { status.textContent = status.dataset.missing; }
                    });
                    const hasTouchscreen = window.matchMedia('(hover: none), (pointer: coarse)').matches;
                    const preventNativeKeys = ['ArrowUp', 'ArrowDown', 'ArrowRight', 'ArrowLeft', ' '];
                    const keys = new Map();
                    const keysDown = new Map();
                    const canvas = document.getElementById('canvas');
                    let lastTouchedId;

                    // Make EasyRPG player embeddable
                    canvas.addEventListener('click', () => canvas.focus());

                    // Handle clicking on the fullscreen button
                    document.querySelector('#controls-fullscreen').addEventListener('click', () => {
                        const viewport = document.getElementById('viewport');
                        if (viewport.requestFullscreen) {
                            viewport.requestFullscreen();
                        }
                    });

                    /**
                     * Simulate a keyboard event on the emscripten canvas
                     *
                     * @param {string} eventType Type of the keyboard event
                     * @param {string} key Key to simulate
                     * @param {number} keyCode Key code to simulate (deprecated)
                     */
                    function simulateKeyboardEvent(eventType, key, keyCode) {
                        const event = new Event(eventType, { bubbles: true });
                        event.key = key;
                        event.code = key;
                        // Deprecated, but necessary for emscripten somehow
                        event.keyCode = keyCode;
                        event.which = keyCode;

                        canvas.dispatchEvent(event);
                    }

                    /**
                     * Simulate a keyboard input from `keydown` to `keyup`
                     *
                     * @param {string} key Key to simulate
                     * @param {number} keyCode Key code to simulate (deprecated)
                     */
                    function simulateKeyboardInput(key, keyCode) {
                        simulateKeyboardEvent('keydown', key, keyCode);
                        window.setTimeout(() => {
                            simulateKeyboardEvent('keyup', key, keyCode);
                        }, 100);
                    }

                    /**
                     * Bind a node by a specific key to simulate on touch
                     *
                     * @param {*} node The node to bind a key to
                     * @param {string} key Key to simulate
                     * @param {number} keyCode Key code to simulate (deprecated)
                     */
                    function bindKey(node, key, keyCode) {
                        keys.set(node.id, { key, keyCode });

                        node.addEventListener('touchstart', event => {
                            event.preventDefault();
                            simulateKeyboardEvent('keydown', key, keyCode);
                            keysDown.set(event.target.id, node.id);
                            node.classList.add('active');
                        });

                        node.addEventListener('touchend', event => {
                            event.preventDefault();

                            const pressedKey = keysDown.get(event.target.id);
                            if (pressedKey && keys.has(pressedKey)) {
                                const { key, keyCode } = keys.get(pressedKey);
                                simulateKeyboardEvent('keyup', key, keyCode);
                            }

                            keysDown.delete(event.target.id);
                            node.classList.remove('active');

                            if (lastTouchedId) {
                                document.getElementById(lastTouchedId).classList.remove('active');
                            }
                        });

                        // Inspired by https://github.com/pulsejet/mkxp-web/blob/262a2254b684567311c9f0e135ee29f6e8c3613e/extra/js/dpad.js
                        node.addEventListener('touchmove', event => {
                            const { target, clientX, clientY } = event.changedTouches[0];
                            const origTargetId = keysDown.get(target.id);
                            const nextTargetId = document.elementFromPoint(clientX, clientY)?.id;
                            if (origTargetId === nextTargetId) return;

                            if (origTargetId) {
                                const { key, keyCode } = keys.get(origTargetId);
                                simulateKeyboardEvent('keyup', key, keyCode);
                                keysDown.delete(target.id);
                                document.getElementById(origTargetId).classList.remove('active');
                            }

                            if (keys.has(nextTargetId)) {
                                const { key, keyCode } = keys.get(nextTargetId);
                                simulateKeyboardEvent('keydown', key, keyCode);
                                keysDown.set(target.id, nextTargetId);
                                lastTouchedId = nextTargetId;
                                document.getElementById(nextTargetId).classList.add('active');
                            }
                        })
                    }


                    let gamepads = {};
                    const haveEvents = 'ongamepadconnected' in window;

                    function addGamepad(gamepad) {
                        gamepads[gamepad.index] = gamepad;
                        updateTouchControlsVisibility();
                    }

                    function removeGamepad(gamepad) {
                        delete gamepads[gamepad.index];
                        updateTouchControlsVisibility();
                    }

                    /** @returns {Gamepad[]} */
                    function getGamepads() {
                        var pads = navigator.getGamepads ? navigator.getGamepads() : (navigator.webkitGetGamepads ? navigator.webkitGetGamepads() : []);
                        return pads;
                    }

                    function scanGamePads() {
                        var pads = getGamepads();
                        for (var i = 0; i < pads.length; i++) {
                            if (pads[i]) {
                                if (pads[i].index in gamepads) {
                                    gamepads[pads[i].index] = pads[i];
                                } else {
                                    addGamepad(pads[i]);
                                }
                            }
                        }
                    }

                    if (!haveEvents) {
                        setInterval(scanGamePads, 500);
                    }

                    window.addEventListener('gamepadconnected', function(e) {
                        addGamepad(e.gamepad);
                    });

                    window.addEventListener('gamepaddisconnected', function(e) {
                        removeGamepad(e.gamepad);
                    })

                    function updateTouchControlsVisibility() {
                        if (hasTouchscreen && Object.keys(gamepads).length === 0) {
                            for (const elem of document.querySelectorAll('#dpad, #apad')) {
                                elem.style.display = '';
                            }
                        } else {
                            // If we don't have a touch screen, OR any gamepads are connected...
                            for (const elem of document.querySelectorAll('#dpad, #apad')) {
                                // Hide the touch controls
                                elem.style.display = 'none';
                            }
                        }
                    }

                    // Bind all elements providing a `data-key` attribute with the
                    // given key on touch-based devices
                    if (hasTouchscreen) {
                        for (const button of document.querySelectorAll('[data-key]')) {
                            bindKey(button, button.dataset.key, button.dataset.keyCode);
                        }
                    } else {
                        // Prevent scrolling when pressing specific keys
                        window.addEventListener('keydown', event => {
                            if (document.activeElement === canvas && preventNativeKeys.includes(event.key)) {
                                event.preventDefault();
                            }
                        });

                        canvas.addEventListener('contextmenu', event => {
                            event.preventDefault();
                            // simulateKeyboardInput('Escape', 27);
                        });

                        // canvas.addEventListener('click', () => {
                        //   simulateKeyboardInput('Enter', 13);
                        // });
                    }

                    updateTouchControlsVisibility();
                </script>
            </div>
        </div>
    </div>

@endsection
