// Private opt-in client; server alone decides credited seconds.
export class PlaytimeClient {
    constructor({request, uuid, gameId, fileId, clock, changed = () => {}}) {
        Object.assign(this, {request, uuid, gameId, fileId, clock, changed});
        this.state = 'off';
        this.busy = false;
        this.stopping = false;
        this.eligible = false;
        this.sequence = 0;
    }

    setState(state) {
        this.state = state;
        this.changed(state);
    }

    async arm() {
        if (this.busy || !['off', 'stopped', 'failed'].includes(this.state)) return;
        this.busy = true;
        this.stopping = false;
        this.eligible = false;
        this.setState('arming');
        try {
            const data = await this.request('privacy');
            if (this.state !== 'arming') return;
            if (!Number.isSafeInteger(data.generation) || data.generation < 0) throw new Error('generation');
            this.generation = data.generation;
            this.key = this.uuid();
            this.sequence = 0;
            this.lastTick = this.clock();
            this.setState(this.stopping ? 'stopped' : 'waiting');
        } catch (_) {
            this.fail();
        } finally {
            this.busy = false;
        }
    }

    fail() {
        // Never re-fetch the generation, retry a mutation, or silently start again.
        this.stopping = true;
        this.setState('failed');
    }

    stop() {
        this.stopping = true;
        return this.tick(false);
    }

    // The isolated player adapters use this no-credit teardown contract.
    // Send synchronously before pagehide returns, even if a normal event is in flight.
    close(failed = false, unloading = false) {
        if (!['arming','waiting','active','paused'].includes(this.state)) return;
        const mayHaveSession = ['active','paused'].includes(this.state) || (this.state==='waiting' && this.busy);
        this.stopping=true;
        this.eligible=false;
        this.setState(failed?'failed':'stopped');
        if (mayHaveSession) {
            void this.request('close',{session_key:this.key,generation:this.generation},unloading).catch(()=>{});
        }
    }

    async tick(eligible) {
        this.eligible = eligible;
        if (!['waiting', 'active', 'paused'].includes(this.state)) return;
        const now = this.clock();
        if (now - this.lastTick > 20000 || now < this.lastTick) {
            this.fail();
            return;
        }
        this.lastTick = now;
        if (this.busy) return;
        if (this.stopping && this.state === 'waiting') {
            this.setState('stopped');
            return;
        }
        let event;
        if (this.stopping) event = 'end';
        else if (this.state === 'waiting' && eligible) event = 'start';
        else if (this.state === 'active' && !eligible) event = 'pause';
        else if (this.state === 'paused' && eligible) event = 'resume';
        else if (this.state === 'active' && now - this.lastSent >= 15000) event = 'heartbeat';
        if (!event) return;
        this.busy = true;
        try {
            const sequence = event === 'start' ? 0 : this.sequence + 1;
            const data = await this.request(event === 'start' ? 'start' : 'event', event === 'start'
                ? {game_id: this.gameId, gamefile_id: this.fileId, session_key: this.key, generation: this.generation}
                : {session_key: this.key, sequence, event, generation: this.generation});
            if (['failed','stopped'].includes(this.state)) return;
            if (data.session_key !== this.key || data.sequence !== sequence
                || !Number.isSafeInteger(data.seconds) || data.seconds < 0) throw new Error('response');
            const expected = {start:'active', heartbeat:'active', pause:'paused', resume:'active', end:'ended'}[event];
            if (data.state !== expected) throw new Error('terminal or invalid state');
            this.sequence = sequence;
            this.lastSent = now;
            this.setState(event === 'end' ? 'stopped' : expected);
        } catch (_) {
            if (this.state !== 'stopped') this.fail();
        } finally {
            this.busy = false;
        }
        // A hide/stop while the request was in flight must not wait for a throttled timer.
        if (this.state !== 'failed' && (this.stopping || this.eligible !== eligible) && this.state !== 'stopped') {
            await this.tick(this.eligible);
        }
    }
}

export function easyRpgReady(runtime, canvas, sample, now) {
    // The pinned Asyncify build draws without advancing Browser.mainLoop.
    // Only successful renderer calls on the actual player canvas count.
    if (!canvas || canvas.tagName !== 'CANVAS' || !canvas.isConnected
        || !runtime || !runtime.initialized || runtime.aborted
        || !Number.isSafeInteger(runtime.frame) || runtime.frame < 1) {
        sample.frame = null;
        sample.changed = -Infinity;
        return false;
    }
    const frame = runtime.frame;
    if (sample.frame !== null && sample.frame !== frame) sample.changed = now;
    sample.frame = frame;
    return now - sample.changed <= 2000;
}
