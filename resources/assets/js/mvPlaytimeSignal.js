// An opaque-origin game can imitate these messages. They are hints, not proof.
export class MvPlaytimeSignal {
    constructor(frame,channel) {
        this.frame=frame;
        this.channel=channel;
        this.reset();
    }

    reset() {
        this.lastPulse=-Infinity;
        this.active=false;
    }

    receive(event,now,eligible) {
        if (event.source!==this.frame.contentWindow || event.origin!=='null') return false;
        const data=event.data;
        if (!data || typeof data!=='object' || Array.isArray(data)
            || Object.keys(data).length!==3 || data.channel!==this.channel
            || data.type!=='playtime-pulse' || typeof data.active!=='boolean') return false;
        if (!eligible) {this.reset();return false;}
        // Bound the rate at which untrusted pulses can extend the activity window.
        if (data.active && now-this.lastPulse<500) return false;
        this.lastPulse=now;
        this.active=data.active;
        return true;
    }

    eligible(now,focused) {
        return focused && this.active && now>=this.lastPulse && now-this.lastPulse<=2500;
    }
}
