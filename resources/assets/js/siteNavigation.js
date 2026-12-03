// Progressive enhancement of a single server-rendered navigation and search form.
import { Offcanvas } from 'bootstrap';

function initialize() {
    const header = document.querySelector('.rm-site-header');
    if (!header) return;
    const drawer = header.querySelector('#rm-navigation');
    const toggle = header.querySelector('.rm-nav-toggle');
    header.classList.add('rm-nav-ready');
    toggle.setAttribute('aria-expanded', 'false');
    drawer.addEventListener('shown.bs.offcanvas', () => toggle.setAttribute('aria-expanded', 'true'));
    const groups = [...header.querySelectorAll('.rm-nav-group')];
    const closeGroups = except => groups.forEach(group => { if (group !== except) group.open = false; });
    drawer.addEventListener('hidden.bs.offcanvas', () => {
        toggle.setAttribute('aria-expanded', 'false');
        closeGroups();
    });
    const positionPanel = group => {
        const panel = group.querySelector('.rm-nav-panel');
        panel.style.removeProperty('--rm-nav-offset');
        if (!group.open || !window.matchMedia('(min-width: 992px)').matches) return;
        const rect = panel.getBoundingClientRect();
        const offset = Math.min(0, document.documentElement.clientWidth - 8 - rect.right) + Math.max(0, 8 - rect.left);
        panel.style.setProperty('--rm-nav-offset', offset + 'px');
    };
    groups.forEach(group => {
        group.addEventListener('toggle', () => {
            if (group.open) {
                closeGroups(group);
                positionPanel(group);
            }
        });
        group.addEventListener('focusout', event => {
            if (group.open && event.relatedTarget && !group.contains(event.relatedTarget)
                && window.matchMedia('(min-width: 992px)').matches) {
                group.open = false;
            }
        });
    });
    window.addEventListener('resize', () => groups.filter(group => group.open).forEach(positionPanel));
    document.addEventListener('click', event => { if (!event.target.closest('.rm-nav-group')) closeGroups(); });
    drawer.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const open = groups.find(group => group.open);
        if (open) {
            event.preventDefault();
            event.stopPropagation();
            open.open = false;
            open.querySelector('summary').focus();
        }
    }, true);

    const input = header.querySelector('[data-rm-global-search] input[name=term]');
    document.querySelectorAll('[data-rm-global-search], [data-rm-page-search]').forEach(initializeSearch);
    document.addEventListener('keydown',event=>{
        if((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase()==='k'){
            event.preventDefault();
            closeGroups();
            if(drawer.classList.contains('show')){
                drawer.addEventListener('hidden.bs.offcanvas',()=>input.focus(),{once:true});
                Offcanvas.getOrCreateInstance(drawer).hide();
            } else input.focus();
        }
    });
}
function initializeSearch(form) {
    const input = form.querySelector('input[name=term]');
    const list = form.querySelector('[role=listbox]');
    const status = form.querySelector('[data-rm-search-status]');
    let options = [], active = -1, timer, controller, sequence = 0;
    input.setAttribute('role','combobox');
    input.setAttribute('aria-autocomplete','list');
    input.setAttribute('aria-controls',list.id);
    input.setAttribute('aria-expanded','false');
    const close = () => {
        clearTimeout(timer);
        controller?.abort();
        sequence++;
        options = []; active = -1;
        list.hidden = true; list.replaceChildren();
        input.setAttribute('aria-expanded','false');
        input.removeAttribute('aria-activedescendant');
        status.textContent = '';
    };
    const activate = index => {
        active = index;
        [...list.children].forEach((item, i) => item.setAttribute('aria-selected', String(i === index)));
        if (index >= 0) {
            input.setAttribute('aria-activedescendant',list.children[index].id);
            list.children[index].scrollIntoView({block:'nearest'});
        } else input.removeAttribute('aria-activedescendant');
    };
    const select = index => {
        const option = options[index];
        if (option) window.location.assign(option.url);
    };
    input.addEventListener('input', () => {
        close();
        const query = input.value.trim();
        if (query.length < 2) return;
        const request = ++sequence;
        timer = setTimeout(async () => {
            controller = new AbortController();
            try {
                const response = await fetch(form.dataset.suggestUrl + '/' + encodeURIComponent(query), {
                    signal:controller.signal, headers:{Accept:'application/json'}, credentials:'same-origin', cache:'no-store',
                });
                if (!response.ok) throw Error('unavailable');
                const data = await response.json();
                if (request !== sequence || document.activeElement !== input) return;
                const seen = new Set();
                options = (Array.isArray(data) ? data : []).flatMap(item => {
                    const id = Number(item.id);
                    if (!Number.isSafeInteger(id) || id < 1 || seen.has(id) || typeof item.title !== 'string') return [];
                    seen.add(id);
                    return [{title:item.title + (item.subtitle ? ' – '+item.subtitle : ''), detail:[item.maker,item.developers].filter(Boolean).join(' · '),url:new URL('/games/'+id,location.origin).href}];
                }).slice(0,8);
                if (!options.length) { status.textContent=form.dataset.noResults; return; }
                options.forEach((option,i) => {
                    const element = document.createElement('li');
                    element.id=(form.hasAttribute('data-rm-global-search') ? 'rm-global-option-' : list.id+'-option-')+i;
                    element.setAttribute('role','option');
                    element.setAttribute('aria-selected','false');
                    const title=document.createElement('span'); title.textContent=option.title;
                    element.append(title);
                    if(option.detail){ const detail=document.createElement('small');detail.textContent=option.detail;element.append(detail); }
                    element.addEventListener('pointerdown',event=>event.preventDefault());
                    element.addEventListener('click',()=>select(i));
                    list.append(element);
                });
                list.hidden=false;
                input.setAttribute('aria-expanded','true');
                status.textContent=options.length+' '+list.getAttribute('aria-label');
            } catch(error) {
                if (request===sequence && error.name!=='AbortError') status.textContent=form.dataset.unavailable;
            }
        },250);
    });
    input.addEventListener('keydown',event => {
        if(event.key==='Escape'){ event.stopPropagation(); if(!list.hidden || input.value){event.preventDefault(); close();} return; }
        if(!options.length) return;
        if(event.key==='ArrowDown' || event.key==='ArrowUp'){
            event.preventDefault();
            activate(event.key==='ArrowDown'?(active+1)%options.length:(active<0?options.length-1:(active+options.length-1)%options.length));
        } else if(event.key==='Enter' && active>=0){event.preventDefault();select(active);}
    });
    input.addEventListener('blur',close);
    form.addEventListener('submit',close);
}

if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',initialize,{once:true});
else initialize();
