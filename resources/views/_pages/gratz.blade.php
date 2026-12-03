@extends('layouts.app')
@section('pagetitle', __('info_ui.milestone'))
@section('content')
<div class="container">
    <x-common.page-heading :title="__('info_ui.milestone')" :eyebrow="__('info_ui.archive_history')" icon="fa-star" />
    <article class="card card-body text-center mx-auto" style="max-width: 48rem" lang="de">
        <p class="display-5 fw-bold">1.000</p>
        <h2>Herzlichen Glückwunsch, Peperoni!</h2>
        <p>Du hast es geschafft, das 1.000. Spiel anzulegen!</p>
        <p>Es gibt nicht viele, die mit einem solchen Elan bei der Sache sind wie du.</p>
        <p>Um das zu feiern, brennen wir einfach mal ein kleines Feuerwerk ab!</p>
        <p>Speicher diese Seite einfach in deinen Favoriten. Dann kannst du dir die jederzeit wieder anschauen =)</p>
    </article>
    <section class="card card-body mt-3 text-center mx-auto" style="max-width:48rem" aria-label="{{ __('info_ui.celebration') }}">
        <canvas id="rm-celebration-canvas" width="640" height="240" class="w-100 rounded" style="max-width:640px; background:#101a30" aria-hidden="true" hidden></canvas>
        <p class="text-muted mb-2">{{ __('info_ui.animation_hint') }}</p>
        <div><button id="rm-celebration-toggle" type="button" class="btn btn-primary" aria-pressed="false" data-start="{{ __('info_ui.start') }}" data-stop="{{ __('info_ui.stop') }}" hidden>{{ __('info_ui.start') }}</button></div>
        <p id="rm-celebration-reduced" class="text-muted mb-0" hidden>{{ __('info_ui.reduced') }}</p>
    </section>
</div>
<script type="module">
const canvas = document.getElementById('rm-celebration-canvas');
const button = document.getElementById('rm-celebration-toggle');
const reduced = document.getElementById('rm-celebration-reduced');
const preference = matchMedia('(prefers-reduced-motion: reduce)');
const ctx = canvas.getContext('2d');
let frame = null;
let started = 0;
const colors = ['#e9bd73', '#9ec5ff', '#d2abec', '#83d4b4'];
function stop() {
    if (frame !== null) cancelAnimationFrame(frame);
    frame = null;
    canvas.hidden = true;
    button.textContent = button.dataset.start;
    button.setAttribute('aria-pressed', 'false');
}
function updatePreference() {
    stop();
    button.hidden = preference.matches || !ctx;
    reduced.hidden = !preference.matches;
}
function draw(now) {
    const elapsed = (now - started) / 1000;
    if (elapsed >= 8 || document.hidden || preference.matches) { stop(); return; }
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    for (let burst = 0; burst < 4; burst++) {
        const age = elapsed - burst * 1.5;
        if (age < 0 || age > 2.8) continue;
        ctx.globalAlpha = Math.max(0, Math.min(1, age * 3, (2.8 - age) / 1.2));
        ctx.fillStyle = colors[burst];
        for (let dot = 0; dot < 24; dot++) {
            const angle = dot * Math.PI / 12;
            const distance = age * (24 + dot % 4 * 7);
            ctx.beginPath();
            ctx.arc(100 + burst * 145 + Math.cos(angle) * distance, 100 + Math.sin(angle) * distance + age * age * 5, 2.5, 0, Math.PI * 2);
            ctx.fill();
        }
    }
    ctx.globalAlpha = 1;
    frame = requestAnimationFrame(draw);
}
button.addEventListener('click', () => {
    if (frame !== null) { stop(); return; }
    if (preference.matches || !ctx) return;
    canvas.hidden = false;
    button.textContent = button.dataset.stop;
    button.setAttribute('aria-pressed', 'true');
    started = performance.now();
    frame = requestAnimationFrame(draw);
});
preference.addEventListener('change', updatePreference);
document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); });
updatePreference();
</script>
@endsection
