/* Lightweight WooCommerce live preview for header and shop. */
(function () {
  'use strict';
  var cfg = window.PGGHomeSearchPreview || {};
  var HISTORY_KEY = 'pgg_hb_search_history_v2';
  var forms = [
    'form.pgg-hdr__search', 'form.pgg-shell__search', 'form.pgg-shop__query-form', 'form[data-pgg-live-search]',
    ':is(.wd-search-full-screen,.mobile-nav,.wd-header-search-form,.wd-header-search-form-mobile) form:is(.searchform,.woodmart-ajax-search)'
  ].join(',');
  var active = null, panel = null, timer = 0, req = null, ticket = 0;
  var bound = new WeakMap(), inputs = new WeakMap();
  var positionFrame = 0, panelRequested = false, keyboardUntil = 0, touchY = null;
  var observedDrawer = null, returningFocus = false;
  var minLength = 3, waitMs = 450;
  var recentResults = new Map(), recentResultsAge = 15000, recentResultsLimit = 12;
  function countChars(value) { return (clean(value).match(/[\p{L}\p{N}]/gu) || []).length; }
  function clean(s) {
    return String(s || '').replace(/[\u064a\u0649]/g, 'ی').replace(/\u0643/g, 'ک')
      .replace(/[\u200b\u200c\s]+/g, ' ').trim().slice(0, 90);
  }
  function normalize(s) { return clean(s).toLocaleLowerCase('fa'); }
  function read() {
    try {
      var stored = JSON.parse(localStorage.getItem(HISTORY_KEY) || '[]');
      if (!Array.isArray(stored)) return [];
      return stored.filter(function (s) { return typeof s === 'string' && clean(s).length >= 2; })
        .map(clean).filter(function (s, i, a) { return a.findIndex(function (v) { return normalize(v) === normalize(s); }) === i; }).slice(0, 12);
    } catch (_) { return []; }
  }
  function save(history) { try { localStorage.setItem(HISTORY_KEY, JSON.stringify(history.slice(0, 12))); } catch (_) {} }
  function remember(value) {
    var q = clean(value);
    if (countChars(q) < minLength) return;
    save([q].concat(read().filter(function (v) { return normalize(v) !== normalize(q); })));
  }
  function importOldHistory() {
    try {
      if (localStorage.getItem(HISTORY_KEY)) return;
      var old = [];
      for (var i = 0; i < localStorage.length; i++) {
        var key = localStorage.key(i);
        if (!key || key.indexOf('pgg_search_history_v1_') !== 0) continue;
        var values = JSON.parse(localStorage.getItem(key) || '[]');
        if (Array.isArray(values)) old = old.concat(values);
      }
      if (old.length) save(old.filter(function (s) { return typeof s === 'string' && clean(s).length > 1; }).map(clean));
    } catch (_) {}
  }
  function element(tag, cls, txt) {
    var el = document.createElement(tag);
    if (cls) el.className = cls;
    if (txt != null) el.textContent = txt;
    return el;
  }
  function shopForm(input) {
    var form = input && input.closest('form');
    return form && form.hasAttribute && form.hasAttribute('data-pgg-shop-query-form') ? form : null;
  }
  function shopUrl(q, input) {
    var url;
    try { url = /^https?:\/\//.test(cfg.shopUrl || '') ? new URL(cfg.shopUrl) : new URL(cfg.shopUrl || '/shop/', location.origin); }
    catch (_) { url = new URL('/shop/', document.baseURI); }
    var form = shopForm(input || active);
    if (form) {
      var scoped = new URL(form.action, document.baseURI);
      if (scoped.origin === location.origin) {
        form.querySelectorAll('input[type="hidden"]').forEach(function (facet) {
          if (facet.name !== 'pgg_page') scoped.searchParams.set(facet.name, facet.value);
        });
        scoped.searchParams.delete('pgg_page');
        url = scoped;
      }
    }
    if (q) url.searchParams.set('pgg_shop_q', clean(q));
    else url.searchParams.delete('pgg_shop_q');
    return url.href;
  }
  function ensurePanel() {
    if (panel) return panel;
    panel = element('section','pgg-hb-search-preview');
    panel.id = 'pgg-hb-search-preview';
    panel.hidden = true;
    panel.setAttribute('dir','rtl');
    panel.setAttribute('role','region');
    panel.setAttribute('aria-label','پیشنهادهای جست‌وجوی پت گوگولی');
    document.body.appendChild(panel);
    panel.addEventListener('click', function (ev) {
      var el = ev.target.closest('[data-pgg-hb-history],[data-pgg-hb-remove],[data-pgg-hb-clear]');
      if (!el || !active) return;
      ev.preventDefault();
      if (el.hasAttribute('data-pgg-hb-clear')) { save([]); paintHistory(active.value); active.focus(); return; }
      if (el.hasAttribute('data-pgg-hb-remove')) {
        var term = el.getAttribute('data-pgg-hb-remove');
        save(read().filter(function(v){return normalize(v)!==normalize(term);}));
        paintHistory(active.value); active.focus(); return;
      }
      var term = el.getAttribute('data-pgg-hb-history');
      active.value = term;
      navigate(active);
    });
    return panel;
  }
  var drawerObserver = new MutationObserver(function () {
    if (!observedDrawer) return;
    if (observedDrawer.hidden || !observedDrawer.matches('.wd-opened')) hide();
    else schedulePosition();
  });
  function position() {
    if (!panel || !panelRequested || !active) return;
    var form = active.closest('form');
    if (!form || !document.documentElement.contains(active)) { hide(); return; }
    var r = form.getBoundingClientRect();
    if (!r.width) { hide(); return; }
    var viewport = window.visualViewport;
    var view = viewport ? viewport.width : (window.innerWidth || document.documentElement.clientWidth);
    var height = viewport ? viewport.height : window.innerHeight;
    var x = viewport ? viewport.offsetLeft : 0, y = viewport ? viewport.offsetTop : 0;
    var gutter = 10, gap = 7;
    var width = Math.min(Math.max(r.width, 315), Math.max(0, view - 2 * gutter));
    var left = Math.max(x + gutter, Math.min(x + view - width - gutter, r.right - width));
    var below = Math.max(0, y + height - r.bottom - gap - gutter);
    var above = Math.max(0, r.top - y - gap - gutter);
    var drawer = form.closest ? form.closest('.mobile-nav,.wd-search-full-screen') : null;
    if (drawer && (drawer.hidden || !drawer.matches('.wd-opened'))) { hide(); return; }
    if (observedDrawer !== drawer) {
      drawerObserver.disconnect();
      observedDrawer = drawer;
      if (drawer) drawerObserver.observe(drawer, {attributes:true, attributeFilter:['class','hidden','data-pgg-hdr-panel-open']});
    }
    // The plugin's drawer has no transform, so the fixed preview can live
    // inside its modal for assistive technology without shifting coordinates.
    var managedDrawer = drawer && drawer.matches('.mobile-nav[data-pgg-hdr-panel-open="1"]');
    var host = managedDrawer ? drawer : document.body;
    if (panel.parentNode !== host || (drawer && !managedDrawer && host.lastElementChild !== panel)) host.appendChild(panel);
    panel.style.zIndex = drawer ? '2147483647' : '';
    if (r.bottom < y || r.top > y + height) { setVisible(false); return; }
    var upward = below < 210 && above > below;
    var available = Math.min(590, upward ? above : below);
    // Opening the keyboard can temporarily leave no room. Reposition once
    // the viewport settles without cancelling the request or its results.
    if (available < 60) { setVisible(false); return; }
    panel.style.width = width + 'px';
    panel.style.left = left + 'px';
    panel.style.right = 'auto';
    panel.style.maxHeight = available + 'px';
    panel.style.bottom = upward ? Math.max(0, window.innerHeight - r.top + gap) + 'px' : 'auto';
    panel.style.top = upward ? 'auto' : Math.max(y + gutter, r.bottom + gap) + 'px';
    setVisible(true);
  }
  function setVisible(visible) {
    if (panel) panel.hidden = !visible;
    if (active) active.setAttribute('data-pgg-search-open', visible ? 'true' : 'false');
  }
  function show() { ensurePanel(); panelRequested = true; position(); }
  function hide() {
    panelRequested = false;
    drawerObserver.disconnect(); observedDrawer = null;
    touchY = null;
    clearTimeout(timer); ticket++;
    if (req) { req.abort(); req = null; }
    setVisible(false);
  }
  function rowHeading(title) { var h = element('div','pgg-hb-search-preview__title'); h.textContent = title; return h; }
  function paintHistory(q) {
    if (!active) return;
    var history = read();
    var value = normalize(q);
    var shown = value ? history.filter(function (s) { return normalize(s).indexOf(value) !== -1; }) : history;
    panel.replaceChildren();
    if (!shown.length && countChars(value) >= minLength) { hide(); return; }
    if (shown.length) {
      var head = element('div','pgg-hb-search-preview__head');
      head.appendChild(rowHeading(value?'جست‌وجوهای مرتبط':'آخرین جست‌وجوهای شما'));
      if (!value) {
        var clear = element('button','pgg-hb-search-preview__clear','پاک‌کردن تاریخچه');
        clear.type = 'button'; clear.dataset.pggHbClear=''; head.appendChild(clear);
      }
      panel.appendChild(head);
    }
    var left = minLength - countChars(value);
    if (left > 0) {
      var hint = element('div','pgg-hb-search-preview__hint');
      var message = left===minLength ? 'برای دیدن پیشنهادهای محصولات، ۳ حرف بنویسید.' :
        left.toLocaleString('fa-IR')+' حرف دیگر بنویسید.';
      hint.appendChild(element('span','pgg-hb-search-preview__hint-symbol','⌕'));
      hint.appendChild(element('span','',message));
      panel.appendChild(hint);
    }
    shown.slice(0,8).forEach(function (q) {
      var row = element('div','pgg-hb-search-preview__history-row');
      var choose = element('button','pgg-hb-search-preview__history-term',''+q);
      choose.type = 'button'; choose.setAttribute('data-pgg-hb-history',q);
      var remove = element('button','pgg-hb-search-preview__remove','×');
      remove.type = 'button'; remove.setAttribute('data-pgg-hb-remove',q);
      remove.setAttribute('aria-label','حذف '+q+' از تاریخچه');
      row.appendChild(element('span','pgg-hb-search-preview__history-icon','↶'));
      row.appendChild(choose); row.appendChild(remove); panel.appendChild(row);
    });
    show();
  }
  function loading(q) {
    ensurePanel(); panel.replaceChildren();
    panel.appendChild(sectionHeader('در حال جست‌وجو','محصولات مرتبط با «'+q+'»','⌕'));
    for (var i=0;i<3;i++) {
      var item=element('div','pgg-hb-search-preview__skeleton');
      item.appendChild(element('span','pgg-hb-search-preview__skeleton-img'));
      item.appendChild(element('span','pgg-hb-search-preview__skeleton-text'));
      panel.appendChild(item);
    }
    show();
  }
  function allResultsLink(q) {
    var footer = element('a','pgg-hb-search-preview__all','مشاهده همه نتایج');
    var arrow = element('span','pgg-hb-search-preview__all-arrow','←');
    arrow.setAttribute('aria-hidden','true');
    footer.appendChild(arrow);
    footer.href = shopUrl(q);
    footer.addEventListener('click',function(e){
      remember(q);
      if(e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
      hide();
      document.dispatchEvent(new CustomEvent('pgg:navigate'));
    });
    return footer;
  }
  function results(q, data) {
    ensurePanel(); panel.replaceChildren();
    var content=element('div','pgg-hb-search-preview__scroll');
    var products = data && Array.isArray(data.products) ? data.products.filter(function (product) {
      return product && product.url;
    }).slice(0,4) : [];
    content.appendChild(sectionHeader('پیشنهادهای گوگولی','«'+q+'»',products.length.toLocaleString('fa-IR')+' نتیجه'));
    products.forEach(function (product) {
      var row = element('a','pgg-hb-search-preview__product');
      row.href = product.url;
      var media = element('span','pgg-hb-search-preview__product-img');
      if (product.image) {
        var img = element('img');
        img.src = product.image; img.alt = ''; img.loading = 'lazy'; img.decoding = 'async';
        media.appendChild(img);
      } else media.textContent='🐾';
      var details = element('span','pgg-hb-search-preview__product-details');
      var status = element('span','pgg-hb-search-preview__product-status','موجود در انبار');
      var sale = product.is_on_sale ? element('span','pgg-hb-search-preview__sale','تخفیف‌دار') : null;
      var micro = element('span','pgg-hb-search-preview__product-micro');
      micro.appendChild(status); if (sale) micro.appendChild(sale);
      details.appendChild(micro);
      details.appendChild(element('span','pgg-hb-search-preview__product-name',product.title || 'محصول'));
      var price = element('span','pgg-hb-search-preview__product-price');
      // Server-generated sanitized WooCommerce price markup only.
      price.innerHTML = typeof product.price_html === 'string' ? product.price_html : '';
      details.appendChild(price); row.appendChild(media); row.appendChild(details);
      row.appendChild(element('span','pgg-hb-search-preview__product-arrow','←'));
      row.addEventListener('click',function(){remember(q);});
      content.appendChild(row);
    });
    if (!products.length) content.appendChild(element('p','pgg-hb-search-preview__empty','محصول موجودی پیدا نشد؛ جست‌وجوی کامل را امتحان کن.'));
    var past = read().filter(function (s) { return normalize(s).indexOf(normalize(q)) !== -1 && normalize(s) !== normalize(q); }).slice(0,2);
    if (past.length) {
      var extras=element('div','pgg-hb-search-preview__related');
      extras.appendChild(element('span','', 'جست‌وجوهای مشابه:'));
      past.forEach(function (s) {var b=element('button','',s);b.type='button';b.dataset.pggHbHistory=s;extras.appendChild(b);});
      content.appendChild(extras);
    }
    panel.appendChild(content);
    panel.appendChild(allResultsLink(q));
    show();
  }
  function sectionHeader(eyebrow,title,pill) {
    var header=element('div','pgg-hb-search-preview__section-head');
    var titleBox=element('div','pgg-hb-search-preview__section-titles');
    titleBox.appendChild(element('span','pgg-hb-search-preview__eyebrow',eyebrow));
    titleBox.appendChild(element('strong','pgg-hb-search-preview__section-title',title));
    header.appendChild(titleBox);
    header.appendChild(element('span','pgg-hb-search-preview__count',pill));
    return header;
  }
  function ask(q) {
    var current=++ticket;
    if (req) { req.abort(); req=null; }
    req = new AbortController();
    var requestController = req, timedOut = false;
    var deadline = setTimeout(function () { timedOut = true; requestController.abort(); }, 8000);
    var rawEndpoint = cfg.endpoint || '/wp-admin/admin-ajax.php';
    var url = /^https?:\/\//.test(rawEndpoint) ? new URL(rawEndpoint) : new URL(rawEndpoint, location.origin);
    url.searchParams.set('action','pgg_home_live_suggest');
    url.searchParams.set('q',q);
    fetch(url.href,{credentials:'same-origin',cache:'no-store',signal:requestController.signal,headers:{'Accept':'application/json'}})
      .then(function (r) { if (!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
      .then(function (json) {
        if (current!==ticket || !active || normalize(active.value)!==normalize(q)) return;
        if (!json || !json.success || !json.data || !Array.isArray(json.data.products)) throw new Error('Invalid result');
        recentResults.set(q, {data:json.data, time:Date.now()});
        if (recentResults.size > recentResultsLimit) recentResults.delete(recentResults.keys().next().value);
        results(q,json.data);
      }).catch(function (err) {
        if (current!==ticket || (err.name==='AbortError' && !timedOut) || !active || normalize(active.value)!==normalize(q)) return;
        ensurePanel(); panel.replaceChildren();
        var content = element('div','pgg-hb-search-preview__scroll');
        content.appendChild(element('p','pgg-hb-search-preview__empty','پیش‌نمایش موقتاً در دسترس نیست.'));
        panel.appendChild(content);
        panel.appendChild(allResultsLink(q)); show();
      }).finally(function () {clearTimeout(deadline); if (current===ticket) req=null;});
  }
  function changed() {
    if (!active) return;
    clearTimeout(timer);
    if (req) { req.abort(); req=null; }
    ticket++;
    var q = clean(active.value);
    var state = inputs.get(active);
    if (state) state.value = normalize(q);
    if (document.activeElement === active) keyboardUntil = Date.now() + 700;
    if (countChars(q) < minLength) {
      ensurePanel(); paintHistory(q); return;
    }
    var recent = recentResults.get(q);
    if (recent && Date.now() - recent.time < recentResultsAge) { results(q, recent.data); return; }
    recentResults.delete(q);
    loading(q);
    if (!panelRequested) return;
    timer = setTimeout(function() {
      if (active && normalize(active.value) === normalize(q)) ask(q);
    }, waitMs);
  }
  function attach(form) {
    var input = form.querySelector('input[name="s"],input[name="pgg_shop_q"]');
    if (!input || bound.get(form) === input) return;
    bound.set(form,input);
    if (inputs.has(input)) return;
    form.setAttribute('data-pgg-live-search','');
    if(form.classList)form.classList.remove('woodmart-ajax-search');
    input.setAttribute('autocomplete','off');
    // Suggestions are a labelled region of ordinary links, not a listbox/dialog.
    input.setAttribute('aria-controls','pgg-hb-search-preview');
    input.removeAttribute('aria-expanded');
    input.setAttribute('data-pgg-search-open','false');
    inputs.set(input, {composing:false,value:null});
    input.removeAttribute('aria-autocomplete');
    input.removeAttribute('aria-haspopup');
    input.addEventListener('focus',function() {
      if (returningFocus) return;
      if (active && active!==input) hide();
      active=input; changed();
    });
    input.addEventListener('click',function() {
      if (!panel || panel.hidden || active!==input) { if(active && active!==input)hide(); active=input; changed(); }
    });
    // Delayed scripts can attach after the customer has already focused/typed.
    if (document.activeElement === input) { active=input; changed(); }
  }
  // Window capture runs before competing document-level autocomplete handlers.
  // Only our registered fields are owned here; other searches remain untouched.
  ['input','search','compositionstart','compositionend','keydown','keyup','change'].forEach(function(type) {
    window.addEventListener(type,function(e) {
      if (type==='keydown') handlePanelKey(e);
      var targetForm=e.target && e.target.closest ? e.target.closest(forms) : null;
      if (targetForm) attach(targetForm);
      var state=inputs.get(e.target);
      if (!state) return;
      if (type==='keydown') {
        if (e.key==='Enter' && !state.composing && !e.isComposing) { e.preventDefault(); e.stopImmediatePropagation(); navigate(e.target); return; }
        return;
      }
      e.stopPropagation();
      if(active && active!==e.target)hide();
      active=e.target;
      if(type==='compositionstart'){state.composing=true;return;}
      if(type==='compositionend')state.composing=false;
      // Mobile keyboards may deliver input, keyup and change for the same
      // value. Observe all of them but debounce just once per change.
      if (!state.composing && (type==='compositionend' || !e.isComposing) &&
          state.value!==normalize(e.target.value)) changed();
    },true);
  });
  function handlePanelKey(e) {
    if (!panel || panel.hidden || !active || e.isComposing || (inputs.get(active) || {}).composing) return;
    var inside = panel.contains(e.target);
    if (e.key==='Escape' && (inside || e.target===active)) {
      e.preventDefault(); e.stopPropagation(); hide();
      if (inside) {
        returningFocus = true;
        try { active.focus({preventScroll:true}); } finally { returningFocus = false; }
      }
      return;
    }
    if ((e.key!=='ArrowDown' && e.key!=='ArrowUp') || (!inside && e.target!==active)) return;
    var choices = Array.from(panel.querySelectorAll('a[href],button:not([disabled])'));
    var index = choices.indexOf(e.target);
    var next = e.key==='ArrowDown' ? choices[index + 1] : (inside && (choices[index - 1] || active));
    if (!next) return;
    e.preventDefault(); e.stopPropagation();
    returningFocus = true;
    try { next.focus({preventScroll:next===active}); } finally { returningFocus = false; }
  }
  function navigate(input) {
    var q=clean(input.value);
    if (!q && !shopForm(input)) { input.focus(); return; }
    var destination = shopUrl(q, input);
    remember(q); hide();
    if(window.PGGHomePageLoader)window.PGGHomePageLoader.show(destination);
    else document.dispatchEvent(new CustomEvent('pgg:navigate'));
    location.assign(destination);
  }
  // Own only our product search forms, before theme-level submit handlers.
  window.addEventListener('submit',function(e) {
    var form=e.target;
    if (!form || !form.matches || !form.matches(forms)) return;
    attach(form);
    var input=form.querySelector('input[name="s"],input[name="pgg_shop_q"]');
    if (!input) return;
    e.preventDefault(); e.stopImmediatePropagation(); navigate(input);
  },true);
  window.addEventListener('focusin',function(e) {
    var form=e.target && e.target.closest ? e.target.closest(forms) : null;
    if(form)attach(form);
    if (panelRequested && outsideSearch(e.target)) hide();
  },true);
  function init() { document.querySelectorAll(forms).forEach(attach); }
  importOldHistory();
  if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',init,{once:true}); else init();
  // Elementor and WooCommerce may insert search forms after page load.
  var observer = new MutationObserver(function (records) {
    if (panelRequested && active && !document.documentElement.contains(active)) hide();
    if (records.some(function (r) {return Array.from(r.addedNodes).some(function (n) {return n.nodeType===1 && (n.matches && n.matches(forms) || n.querySelector && n.querySelector(forms));});})) init();
  });
  function observe() { if (document.body) observer.observe(document.body,{childList:true,subtree:true}); }
  if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',observe,{once:true}); else observe();
  function outsideSearch(target) {
    var form = active && active.closest('form');
    return !panel.contains(target) && target !== active && (!form || !form.contains(target));
  }
  document.addEventListener('pointerdown',function (e) {
    if (panelRequested && outsideSearch(e.target)) hide();
  },true);
  document.addEventListener('pgg:navigate',function () {
    if (panelRequested) hide();
  });
  function schedulePosition() {
    if (positionFrame || !panelRequested) return;
    positionFrame = requestAnimationFrame(function () { positionFrame = 0; position(); });
  }
  function isPreviewScroll(target) {
    return !!(panel && (target===panel || (target && target.nodeType && panel.contains(target))));
  }
  function keyboardMayMovePage() {
    var viewport = window.visualViewport;
    var touchViewport = window.innerWidth <= 767 || (window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
    return active && document.activeElement === active && viewport && touchViewport &&
      (Date.now() < keyboardUntil || window.innerHeight - viewport.height > 80);
  }
  window.addEventListener('resize',schedulePosition,{passive:true});
  window.addEventListener('scroll',function(e) {
    if (!panelRequested || isPreviewScroll(e.target)) return;
    if (keyboardMayMovePage()) schedulePosition();
    else hide();
  },{passive:true,capture:true});
  window.addEventListener('touchstart',function(e) {
    touchY = panelRequested && !isPreviewScroll(e.target) && e.touches.length===1 ? e.touches[0].clientY : null;
  },{passive:true});
  window.addEventListener('touchmove',function(e) {
    if (touchY!==null && e.touches.length===1 && Math.abs(e.touches[0].clientY-touchY)>12) {
      touchY = null;
      hide();
    }
  },{passive:true});
  window.addEventListener('wheel',function(e) {
    if (panelRequested && e.deltaY && !isPreviewScroll(e.target)) hide();
  },{passive:true});
  if (window.visualViewport) {
    window.visualViewport.addEventListener('resize',schedulePosition,{passive:true});
    window.visualViewport.addEventListener('scroll',schedulePosition,{passive:true});
  }
})();
