// Read-only live DEV comparison against the authorized category management list.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const headings={
 de:['Organisatorisches','RPG Maker','Community','Weitere Foren'],
 en:['Organization','RPG Maker','Community','Other forums'],
 es:['Organización','RPG Maker','Comunidad','Otros foros']
};
const sections=['organization','maker','community','other'];
const group=id=>id===1?'organization':id>=2&&id<=6?'maker':id===7||id===8?'community':'other';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch({headless:true});
 let layouts=0,comparisons=0,links=0;
 const newContext=async locale=>{
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'});
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
   return m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
  });
  return ctx;
 };
 for(const locale of ['de','en','es']){
  const auth=await newContext(locale),guest=await newContext(locale);
  try{
   const account=await auth.newPage();
   stage='QA login '+locale;
   await account.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await account.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await account.locator('#password').fill(credentials.password);
   await Promise.all([account.waitForNavigation({waitUntil:'domcontentloaded'}),account.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(account.url()).pathname,'/login');
   stage='authorized category inventory '+locale;
   assert.equal((await account.goto(origin+'/board/create',{waitUntil:'domcontentloaded'})).status(),200);
   const expected=await account.locator('[data-forum-category]').evaluateAll(es=>es.map(e=>({
    id:Number(e.dataset.forumCategory),order:Number(e.querySelector('[data-category-order]').textContent),
    title:e.querySelector('h3 a').textContent.trim()
   })));
   assert.ok(expected.length>0&&expected.every(e=>Number.isSafeInteger(e.id)&&e.id>0));
   expected.sort((a,b)=>sections.indexOf(group(a.id))-sections.indexOf(group(b.id))||a.order-b.order||a.id-b.id);
   for(const [role,page] of [['QA',account],['guest',await guest.newPage()]]){
    stage='overview '+locale+' '+role;
    assert.equal((await page.goto(origin+'/board',{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    const rows=page.locator('[data-forum-overview-category]');
    const actual=await rows.evaluateAll(es=>es.map(e=>({
     id:Number(e.dataset.forumOverviewCategory),title:e.querySelector('h3 a').textContent.trim(),
     link:new URL(e.querySelector('h3 a').href).pathname,section:e.closest('section').getAttribute('aria-labelledby')
    })));
    assert.ok(actual.length===expected.length);
    // Compare privately, without including actual category names in errors.
    assert.ok(actual.every((e,i)=>e.id===expected[i].id&&e.title===expected[i].title
      &&e.link==='/board/cat/'+e.id&&e.section==='forum-section-'+group(e.id)));
    assert.equal(await page.locator('main a[href$="/board/cat/0"]').count(),0);
    for(const [i,section] of sections.entries()){
     const heading=page.locator('#forum-section-'+section);
     const present=expected.some(e=>group(e.id)===section);
     assert.equal(await heading.count(),present?1:0);
     if(present)assert.equal(await heading.innerText(),headings[locale][i]);
    }
    comparisons++;
    for(const width of [320,390,768,1024,1440]){
     for(const theme of ['classic','modern']){
      stage=[locale,role,width,theme].join(' ');
      await page.setViewportSize({width,height:900});
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      assert.equal(await rows.count(),expected.length);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      layouts++;
     }
    }
    stage='keyboard '+locale+' '+role;
    await rows.first().locator('h3 a').focus();
    await Promise.all([page.waitForURL(u=>u.pathname==='/board/cat/'+expected[0].id),page.keyboard.press('Enter')]);
    assert.ok((await page.locator('main h1').innerText()).includes(expected[0].title));
    links++;
   }
  }finally{await guest.close();await auth.close();}
 }
 console.log(JSON.stringify({layouts,comparisons,keyboardLinks:links,categoryWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
