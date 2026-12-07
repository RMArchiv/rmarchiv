/* Trusted bootstrap executed only in an opaque-origin, network-denied frame.
 * Archived code shares this realm, but never receives website credentials.
 * The parent is the only resource authority and accepts only archive members.
 */
'use strict';
window.rmLoadMvArchive = async function ({channel, parentOrigin}) {
    if (parent === window || location.origin !== 'null') throw Error('sandbox');
    const nativeFetch = window.fetch.bind(window);
    const append = Node.prototype.appendChild;
    const insert = Node.prototype.insertBefore;
    const setAttribute = Element.prototype.setAttribute;
    const decoder = new TextDecoder();
    const pending = new Map(), waiting = [];
    let sequence = 0, active = 0;
    const types = new Set(['text/html','application/javascript','text/css','application/json',
        'image/png','image/jpeg','image/gif','image/webp','audio/ogg','audio/mp4','audio/mpeg',
        'audio/wav','font/woff','font/woff2','font/ttf','font/otf','application/octet-stream']);
    const local = value => /^(?:blob:|data:)/i.test(value);
    function member(value, base = '') {
        if (typeof value !== 'string' || value.length > 8192 || !value || /^[a-z][a-z0-9+.-]*:|^\/|[\\\u0000-\u001f\u007f]/i.test(value)) throw Error('resource path');
        const parts = base ? base.split('/').slice(0,-1) : [];
        const path = value.split(/[?#]/,1)[0];
        for (const raw of path.split('/')) {
            if (!raw) throw Error('resource path');
            const part = decodeURIComponent(raw);
            if (/[\/:\\\u0000-\u001f\u007f]/.test(part)) throw Error('resource path');
            if (part === '.') continue;
            if (part === '..') { if (!parts.length) throw Error('resource path'); parts.pop(); }
            else parts.push(part);
        }
        const result = parts.join('/');
        if (!result || new TextEncoder().encode(result).length > 4096) throw Error('resource path');
        return result;
    }
    function pump() {
        while (active < 6 && waiting.length) {
            const job = waiting.shift();
            active++;
            pending.set(job.id,job);
            job.timer = setTimeout(()=>finish(job.id,null,Error('resource timeout')),25000);
            parent.postMessage({channel,type:'resource',id:job.id,member:job.member},parentOrigin);
        }
    }
    function finish(id, result, error) {
        const job = pending.get(id);
        if (!job) return;
        pending.delete(id); active--; clearTimeout(job.timer);
        if (error) job.reject(error); else job.resolve(result);
        pump();
    }
    window.addEventListener('message', event => {
        if (event.source !== parent || event.origin !== parentOrigin) return;
        const data = event.data;
        if (!data || data.channel !== channel || data.type !== 'resource-result' || !pending.has(data.id)) return;
        if (!Number.isInteger(data.status) || data.status < 200 || data.status > 599) {
            finish(data.id,null,Error('resource response')); return;
        }
        if (data.status !== 200) { finish(data.id,{status:data.status,bytes:null,type:''}); return; }
        if (!(data.bytes instanceof ArrayBuffer) || data.bytes.byteLength > 64*1024*1024 || !types.has(data.mime)) {
            finish(data.id,null,Error('resource response')); return;
        }
        finish(data.id,{status:200,bytes:data.bytes,type:data.mime});
    });
    function request(value, base = '') {
        return new Promise((resolve,reject)=>{
            let path;
            try {path=member(value,base);} catch(e) {reject(e);return;}
            if (waiting.length + active >= 128 || sequence >= 100000) {reject(Error('resource queue'));return;}
            waiting.push({id:++sequence,member:path,resolve,reject});
            pump();
        });
    }
    async function required(value,base='',expected=null) {
        const result=await request(value,base);
        if (result.status!==200 || (expected && result.type!==expected)) throw Error('archive resource unavailable');
        return result;
    }
    function blob(result) {return URL.createObjectURL(new Blob([result.bytes],{type:result.type}));}

    window.fetch = async (input, options={}) => {
        const url=typeof input==='string'?input:input instanceof URL?input.href:input instanceof Request?input.url:null;
        const method=String(options.method??(input instanceof Request?input.method:'GET')).toUpperCase();
        if (typeof url!=='string' || !['GET','HEAD'].includes(method) || options.body!=null) throw Error('resource request');
        if (local(url)) return nativeFetch(url,{method,credentials:'omit',redirect:'error',signal:options.signal});
        if (options.signal?.aborted) throw new DOMException('Aborted','AbortError');
        const result=await request(url);
        if (options.signal?.aborted) throw new DOMException('Aborted','AbortError');
        return new Response(method==='HEAD'||result.status!==200?null:result.bytes,{
            status:result.status,headers:result.type?{'Content-Type':result.type}:{}});
    };

    // The pinned MV engine uses asynchronous text and binary XMLHttpRequests.
    // No headers, credentials, request bodies or external URL reach the parent.
    class ArchiveXHR extends EventTarget {
        constructor() {
            super();
            Object.assign(this,{readyState:0,status:0,statusText:'',responseType:'',response:null,responseText:'',
                responseURL:'',timeout:0,withCredentials:false,upload:new EventTarget()});
            this._epoch=0; this._mime=''; this._method='GET'; this._path='';
        }
        _event(name) {
            const event=new Event(name);
            this.dispatchEvent(event);
            if (typeof this['on'+name]==='function') this['on'+name].call(this,event);
        }
        _state(value) {this.readyState=value;this._event('readystatechange');}
        open(method,url,async=true) {
            if (async===false || !['GET','HEAD'].includes(String(method).toUpperCase())) throw Error('unsupported archive XHR');
            this._path=String(url);
            // MV's Utils.canReadGameFiles reopens the most recently executed
            // script by its actual local Blob URL. Local reads never enter the
            // parent broker and cannot add credentials or follow redirects.
            if (!local(this._path)) member(this._path);
            this._method=String(method).toUpperCase(); this._epoch++;
            this.status=0; this.response=null; this.responseText=''; this._mime='';
            this._state(1);
        }
        setRequestHeader() {if (this.readyState!==1) throw Error('XHR state');}
        overrideMimeType(type) {this._override=String(type);}
        getResponseHeader(name) {return String(name).toLowerCase()==='content-type'&&this._mime?this._mime:null;}
        getAllResponseHeaders() {return this._mime?'content-type: '+this._mime+'\r\n':'';}
        abort() {this._epoch++; this.status=0; this.response=null;this._state(0);this._event('abort');this._event('loadend');}
        send(body=null) {
            if (this.readyState!==1 || body!==null) throw Error('XHR state');
            const epoch=++this._epoch;
            const done=()=>this._epoch!==epoch;
            let timer;
            const failure=name=>{
                if(done())return;
                this._epoch++;clearTimeout(timer);this.status=0;this.response=null;
                this._state(4);this._event(name);this._event('loadend');
            };
            if (this.timeout>0) timer=setTimeout(()=>failure('timeout'),Math.min(this.timeout,25000));
            this._event('loadstart');
            const resource = local(this._path)
                ? nativeFetch(this._path,{method:this._method,credentials:'omit',redirect:'error'}).then(async response=>({
                    status:response.status,bytes:await response.arrayBuffer(),type:response.headers.get('Content-Type')??''
                }))
                : request(this._path);
            resource.then(result=>{
                if(done())return;
                clearTimeout(timer);
                this.status=result.status;this.statusText=result.status===200?'OK':'Unavailable';
                this.responseURL=this._path;this._mime=result.type;
                this._state(2);
                const bytes=result.bytes??new ArrayBuffer(0);
                if (this._method==='HEAD') this.response=null;
                else if (this.responseType==='arraybuffer') this.response=bytes;
                else if (this.responseType==='blob') this.response=new Blob([bytes],{type:result.type});
                else if (this.responseType==='json') {try{this.response=JSON.parse(decoder.decode(bytes));}catch(_){this.response=null;}}
                else if (this.responseType===''||this.responseType==='text') this.response=this.responseText=decoder.decode(bytes);
                else {failure('error');return;}
                this._state(3);this._state(4);this._event('load');this._event('loadend');
            },()=>failure('error'));
        }
    }
    for (const [name,n] of Object.entries({UNSENT:0,OPENED:1,HEADERS_RECEIVED:2,LOADING:3,DONE:4})) {
        Object.defineProperty(ArchiveXHR,name,{value:n});Object.defineProperty(ArchiveXHR.prototype,name,{value:n});
    }
    window.XMLHttpRequest=ArchiveXHR;

    // Real native image/media elements still decode and render in this opaque
    // realm. The Blob is created here, so pixel readback stays origin-clean.
    function patchSource(proto, property) {
        const elementState=new WeakMap();
        const descriptor=Object.getOwnPropertyDescriptor(proto,property);
        if (!descriptor?.set) return;
        Object.defineProperty(proto,property,{configurable:true,enumerable:descriptor.enumerable,
            get(){return descriptor.get.call(this);},
            set(value){
                value=String(value);
                const previous=elementState.get(this);
                if(previous?.blob)URL.revokeObjectURL(previous.blob);
                const state={blob:null};elementState.set(this,state);
                if(!value){this.removeAttribute(property);return;}
                if(local(value)){descriptor.set.call(this,value);return;}
                required(value).then(result=>{
                    if(elementState.get(this)!==state)return;
                    state.blob=blob(result);
                    if(this instanceof HTMLImageElement)this.crossOrigin='anonymous';
                    descriptor.set.call(this,state.blob);
                    if(this instanceof HTMLSourceElement && this.parentElement instanceof HTMLMediaElement) this.parentElement.load();
                }).catch(()=>{if(elementState.get(this)===state)this.dispatchEvent(new Event('error'));});
            }});
    }
    patchSource(HTMLImageElement.prototype,'src');
    patchSource(HTMLMediaElement.prototype,'src');
    patchSource(HTMLVideoElement.prototype,'poster');
    patchSource(HTMLSourceElement.prototype,'src');

    const scriptPaths=new WeakMap(), scriptSrc=Object.getOwnPropertyDescriptor(HTMLScriptElement.prototype,'src');
    let scriptQueue=Promise.resolve();
    async function executeScript(node,path,place) {
        const result=await required(path,'','application/javascript');
        const url=blob(result);
        try {
            await new Promise((resolve,reject)=>{
                node.addEventListener('load',resolve,{once:true});
                node.addEventListener('error',()=>reject(Error('script load')),{once:true});
                scriptSrc.set.call(node,url);
                place();
            });
        } catch(error) {
            URL.revokeObjectURL(url);
            throw error;
        }
        // Keep successfully loaded scripts readable for the engine's genuine
        // file-access probe and plugin inspection. The opaque frame owns the
        // object URLs; the browser releases them when that frame is destroyed.
    }
    function enqueueScript(node,path,place) {
        scriptPaths.delete(node);
        scriptQueue=scriptQueue.then(()=>executeScript(node,path,place)).catch(()=>{
            node.dispatchEvent(new Event('error'));
            parent.postMessage({channel,type:'runtime-failed'},parentOrigin);
        });
    }
    Object.defineProperty(HTMLScriptElement.prototype,'src',{configurable:true,enumerable:true,
        get(){return scriptPaths.get(this)??scriptSrc.get.call(this);},
        set(value){
            value=String(value);
            if(local(value)){scriptPaths.delete(this);scriptSrc.set.call(this,value);return;}
            scriptPaths.set(this,value);
            if(this.isConnected)enqueueScript(this,value,()=>{});
        }});
    Node.prototype.appendChild=function(node){
        if(node instanceof HTMLScriptElement&&scriptPaths.has(node)){
            enqueueScript(node,scriptPaths.get(node),()=>append.call(this,node));return node;
        }
        return append.call(this,node);
    };
    Node.prototype.insertBefore=function(node,reference){
        if(node instanceof HTMLScriptElement&&scriptPaths.has(node)){
            enqueueScript(node,scriptPaths.get(node),()=>insert.call(this,node,reference));return node;
        }
        return insert.call(this,node,reference);
    };
    Element.prototype.setAttribute=function(name,value){
        const lower=String(name).toLowerCase();
        if((lower==='src'&&(this instanceof HTMLImageElement||this instanceof HTMLMediaElement||
            this instanceof HTMLSourceElement||this instanceof HTMLScriptElement))||
            (lower==='poster'&&this instanceof HTMLVideoElement)){this[lower]=value;return;}
        return setAttribute.call(this,name,value);
    };

    // Static archive CSS is resolved against its own virtual member path.
    // Imports and non-archive external URLs are not a supported network escape.
    async function css(text,base='') {
        if(/@import\b/i.test(text))throw Error('unsupported CSS import');
        const matches=[...text.matchAll(/url\(\s*(?:"([^"]*)"|'([^']*)'|([^)]*))\s*\)/gi)];
        let output='',offset=0;
        for(const match of matches){
            const value=(match[1]??match[2]??match[3]).trim();
            output+=text.slice(offset,match.index);
            if(local(value))output+=match[0];
            else output+='url("'+blob(await required(value,base))+'")';
            offset=match.index+match[0].length;
        }
        return output+text.slice(offset);
    }
    // Standard MV dynamically creates font-face rules. Replace only relative
    // URL-bearing rules with local Blob references before insertion.
    const insertRule=CSSStyleSheet.prototype.insertRule;
    CSSStyleSheet.prototype.insertRule=function(rule,index=0){
        if(typeof rule==='string'&&/url\(/i.test(rule)&&!(/@import\b/i.test(rule))){
            const placeholder=insertRule.call(this,'/* archive resource pending */ :root {}',index);
            const target=this.cssRules[placeholder];
            css(rule).then(resolved=>{
                const current=Array.from(this.cssRules).indexOf(target);
                if(current<0)return;
                this.deleteRule(current);insertRule.call(this,resolved,current);
            }).catch(()=>parent.postMessage({channel,type:'runtime-failed'},parentOrigin));
            return placeholder;
        }
        return insertRule.call(this,rule,index);
    };

    // The template is inert: no archive element is parsed or executed in the
    // authenticated parent, and no active external src/href is copied.
    const entry=await required('index.html','','text/html');
    const template=document.createElement('template');
    template.innerHTML=decoder.decode(entry.bytes);
    const scripts=[];
    const tags=new Set(['div','span','p','canvas','button','input','label','img','audio','video','source',
        'br','hr','h1','h2','h3','ul','ol','li','section','main','header','footer','pre','code','strong','em','small']);
    const attrs=new Set(['id','class','name','type','value','tabindex','role','width','height','alt','title','disabled',
        'checked','controls','autoplay','loop','muted','preload','placeholder','hidden','maxlength']);
    async function copy(node,into) {
        if(node.nodeType===Node.TEXT_NODE){append.call(into,document.createTextNode(node.textContent));return;}
        if(node.nodeType!==Node.ELEMENT_NODE)return;
        const tag=node.localName;
        if(tag==='script'){
            const type=(node.getAttribute('type')??'').toLowerCase();
            if(type&&type!=='text/javascript'&&type!=='application/javascript')throw Error('unsupported archive script');
            scripts.push({src:node.getAttribute('src'),text:node.textContent});return;
        }
        if(tag==='style'||(tag==='link'&&(node.getAttribute('rel')??'').toLowerCase()==='stylesheet')){
            const href=tag==='link'?node.getAttribute('href'):null;
            const text=href?decoder.decode((await required(href,'','text/css')).bytes):node.textContent;
            const style=document.createElement('style');style.textContent=await css(text,href?member(href):'');
            append.call(document.head,style);return;
        }
        if(tag==='title'){document.title=node.textContent;return;}
        if(!tags.has(tag))return;
        const created=document.createElement(tag);
        for(const attribute of node.attributes){
            const name=attribute.name,value=attribute.value;
            if(attrs.has(name)||name.startsWith('aria-')||name.startsWith('data-'))setAttribute.call(created,name,value);
            else if(name==='style')setAttribute.call(created,name,await css(value));
            else if(name==='src'&&['img','audio','video','source'].includes(tag))created.src=value;
            else if(name==='poster'&&tag==='video')created.poster=value;
        }
        append.call(into,created);
        for(const child of node.childNodes)await copy(child,created);
    }
    for(const node of template.content.childNodes)await copy(node,document.body);
    let bootError=false;
    const failed=()=>{bootError=true;};
    window.addEventListener('error',failed);
    try {
        for(const script of scripts){
            const node=document.createElement('script');
            if(script.src)await executeScript(node,script.src,()=>append.call(document.body,node));
            else {node.textContent=script.text;append.call(document.body,node);}
            if(bootError)throw Error('archive script error');
        }
    } finally {window.removeEventListener('error',failed);}
};
