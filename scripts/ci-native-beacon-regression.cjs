'use strict';
const http=require('node:http'),fs=require('node:fs'),path=require('node:path'),{chromium}=require('playwright');
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1')throw Error('Disposable CI only.');
const source=path.resolve(process.cwd(),'resources/assets/js');
const assert=require('node:assert/strict');
const {setTimeout:delay}=require('node:timers/promises');
const receipts=new Set(),starts=new Set(),pauses=new Set();
let receiptCount=0;
let origin;
const rounds=12;
const server=http.createServer(async(req,res)=>{
 const url=new URL(req.url,origin);
 if(req.headers.host!==new URL(origin).host){res.writeHead(400);return res.end();}
 const send=(status,body,type='application/json')=>{res.writeHead(status,{'Content-Type':type,'Cache-Control':'no-store'});res.end(body)};
 if(url.pathname==='/panel.js')return send(200,fs.readFileSync(path.join(source,'playerPlaytimePanel.js')),'text/javascript');
 if(url.pathname==='/playtimeClient'||url.pathname==='/playtimeClient.js')return send(200,fs.readFileSync(path.join(source,'playtimeClient.js')),'text/javascript');
 if(url.pathname==='/privacy')return send(200,JSON.stringify({data:{generation:1}}));
 if(req.method==='POST'&&['/start','/event','/close'].includes(url.pathname)){
  let body='';for await(const chunk of req)body+=chunk;
  const data=JSON.parse(body),key=data.session_key;
  if(url.pathname==='/start')starts.add(key);
  if(url.pathname==='/event'&&data.event==='pause')pauses.add(key);
  if(url.pathname==='/close'){receipts.add(key);receiptCount++;}
  return send(200,JSON.stringify({data:{session_key:key,sequence:data.sequence||0,seconds:0,state:url.pathname==='/close'?'ended':data.event==='pause'?'paused':'active'}}));
 }
 if(url.pathname==='/')return send(200,'<!doctype html><meta charset=utf-8><button id="open" onclick="window.open(\'/popup\',\'_blank\')">open</button>','text/html');
 if(url.pathname==='/popup')return send(200,`<!doctype html><meta charset=utf-8><div id="panel" data-game-id="1" data-file-id="2" data-privacy-url="/privacy" data-start-url="/start" data-event-url="/event" data-close-url="/close" data-csrf="synthetic" data-active-label="active" data-waiting-label="waiting" data-stopped-label="stopped" data-failed-label="failed"><button>arm</button><span role="status"></span></div><script type=module>
 import {panelClient} from '/panel.js';
 const c=panelClient(document.querySelector('#panel'),()=>performance.now(),{'X-MV-Ticket':'synthetic','X-MV-Bridge':'synthetic'});
 document.querySelector('button').onclick=async()=>{await c.arm();await c.tick(true);window.key=c.key;};
 const pause=()=>void c.tick(false);
 document.addEventListener('visibilitychange',pause);window.addEventListener('blur',pause);
 const close=()=>c.close(false,true);
 window.addEventListener('pagehide',close);window.addEventListener('beforeunload',close);
 </script>`,'text/html');
 send(404,'{}');
});
(async()=>{let b;await new Promise(r=>server.listen(0,'127.0.0.1',r));
 origin='http://127.0.0.1:'+server.address().port;
 try{
 // Loopback HTTP is a trustworthy browser origin. External DNS and proxy
 // traffic are blocked. Only our private synthetic server is exercised.
 b=await chromium.launch({args:['--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE localhost, EXCLUDE 127.0.0.1','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=127.0.0.1:'+server.address().port]});
 const ctx=await b.newContext({serviceWorkers:'block'});
 // Deliberately no CDP Fetch routing: the local server accepts only fixture endpoints.
 const page=await ctx.newPage();await page.goto(origin);
 const lost=[];let closeObserved=0,passes=0;
 ctx.on('request',r=>{if(new URL(r.url()).pathname==='/close')closeObserved++});
 for(let i=0;i<rounds;i++){
  const opened=ctx.waitForEvent('page');await page.locator('#open').click();const popup=await opened;
  await popup.waitForURL(origin+'/popup');await popup.bringToFront();
  assert.equal(await popup.evaluate(()=>window.isSecureContext&&typeof crypto.randomUUID==='function'),true,'Synthetic loopback must be a secure context');
  await popup.locator('#panel button').click();
  await popup.waitForFunction(()=>window.key&&document.querySelector('[role=status]').textContent==='active');
  const key=await popup.evaluate(()=>window.key);assert.ok(starts.has(key));
  const closed=popup.waitForEvent('close',{timeout:15000});
  await popup.evaluate(()=>setTimeout(()=>window.close(),50));await closed;
  await page.bringToFront();
  const end=Date.now()+1000;while(!receipts.has(key)&&Date.now()<end)await delay(20);
  if(receipts.has(key))passes++;else lost.push({i,paused:pauses.has(key)});
 }
 assert.equal(passes,rounds,'All browser-native close beacons must reach the server');
 assert.equal(receipts.size,rounds);
 assert.equal(receiptCount,rounds,'Exactly one terminal request per native disposal');
 assert.deepEqual(lost,[]);
 console.log(JSON.stringify({nativeBeaconTransport:'PASS',rounds,received:receipts.size,closeObserved}));
 await ctx.close();
}catch(e){console.error(e.name+' '+String(e.message).split('\n')[0]);process.exitCode=1;}
finally{if(b)await b.close();server.close();}})();
