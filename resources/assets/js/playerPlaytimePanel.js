import {PlaytimeClient} from './playtimeClient';

export function panelClient(panel,clock,mutationHeaders={}) {
    const button=panel.querySelector('button');
    const status=panel.querySelector('[role=status]');
    return new PlaytimeClient({
        gameId:Number(panel.dataset.gameId),fileId:Number(panel.dataset.fileId),
        uuid:()=>crypto.randomUUID(),clock,
        request:async (kind, body, unloading=false) => {
            const url = new URL(panel.dataset[kind+'Url'],location.origin);
            if (url.origin !== location.origin) throw new Error('origin');
            // Native unload delivery is independent of page fetch promises.
            // Only the terminal, zero-credit close accepts this JSON body.
            const capability=mutationHeaders['X-RM-Playtime-Launch']
                ? {launch:mutationHeaders['X-RM-Playtime-Launch']}
                : mutationHeaders['X-MV-Ticket'] && mutationHeaders['X-MV-Bridge']
                    ? {ticket:mutationHeaders['X-MV-Ticket'],bridge:mutationHeaders['X-MV-Bridge']} : null;
            if (kind==='close' && unloading && capability && navigator.sendBeacon) {
                try {
                    const payload={...body,_token:panel.dataset.csrf,...capability};
                    if (navigator.sendBeacon(url,new Blob([JSON.stringify(payload)],{type:'application/json'}))) return;
                } catch (_) { /* Fall back to the same-origin keepalive request. */ }
            }
            const controller = new AbortController();
            const timeout = setTimeout(()=>controller.abort(),5000);
            try {
                const response = await fetch(url,{
                    method:body ? 'POST' : 'GET',credentials:'same-origin',cache:'no-store',redirect:'error',
                    headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':panel.dataset.csrf,...(body?mutationHeaders:{})},
                    body:body ? JSON.stringify(body) : undefined,signal:kind==='close'?undefined:controller.signal,
                    keepalive:kind==='close' || (kind==='event' && body.event==='end')
                });
                if (!response.ok) throw new Error('request');
                return (await response.json()).data;
            } finally {clearTimeout(timeout);}
        },
        changed:state=>{
            status.textContent=panel.dataset[state+'Label'];
            button.textContent=panel.dataset[['off','stopped','failed'].includes(state)?'enableLabel':'disableLabel'];
            button.disabled=state==='arming';
        }
    });
}
