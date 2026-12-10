// Read-only public DEV HTTP check: never GET an archive or follow a download redirect.
const {request}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
(async()=>{let ctx;let stage='setup';try{
 ctx=await request.newContext({baseURL:origin,maxRedirects:0,extraHTTPHeaders:{'Accept-Language':'de-DE'}});
 let url,detail,discovered=0,checks=0;
 stage='discover public visible download';
 const catalog=await ctx.get('/games');
 assert.equal(catalog.status(),200);
 const ids=[...new Set(Array.from((await catalog.text()).matchAll(/data-catalog-game="(\d+)"/g),m=>m[1]))].slice(0,12);
 for(const id of ids){
  const res=await ctx.get('/games/'+id);
  assert.equal(res.status(),200);discovered++;
  const html=await res.text();
  const match=html.match(/data-release-download\s+href="([^"]+)"/);
  if(!match)continue;
  const target=new URL(match[1],origin);
  assert.equal(target.origin,origin);
  assert.match(target.pathname,/^\/games\/download\/\d+\/\d+$/);
  url=target;detail='/games/'+id;break;
 }
 assert.ok(url,'No bounded public download fixture');
 const check=async (target,status)=>{
  const response=await ctx.head(target.href,{maxRedirects:0});
  assert.equal(response.status(),status);
  const h=response.headers();
  assert.match(h['cache-control'],/\bprivate\b/);
  assert.match(h['cache-control'],/\bno-store\b/);
  assert.doesNotMatch(h['cache-control'],/\bpublic\b/);
  assert.equal(h['x-content-type-options'],'nosniff');
  assert.equal(h['referrer-policy'],'no-referrer');
  assert.equal(h.etag,undefined);
  assert.equal(h['last-modified'],undefined);
  assert.equal((await response.body()).length,0);
  checks++;return h;
 };
 stage='valid public HEAD';
 const headers=await check(url,200);
 assert.match(headers['content-disposition'],/^attachment/);
 assert.ok(Number(headers['content-length'])>0);
 stage='expired public HEAD';
 const expired=new URL(url.href);expired.pathname=expired.pathname.replace(/\d+$/,'1');
 const redir=await check(expired,302);
 assert.equal(new URL(redir.location,origin).pathname,detail);
 stage='unknown legacy hash HEAD';
 // All zeroes is a synthetic absent SHA-1, not a stored hash lookup.
 await check(new URL('/easyrpg/download/'+'0'.repeat(40),origin),404);
 console.log(JSON.stringify({checks,discovered,archiveGets:0,contentWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(ctx)await ctx.dispose();}})();
