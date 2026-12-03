/** Petgoogooli Shop v2.3.2: progressive AJAX filters with native GET fallback. */
(function () {
  'use strict';
  var cfg = window.PGGShopAJAX || {};
  var comboSequence = 0;
  var allowedAttribution = ['utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid'];
  function isFilterKey(k) { return k.indexOf('pgg_shop_') === 0 || k === 'pgg_page'; }
  function locale(v) { try { return Number(v).toLocaleString('fa-IR'); } catch(e) { return String(v); } }
  function boot(root) {
    if (root.dataset.pggShopFiltersReady) return;
    root.dataset.pggShopFiltersReady = '1';
    var panel = root.querySelector('.pgg-shop__filters');
    var openButton = root.querySelector('[data-pgg-shop-open-filters]');
    if (!panel || !openButton) return;
    var media = window.matchMedia('(max-width:991px)');
    var ajaxEnabled = !!(cfg.endpoint && window.fetch && window.AbortController && window.URLSearchParams && window.FormData && window.DOMParser);
    var lastFocused = null, controller = null, serial = 0, timer = 0, busy = false;
    var live = root.querySelector('[data-pgg-shop-status]');
    var searchForm = root.querySelector('[data-pgg-shop-query-form]');
    var searchInput = searchForm && searchForm.querySelector('input[name="pgg_shop_q"]');
    var successfulQuery = (new URL(location.href)).searchParams.get('pgg_shop_q') || '';
    var originBase = root.getAttribute('data-shop-base') || location.pathname;
    root.classList.add('pgg-shop--js');
    panel.setAttribute('aria-hidden', media.matches ? 'true' : 'false');
    function form() { return root.querySelector('.pgg-shop__filter-form'); }
    // Price fields are text inputs because number inputs cannot display group separators.
    // FormData/AJAX and WooCommerce still receive canonical ASCII digits, without commas.
    function priceDigits(value) {
      return String(value == null ? '' : value)
        .replace(/[۰-۹]/g,function(c){return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(c));})
        .replace(/[٠-٩]/g,function(c){return String('٠١٢٣٤٥٦٧٨٩'.indexOf(c));})
        .replace(/[^0-9]/g,'').replace(/^0+(?=\d)/,'');
    }
    function formatPrice(input, preserveCaret) {
      var oldValue=input.value;
      var from = preserveCaret && typeof input.selectionStart === 'number' ? input.selectionStart : null;
      var raw=priceDigits(oldValue);
      var display=raw.replace(/\B(?=(\d{3})+(?!\d))/g,',');
      if(display===oldValue)return;
      var before=from===null?0:priceDigits(oldValue.slice(0,from)).length;
      input.value=display;
      if(from!==null && document.activeElement===input && input.setSelectionRange){
        var pos=0,seen=0;
        if(before){
          while(pos<display.length && seen<before){if(/[0-9]/.test(display.charAt(pos)))seen++;pos++;}
        }
        try{input.setSelectionRange(pos,pos);}catch(err){}
      }
    }
    function enhancePrices(scope) {
      if(!scope)return;
      scope.querySelectorAll('[data-pgg-price-input]').forEach(function(input){formatPrice(input,false);});
    }
    function notice(message, error) {
      if (!live) return;
      live.textContent = message || '';
      live.classList.toggle('pgg-shop__ajax-announcer--error', !!error);
    }
    function closeDrawer(focus) {
      closeOtherCombos(null);
      root.classList.remove('pgg-shop--filters-open');
      document.body.classList.remove('pgg-shop-filter-body-locked');
      openButton.setAttribute('aria-expanded','false');
      panel.setAttribute('aria-hidden', media.matches ? 'true' : 'false');
      if (window.location.hash === '#' + panel.id && window.history && window.history.replaceState) {
        window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
      }
      if (focus && media.matches && lastFocused && document.contains(lastFocused)) lastFocused.focus({preventScroll:true});
    }
    function openDrawer() {
      if (!media.matches) return;
      lastFocused = document.activeElement;
      root.classList.add('pgg-shop--filters-open');
      document.body.classList.add('pgg-shop-filter-body-locked');
      openButton.setAttribute('aria-expanded','true');
      panel.setAttribute('aria-hidden','false');
      var close = panel.querySelector('.pgg-shop__filters-close');
      if (close) close.focus({preventScroll:true});
    }
    // Native anchor fallback (#pgg-shop-filter-panel) keeps this usable even if
    // Perfmatters delays or blocks the larger shop-filter script.
    openButton.addEventListener('click',function(e) {
      e.preventDefault();
      if (root.classList.contains('pgg-shop--filters-open')) closeDrawer(true);
      else openDrawer();
    });
    // If the user opened the native fallback before JS was ready, preserve it.
    if (media.matches && window.location.hash === '#' + panel.id) openDrawer();
    root.addEventListener('click',function(e) {
      if (e.target.closest('[data-pgg-shop-close-filters]')) { e.preventDefault(); closeDrawer(true); }
    });
    document.addEventListener('keydown',function(e) {
      if (!root.classList.contains('pgg-shop--filters-open')) return;
      if (e.key === 'Escape') { e.preventDefault(); closeDrawer(true); return; }
      if (e.key !== 'Tab') return;
      var tabbable = Array.from(panel.querySelectorAll('a[href],button:not([disabled]),select:not([disabled]),input:not([disabled])')).filter(function(el) {return !!el.getClientRects().length;});
      if (!tabbable.length) return;
      if (e.shiftKey && document.activeElement === tabbable[0]) {e.preventDefault();tabbable[tabbable.length - 1].focus();}
      else if (!e.shiftKey && document.activeElement === tabbable[tabbable.length - 1]) {e.preventDefault();tabbable[0].focus();}
    });
    function responsive() {
      if (!media.matches) {closeDrawer(false);panel.setAttribute('aria-hidden','false');}
      else if (!root.classList.contains('pgg-shop--filters-open')) panel.setAttribute('aria-hidden','true');
    }
    if (media.addEventListener) media.addEventListener('change',responsive);
    else if (media.addListener) media.addListener(responsive);

    function formURL() {
      var next = new URL(window.location.href);
      var remove = [];
      next.searchParams.forEach(function(_,key) { if (isFilterKey(key)) remove.push(key); });
      remove.forEach(function(key) {next.searchParams.delete(key);});
      var fd = new FormData(form());
      fd.forEach(function(value,key) {
        if ((isFilterKey(key) || allowedAttribution.indexOf(key)!==-1) && typeof value === 'string' && value.trim()) {
          var submitted=(key==='pgg_shop_min'||key==='pgg_shop_max')?priceDigits(value):value.trim();
          if(submitted)next.searchParams.set(key,submitted);
        }
      });
      if (searchInput) {
        var text = (searchInput.value || '').trim();
        if (text.length >= 2) next.searchParams.set('pgg_shop_q',text);
        else next.searchParams.delete('pgg_shop_q');
      }
      next.searchParams.delete('pgg_page');
      return next;
    }
    /** Progressive enhancement of the EXISTING WooCommerce facet selects.
     * The native select remains the only submitted field, so the GET fallback and
     * AJAX filter URLs keep their original API and canonical taxonomy values.
     */
    function normalizeFacet(text) {
      return String(text||'').toLocaleLowerCase('fa-IR')
        .replace(/[يى]/g,'ی').replace(/ك/g,'ک')
        .replace(/[\u064B-\u065F\u0670\u0640\u200c]/g,'')
        .replace(/[٠-٩۰-۹]/g,function(c){var x=c.charCodeAt(0);return String(x>=0x6f0 ? x-0x6f0 : x-0x660);})
        .trim();
    }
    function enhanceFacets(scope) {
      if (!scope) return;
      scope.querySelectorAll('select[name^="pgg_shop_"]').forEach(function(select) {
        if (select._pggComboSync) {select._pggComboSync();return;}
        var field=select.closest('.pgg-shop__filter-field');
        if (!field) return;
        // The fallback <select> stays inside its original label; the enhanced
        // interactive combobox is a sibling, never nested in a <label>.
        var combo=document.createElement('div');combo.className='pgg-shop__combo';
        field.insertAdjacentElement('afterend',combo);
        // The select still submits its value; the duplicate visual label is
        // hidden only after enhancement to prevent overlap with the combobox.
        field.classList.add('pgg-shop__filter-field--enhanced');
        var id='pgg-shop-facet-'+(++comboSequence);
        var input=document.createElement('input');input.type='search';input.className='pgg-shop__combo-search';
        input.setAttribute('role','combobox');input.setAttribute('aria-autocomplete','list');
        input.setAttribute('aria-haspopup','listbox');input.setAttribute('aria-expanded','false');
        input.setAttribute('aria-controls',id);input.setAttribute('autocomplete','off');
        input.setAttribute('aria-label','جست‌وجو و انتخاب '+(field.querySelector('span')?.textContent||'فیلتر'));
        input.setAttribute('placeholder',(select.options.length ? select.options[0].textContent+' · ' : '')+'جست‌وجو…');
        var list=document.createElement('div');list.id=id;list.className='pgg-shop__combo-list';
        list.setAttribute('role','listbox');list.hidden=true;
        combo.appendChild(input);combo.appendChild(list);
        select.classList.add('pgg-shop__combo-native');select.tabIndex=-1;select.setAttribute('aria-hidden','true');
        select._pggComboRoot=combo;select._pggComboInput=input;
        var activeIndex=-1, items=[];
        function labelOfSelected(){return select.value && select.selectedOptions.length?select.selectedOptions[0].textContent:'';}
        function close(){list.hidden=true;input.setAttribute('aria-expanded','false');input.removeAttribute('aria-activedescendant');activeIndex=-1;}
        function mark(i){activeIndex=i;items.forEach(function(el,k){el.classList.toggle('is-active',k===i);});
          if(i>=0&&items[i]){
            input.setAttribute('aria-activedescendant',items[i].id);
            // Scroll ONLY the list, not the filter drawer or the entire page.
            var opt=items[i], above=opt.offsetTop-list.offsetTop, below=above+opt.offsetHeight;
            if(above<list.scrollTop)list.scrollTop=above;
            else if(below>list.scrollTop+list.clientHeight)list.scrollTop=below-list.clientHeight;
          }else input.removeAttribute('aria-activedescendant');
        }
        function choose(value){
          select.value=value;
          input.value=labelOfSelected();input.dataset.pggTyping='0';
          input.focus({preventScroll:true});close();select.dispatchEvent(new Event('change',{bubbles:true}));
        }
        function fitListInsidePanel(){
          // Inline list stays strictly inside its fieldset; the sidebar/drawer
          // owns outer scrolling. This prevents the dropdown escaping the card.
          var visual=window.visualViewport;
          var visibleBottom=visual ? visual.offsetTop+visual.height : window.innerHeight;
          var preferred=Math.max(104,Math.min(196,Math.floor((visual?visual.height:window.innerHeight)*0.29)));
          list.style.maxHeight=preferred+'px';
          var panelRect=panel.getBoundingClientRect(), inputRect=input.getBoundingClientRect();
          var room=Math.min(panelRect.bottom,visibleBottom)-inputRect.bottom-13;
          var needed=Math.min(preferred,128)-room;
          if(needed>0 && panel.scrollHeight>panel.clientHeight){
            panel.scrollTop+=Math.min(needed,panel.scrollHeight-panel.clientHeight-panel.scrollTop);
          }
        }
        function render(query){
          list.textContent='';items=[];activeIndex=-1;input.removeAttribute('aria-activedescendant');
          var needle=normalizeFacet(query);
          var options=Array.from(select.options).filter(function(o){return !o.disabled && (!needle || normalizeFacet(o.textContent).indexOf(needle)!==-1);});
          if (!needle) options=options.slice(0,26);
          if (!options.length){var empty=document.createElement('div');empty.className='pgg-shop__combo-empty';empty.textContent='گزینه‌ای پیدا نشد';list.appendChild(empty);}
          options.forEach(function(o,i){
            var btn=document.createElement('button');btn.type='button';btn.className='pgg-shop__combo-option';btn.id=id+'-'+i;
            btn.setAttribute('role','option');btn.setAttribute('aria-selected',o.selected?'true':'false');
            btn.textContent=o.textContent;btn.addEventListener('click',function(){choose(o.value);});
            list.appendChild(btn);items.push(btn);
          });
          if (!needle && select.options.length>26){var hint=document.createElement('div');hint.className='pgg-shop__combo-hint';hint.textContent='برای مشاهده گزینه‌های بیشتر نام آن را تایپ کنید';list.appendChild(hint);}
          list.hidden=false;input.setAttribute('aria-expanded','true');
          fitListInsidePanel();
        }
        input.addEventListener('focus',function(){closeOtherCombos(combo);render('');});
        input.addEventListener('input',function(){input.dataset.pggTyping='1';render(input.value);});
        input.addEventListener('keydown',function(e){
          if(e.key==='Escape'){e.preventDefault();close();input.dataset.pggTyping='0';input.value=labelOfSelected();return;}
          if(e.key==='ArrowDown'||e.key==='ArrowUp'){
            e.preventDefault();if(list.hidden)render('');if(!items.length)return;
            mark(e.key==='ArrowDown' ? Math.min(items.length-1,activeIndex+1) : (activeIndex<0?items.length-1:Math.max(0,activeIndex-1)));return;
          }
          if(e.key==='Enter'&&!list.hidden){e.preventDefault();if(activeIndex>=0&&items[activeIndex])items[activeIndex].click();else if(items.length===1)items[0].click();}
        });
        select._pggComboSync=function(){
          var block=select.closest('fieldset');
          if(block)block.hidden=select.options.length<=1;
          if(document.activeElement!==input || input.dataset.pggTyping!=='1') input.value=labelOfSelected();
          if(!list.hidden)render(input.dataset.pggTyping==='1'?input.value:'');
        };
        select._pggComboClose=close;
        select._pggComboSync();
      });
    }
    function closeOtherCombos(keep){
      root.querySelectorAll('select.pgg-shop__combo-native').forEach(function(sel){
        if(!keep || keep!==sel._pggComboRoot){
          if(sel._pggComboClose)sel._pggComboClose();
          var entry=sel._pggComboInput;
          if(entry && entry.dataset.pggTyping==='1'){entry.dataset.pggTyping='0';entry.value=sel.value&&sel.selectedOptions.length?sel.selectedOptions[0].textContent:'';}
        }
      });
    }
    document.addEventListener('pointerdown',function(e){
      if(!root.contains(e.target))closeOtherCombos(null);
      else if(!e.target.closest('.pgg-shop__combo'))closeOtherCombos(null);
    });
    enhanceFacets(form());
    enhancePrices(form());
    function skeleton() {
      var result = root.querySelector('.pgg-shop__results');
      if (!result) return;
      result.setAttribute('aria-busy','true');
      result.classList.add('pgg-shop__results--loading');
      if (!result.querySelector('.pgg-shop__skeleton')) {
        var el=document.createElement('div');el.className='pgg-shop__skeleton';el.setAttribute('aria-hidden','true');
        for(var i=0;i<8;i++) {
          var card=document.createElement('div');card.className='pgg-shop__skeleton-card';
          card.innerHTML='<span class="pgg-shop__skeleton-media"></span><span class="pgg-shop__skeleton-line"></span><span class="pgg-shop__skeleton-line short"></span><span class="pgg-shop__skeleton-price"></span>';
          el.appendChild(card);
        }
        result.appendChild(el);
      }
      if (!result.querySelector('.pgg-shop__loading-indicator')) {
        var indicator=document.createElement('div');
        indicator.className='pgg-shop__loading-indicator';
        indicator.setAttribute('role','status');
        indicator.innerHTML='<span class="pgg-shop__progress-spinner" aria-hidden="true"></span><span>در حال به‌روزرسانی محصولات…</span>';
        result.appendChild(indicator);
      }
    }
    function clearSkeleton() {
      root.querySelectorAll('.pgg-shop__skeleton,.pgg-shop__loading-indicator').forEach(function(el){el.remove();});
      var result=root.querySelector('.pgg-shop__results');
      if (result){result.classList.remove('pgg-shop__results--loading');result.removeAttribute('aria-busy');}
    }
    function replaceHtml(target, newRoot, selector, mode) {
      var a=target.querySelector(selector), b=newRoot.querySelector(selector);
      if (!a) return;
      if (!b){if(mode==='optional')a.remove();return;}
      a.innerHTML=b.innerHTML;
    }
    function synchronizeForm(newRoot, keepFocused) {
      var newForm=newRoot.querySelector('.pgg-shop__filter-form');
      var oldForm=form();
      if (!newForm || !oldForm) return;
      var active=document.activeElement;
      // Never replace focused controls while a user is typing/selecting in the drawer.
      // Keep the price field mounted during debounced AJAX requests on desktop too.
      // Replacing a focused text field would drop the caret and interrupt typing.
      if ((keepFocused || (active && active.matches('[data-pgg-price-input]'))) && active && oldForm.contains(active)) {
        ['pgg_shop_q','pgg_shop_pet','pgg_shop_type','pgg_shop_sort'].forEach(function(key){
          var incoming=newForm.querySelector('input[type="hidden"][name="'+key+'"]');
          var old=oldForm.querySelector('input[type="hidden"][name="'+key+'"]');
          if (!incoming && old) old.remove();
          else if (incoming && old) old.value=incoming.value;
          else if (incoming) oldForm.appendChild(incoming.cloneNode(true));
        });
        // Replace the complete option set (not just disabled flags): a facet
        // option that became unavailable must disappear immediately on AJAX.
        newForm.querySelectorAll('select').forEach(function(fresh){
          var existing=Array.prototype.find.call(oldForm.querySelectorAll('select'),function(el){return el.name===fresh.name;});
          if (!existing)return;
          existing.innerHTML=fresh.innerHTML;
          if(existing._pggComboSync)existing._pggComboSync();
        });
        // Reconcile changed specialist attribute fields when they are not focused.
        // This can happen when an attribute with zero results disappears.
        oldForm.querySelectorAll('[data-pgg-attribute-role]').forEach(function(fieldset){
          if(fieldset.contains(active))return;
          var sel=fieldset.querySelector('select');
          if(sel && !newForm.querySelector('select[name="'+sel.name+'"]')) fieldset.remove();
        });
        newForm.querySelectorAll('[data-pgg-attribute-role]').forEach(function(fieldset){
          var sel=fieldset.querySelector('select');
          if(sel && !oldForm.querySelector('select[name="'+sel.name+'"]')){
            var actions=oldForm.querySelector('.pgg-shop__filter-actions');
            oldForm.insertBefore(fieldset.cloneNode(true),actions);
          }
        });
        enhanceFacets(oldForm);
        enhancePrices(oldForm);
        return;
      }
      var scroll=panel.scrollTop;
      oldForm.innerHTML=newForm.innerHTML;
      enhanceFacets(oldForm);
      enhancePrices(oldForm);
      panel.scrollTop=scroll;
    }
    function updateView(html, count, nextUrl, preserveOpen) {
      var doc=new DOMParser().parseFromString(html,'text/html');
      var next=doc.querySelector('[data-pgg-shop]');
      if (!next || !next.querySelector('.pgg-shop__results')) throw Error('ساختار پاسخ فروشگاه معتبر نیست.');
      // Keep the live result container and its MutationObserver connected to the +/- cart engine.
      var results=root.querySelector('.pgg-shop__results');
      var fresh=next.querySelector('.pgg-shop__results');
      if (results && fresh) {
        // Retain the same result root so the quantity engine's observer stays attached.
        results.innerHTML=fresh.innerHTML;
        document.dispatchEvent(new CustomEvent('pgg_home_shop_cards_updated', {
          detail: {root: results, source: 'ajax-filter'}
        }));
      }
      var main=root.querySelector('.pgg-shop__main');
      replaceHtml(root,next,'.pgg-shop__sort-header');
      replaceHtml(root,next,'.pgg-shop__sort');
      var chips=root.querySelector('.pgg-shop__active-filters');
      var newChips=next.querySelector('.pgg-shop__active-filters');
      if (chips && newChips) chips.innerHTML=newChips.innerHTML;
      else if (chips && !newChips) chips.remove();
      else if (!chips && newChips && main && results) main.insertBefore(newChips.cloneNode(true),results);
      var pages=root.querySelector('.pgg-shop__pages'), newPages=next.querySelector('.pgg-shop__pages');
      if (pages && newPages)pages.innerHTML=newPages.innerHTML;
      else if (pages && !newPages)pages.remove();
      else if (!pages && newPages && main)main.appendChild(newPages.cloneNode(true));
      replaceHtml(root,next,'.pgg-shop__pet-pills');
      // Pet-specific guidance is optional; it must appear/disappear on AJAX pet switches.
      var guide=root.querySelector('.pgg-shop__pet-guide');
      var newGuide=next.querySelector('.pgg-shop__pet-guide');
      if(guide && newGuide)guide.replaceWith(newGuide.cloneNode(true));
      else if(guide && !newGuide)guide.remove();
      else if(!guide && newGuide){var strip=root.querySelector('.pgg-shop__type-strip');if(strip)strip.parentNode.insertBefore(newGuide.cloneNode(true),strip);}
      replaceHtml(root,next,'.pgg-shop__type-strip');
      var toggle=next.querySelector('[data-pgg-shop-open-filters]');
      if (toggle)openButton.textContent=toggle.textContent;
      synchronizeForm(next,preserveOpen);
      var refreshedSearch = next.querySelector('[data-pgg-shop-query-form]');
      if (searchForm && refreshedSearch) {
        searchForm.action = refreshedSearch.action;
        searchForm.querySelectorAll('input[type="hidden"]').forEach(function (facet) { facet.remove(); });
        refreshedSearch.querySelectorAll('input[type="hidden"]').forEach(function (facet) { searchForm.appendChild(facet.cloneNode(true)); });
        var refreshed = refreshedSearch.querySelector('input[name="pgg_shop_q"]');
        if (searchInput && refreshed && document.activeElement!==searchInput) searchInput.value=refreshed.value;
      }
      root.setAttribute('data-shop-result-count',String(count));
      successfulQuery=nextUrl.searchParams.get('pgg_shop_q')||'';
      // Products are changed, not the core cart state; the quantity script observer repaints new cards.
      if (results) results.removeAttribute('aria-busy');
      notice(locale(count)+' محصول موجود',false);
      if (window.PGGHomeCartState && window.PGGHomeCartState.loaded) {
        document.dispatchEvent(new CustomEvent('pgg_home_cart_updated',{detail:window.PGGHomeCartState}));
      }
    }
    function request(next, historyMode, keepOpen, isPage, isNewSearch) {
      clearTimeout(timer);
      var endpoint=cfg.endpoint || '/wp-admin/admin-ajax.php';
      var serialNow=++serial;
      if (controller)controller.abort();
      controller=new AbortController();
      var requestController=controller, timedOut=false;
      var deadline=setTimeout(function(){timedOut=true;requestController.abort();},15000);
      busy=true; skeleton();
      notice('در حال دریافت محصولات…',false);
      var params=new URLSearchParams();
      params.set('action',cfg.action || 'pgg_home_shop_filter');
      params.set('base',originBase);
      params.set('per_page',root.getAttribute('data-shop-per-page') || '12');
      params.set('title',root.getAttribute('data-shop-title') || 'فروشگاه گوگولی');
      var scopedTag=root.getAttribute('data-shop-scope-tag') || '';
      if(scopedTag) params.set('scope_tag',scopedTag);
      if(root.getAttribute('data-shop-scope-amazing')==='1') params.set('scope_amazing','1');
      if (isNewSearch && (next.searchParams.get('pgg_shop_q')||'').trim().length>=2 && (next.searchParams.get('pgg_shop_q')||'')!==successfulQuery) {
        params.set('pgg_shop_search_track','1');
      }
      next.searchParams.forEach(function(value,key){if(isFilterKey(key)||key==='pgg_hb_pet'||key==='pgg_hb_scope'||allowedAttribution.indexOf(key)!==-1)params.set(key,value);});
      fetch(endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',signal:requestController.signal,
        headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','X-Requested-With':'XMLHttpRequest'},body:params.toString()
      }).then(function(r){if(!r.ok){var error=Error('HTTP '+r.status);error.status=r.status;throw error;}return r.json().then(function(d){if(!r.ok||!d.success||!d.data||typeof d.data.html!=='string')throw Error(d.data&&d.data.message||'نتایج دریافت نشد');return d.data;});})
      .then(function(data){
        if(serialNow!==serial)return;
        updateView(data.html,data.count,next,keepOpen);
        if(historyMode==='push')history.pushState({pggShop:true},'',next.href);
        if(isPage){var box=root.querySelector('.pgg-shop__main');if(box){var y=box.getBoundingClientRect().top+window.scrollY-90;window.scrollTo({top:Math.max(0,y),behavior:'auto'});}}
      }).catch(function(err){
        if(serialNow!==serial)return;
        if(timedOut){notice('دریافت محصولات طول کشید؛ دوباره تلاش کنید.',true);return;}
        if(err.name==='AbortError')return;
        // Do not turn an overloaded endpoint into a second expensive request.
        if(err.status===429 || err.status===503){notice('فروشگاه شلوغ است؛ چند لحظه دیگر دوباره تلاش کنید.',true);return;}
        // The regular shop URL is authoritative. If admin-ajax fails (hosting,
        // security plugin, PHP timeout, or malformed JSON), recover transparently
        // from the same working GET route instead of leaving stale results.
        return fetch(next.href, {method:'GET',credentials:'same-origin',cache:'no-store',signal:requestController.signal,
          headers:{'Accept':'text/html'}}).then(function(response){
            if(!response.ok)throw Error('Regular catalog request failed');
            return response.text();
          }).then(function(html){
            if(serialNow!==serial)return;
            var doc=new DOMParser().parseFromString(html,'text/html');
            var refreshed=doc.querySelector('[data-pgg-shop]');
            if(!refreshed || !refreshed.querySelector('.pgg-shop__results'))throw Error('Regular catalog markup missing');
            var total=refreshed.getAttribute('data-shop-result-count');
            updateView(html,total === null ? 0 : Number(total),next,keepOpen);
            if(historyMode==='push')history.pushState({pggShop:true},'',next.href);
            if(isPage){var box=root.querySelector('.pgg-shop__main');if(box){window.scrollTo({top:Math.max(0,box.getBoundingClientRect().top+window.scrollY-90),behavior:'auto'});}}
          }).catch(function(fallbackError){
            if(serialNow!==serial)return;
            if(timedOut){notice('دریافت محصولات طول کشید؛ دوباره تلاش کنید.',true);return;}
            if(fallbackError.name==='AbortError')return;
            // Final progressive-enhancement fallback: open the known-working URL.
            window.location.assign(next.href);
          });
      }).finally(function(){
        clearTimeout(deadline);
        if(serialNow!==serial)return;
        busy=false;clearSkeleton();
      });
    }
    // Search analytics use the existing Smart Search endpoint; UTM bridge owns
    // standard product_click, never submit an unsupported search_* journey event.
    function searchMetric(path, data) {
      if (!cfg.searchRest || !data || !data.q || !data.product_id) return;
      var json=JSON.stringify(data);
      try {if (navigator.sendBeacon && navigator.sendBeacon(cfg.searchRest+path,new Blob([json],{type:'application/json'}))) return;} catch(e){}
      fetch(cfg.searchRest+path,{method:'POST',credentials:'same-origin',keepalive:true,headers:{'Content-Type':'application/json'},body:json}).catch(function(){});
    }
    var lastClick=''; var lastClickAt=0;
    root.addEventListener('click',function(e){
      var a=e.target.closest&&e.target.closest('a[data-pgg-action="product"][data-product-id]');
      if (!a) return;
      var q=(new URL(location.href)).searchParams.get('pgg_shop_q')||'';
      if (!q) return;
      var id=Number(a.getAttribute('data-product-id')||0);
      if (!id) return;
      var key=q+':'+id,at=Date.now();if(lastClick===key&&at-lastClickAt<850)return;
      lastClick=key;lastClickAt=at;
      searchMetric('/click',{q:q,product_id:id,pet:(new URL(location.href)).searchParams.get('pgg_shop_pet')||'',device:media.matches?'mobile':'desktop'});
    },{capture:true,passive:true});
    // Only confirmed WooCommerce changes are counted as search-assisted carts.
    document.addEventListener('pgg_home_cart_success',function(e){
      var d=e.detail||{},pid=Number(d.product_id)||0;
      if(!pid || Number(d.delta)<=0)return;
      var q=(new URL(location.href)).searchParams.get('pgg_shop_q')||'';
      if(q)searchMetric('/cart',{q:q,product_id:pid,pet:(new URL(location.href)).searchParams.get('pgg_shop_pet')||'',device:media.matches?'mobile':'desktop'});
    });
    function maybeLink(link) {
      if (!link || !link.href || !link.closest('.pgg-shop__pet-pills,.pgg-shop__type-strip,.pgg-shop__sort,.pgg-shop__active-filters,.pgg-shop__pages,.pgg-shop__filter-actions,.pgg-shop__empty'))return null;
      var next=new URL(link.href,location.href);
      var base=new URL(originBase,location.href);
      if (next.origin!==location.origin || next.pathname!==base.pathname)return null;
      return next;
    }
    root.addEventListener('click',function(e){
      if (e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
      if(!ajaxEnabled) return;
      var link=e.target.closest&&e.target.closest('a[href]');
      // v2.7.14: Quick pet/type/sale navigation must use the canonical GET
      // page. The AJAX replacement can otherwise show stale product cards or
      // stale selected pills after a category/type switch. Native navigation
      // refreshes both the WooCommerce result query and all visible facets.
      // Do NOT preventDefault: preserve attribution, browser history, and
      // built-in keyboard/open-in-new-tab behavior without extra requests.
      if (link && link.closest('.pgg-shop__pet-pills,.pgg-shop__type-strip')) return;
      var next=maybeLink(link);
      if(!next)return;
      e.preventDefault();
      var opened=root.classList.contains('pgg-shop--filters-open');
      if(opened)closeDrawer(false);
      request(next,'push',false,!!link.closest('.pgg-shop__pages'));
    });
    // Search uses the canonical, already-working GET shop route. Avoid the
    // expensive admin-ajax render and prevent a request on every keystroke.
    if (searchForm) searchForm.addEventListener('submit',function(e){
      e.preventDefault();
      clearTimeout(timer);
      if (controller) controller.abort();
      var next=formURL();
      closeDrawer(false);
      window.location.assign(next.href);
    });
    root.addEventListener('submit',function(e){
      if (!e.target.matches('.pgg-shop__filter-form'))return;
      if(!ajaxEnabled)return;
      e.preventDefault();
      var next=formURL();
      closeDrawer(false);
      request(next,'push',false,false);
    });
    root.addEventListener('change',function(e){
      if(!ajaxEnabled || !e.target.closest('.pgg-shop__filter-form'))return;
      if(!e.target.matches('select,input[type="checkbox"]'))return;
      clearTimeout(timer);
      timer=setTimeout(function(){request(formURL(),'push',root.classList.contains('pgg-shop--filters-open'),false);},160);
    });
    root.addEventListener('input',function(e){
      if(!e.target.matches('[data-pgg-price-input]') || !e.target.closest('.pgg-shop__filter-form'))return;
      formatPrice(e.target,true);
      if(!ajaxEnabled)return;
      clearTimeout(timer);
      timer=setTimeout(function(){request(formURL(),'push',root.classList.contains('pgg-shop--filters-open'),false);},850);
    });
    // Native GET fallback also submits clean numeric values when JavaScript runs
    // but AJAX is unavailable. Without JavaScript PHP parses grouped input too.
    root.addEventListener('submit',function(e){
      if(ajaxEnabled || !e.target.matches('.pgg-shop__filter-form'))return;
      e.target.querySelectorAll('[data-pgg-price-input]').forEach(function(el){el.value=priceDigits(el.value);});
    },true);
    window.addEventListener('popstate',function(){
      // Restores filters and results without a reload on Back/Forward.
      if(!ajaxEnabled)return;
      closeDrawer(false);
      request(new URL(location.href),'none',false,false);
    });
  }
  function start(){document.querySelectorAll('[data-pgg-shop]').forEach(boot);}
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();
