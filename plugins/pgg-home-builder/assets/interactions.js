/* Home Builder 1.9.1 — progressive enhancement. Initial products stay server-rendered for SEO. */
(function(){
 'use strict';
 var cfg=window.PGGHomeV14||{};
 // Share a two-request budget across home sections; rapid pet changes cancel queued work.
 var productJobs=[], runningProducts=0;
 function fetchProducts(url,options){
   return new Promise(function(resolve,reject){
     var started=false,signal=options.signal;
     function aborted(){var error=new Error('Request cancelled');error.name='AbortError';return error;}
     var job={start:function(){
       started=true;
       if(signal)signal.removeEventListener('abort',cancel);
       if(signal&&signal.aborted){reject(aborted());return;}
       runningProducts++;
       Promise.resolve().then(function(){return fetch(url,options);})
        .then(function(r){if(!r.ok)throw Error('HTTP '+r.status);return r.json();})
        .then(resolve,reject).finally(function(){runningProducts--;pumpProducts();});
     }};
     function cancel(){
       if(started)return;
       var index=productJobs.indexOf(job);if(index!==-1)productJobs.splice(index,1);
       if(signal)signal.removeEventListener('abort',cancel);
       reject(aborted());
     }
     if(signal&&signal.aborted){reject(aborted());return;}
     if(signal)signal.addEventListener('abort',cancel,{once:true});
     productJobs.push(job);pumpProducts();
   });
 }
 function pumpProducts(){while(runningProducts<2&&productJobs.length)productJobs.shift().start();}
 var globalPet=(document.getElementById('pgg-home')||{}).dataset?.pggHomeContext||'all';
 globalPet=globalPet==='dogs'||globalPet==='cat'?globalPet:'';
 // Last successful sort on the home page, used by category/brand/tag links
 // outside product sections. Do not persist it across unrelated visits.
 var latestHomeSort=null;
 var validSorts={views:1,bestselling:1,price_asc:1,price_desc:1,newest:1};
 var wcSorts={bestselling:'popularity',price_asc:'price',price_desc:'price-desc',newest:'date'};
 // Recover a user-selected sort after native (non-AJAX) tab navigation/reload.
 try{new URL(location.href).searchParams.forEach(function(v,k){
   if(/^pgg_sort_(campaign|amazing|bulk|economic|accessories|latest)$/.test(k)&&validSorts[v])latestHomeSort=v;
 });}catch(e){}
 function withHomeSort(base,sort){
   if(!validSorts[sort])return base;
   var u=new URL(base,location.href);
   ['orderby','pgg_shop_sort','pgg_hb_sort','pgg_hb_stock'].forEach(function(k){u.searchParams.delete(k);});
   u.searchParams.set('pgg_hb_stock','1');
   // Keep custom PGG shop UI and native WooCommerce templates consistent.
   u.searchParams.set('pgg_shop_sort',sort);
   if(wcSorts[sort])u.searchParams.set('orderby',wcSorts[sort]);
   else if(sort==='views')u.searchParams.set('pgg_hb_sort','views');
   return u.href;
 }
 function makeSkeleton(count){
   var cells='';for(var i=0;i<count;i++)cells+='<div class="pgg-home__skeleton-card"><div class="pgg-home__skeleton-photo"></div><div class="pgg-home__skeleton-line"></div><div class="pgg-home__skeleton-line short"></div></div>';
   return '<div class="pgg-home__product-grid pgg-home__skeleton-grid" aria-hidden="true">'+cells+'</div><span class="pgg-home__loading-announcement" role="status"><i class="pgg-home__progress-spinner" aria-hidden="true"></i>در حال دریافت محصولات…</span>';
 }
 document.querySelectorAll('.pgg-home__products').forEach(function(section){
   var results=section.querySelector('[data-pgg-product-results]');if(!results)return;
   var current=null,request=0,committed=results.innerHTML;
   function active(name){return section.querySelector('['+name+'][aria-current="true"]');}
   function getVal(el,name,def){var v=el&&el.getAttribute(name);return v!==null?v:(active(name)?active(name).getAttribute(name):def);}
   var sectionName=section.id.replace('pgg-section-','');
   function selectedValue(attr,def){var el=active(attr);return el ? el.getAttribute(attr) : def;}
   function catalogUrl(base,sort,pet){
     var u=new URL(withHomeSort(base||'/shop/',sort),location.href);
     ['pgg_hb_pet','pgg_hb_scope'].forEach(function(k){u.searchParams.delete(k);});
     if(pet)u.searchParams.set('pgg_hb_pet',pet);
     if(sectionName==='economic'||sectionName==='accessories')u.searchParams.set('pgg_hb_scope',sectionName);
     return u.href;
   }
   function syncCatalogLinks(sort,pet){
     section.querySelectorAll('[data-pgg-catalog-link]').forEach(function(link){
       link.href=catalogUrl(link.getAttribute('data-pgg-catalog-base'),sort,pet);
     });
   }
   syncCatalogLinks(selectedValue('data-pgg-sort-value',section.getAttribute('data-pgg-default-sort')||'newest'),globalPet||selectedValue('data-pgg-pet',''));
   function select(tab, forcedPet){
     if(!cfg.restProducts)return;
     if(current)current.abort();
     var controller=window.AbortController?new AbortController():null;current=controller;
     var sort=getVal(tab,'data-pgg-sort-value',section.getAttribute('data-pgg-default-sort')||'newest');
     var pet=typeof forcedPet==='string' ? forcedPet : (globalPet || getVal(tab,'data-pgg-pet',''));
     var ticket=++request;
     var previous=results.innerHTML;
     var cardCount=results.querySelectorAll('.pgg-home__product').length||4;
     results.setAttribute('aria-busy','true');results.innerHTML=makeSkeleton(Math.min(12,cardCount));
     var url=new URL(cfg.restProducts,location.href);url.searchParams.set('section',sectionName);url.searchParams.set('sort',sort);if(pet)url.searchParams.set('pet',pet);
     if(section.closest('.pgg-home--light'))url.searchParams.set('presentation','light');
     var timer=null;
     if(controller)timer=setTimeout(function(){controller.abort();},12000);
     fetchProducts(url.toString(),{credentials:'same-origin',cache:'no-store',signal:controller?controller.signal:undefined})
      .then(function(data){
        if(ticket!==request)return;
        if(typeof data.html!=='string')throw Error('invalid result');
        results.innerHTML=data.html;committed=data.html;
        results.setAttribute('aria-busy','false');
        // Hide irrelevant rows in dog/cat mode, but leave DOM intact for instant switching back.
        section.hidden=!!(globalPet && data.count===0);
        ['data-pgg-sort-value','data-pgg-pet'].forEach(function(attr){
          if(!tab || !tab.hasAttribute(attr))return;
          section.querySelectorAll('['+attr+']').forEach(function(el){el.removeAttribute('aria-current');if(el===tab)el.setAttribute('aria-current','true');});
        });
        if(typeof forcedPet==='string'){
          section.querySelectorAll('[data-pgg-pet]').forEach(function(el){
            if(el.getAttribute('data-pgg-pet')===forcedPet)el.setAttribute('aria-current','true');
            else el.removeAttribute('aria-current');
          });
        }
        syncCatalogLinks(sort,pet);
        latestHomeSort=sort;
        // Shared pet preference for Smart Search; no personal customer information.
        if(tab && tab.hasAttribute('data-pgg-pet')){
          try{ if(pet==='cat'||pet==='dogs'||pet==='birds')localStorage.setItem('pgg_home_pet',pet);else localStorage.removeItem('pgg_home_pet'); }catch(e){}
        }
        if(typeof forcedPet!=='string'){
          var here=new URL(location.href);here.searchParams.set('pgg_sort_'+sectionName,sort);
          if(sectionName==='latest'||sectionName==='bulk'||sectionName==='economic'||sectionName==='accessories'){
            if(pet)here.searchParams.set('pgg_pet_'+sectionName,pet);
            else here.searchParams.delete('pgg_pet_'+sectionName);
          }
          history.replaceState(history.state,'',here.pathname+here.search+here.hash);
        }
      }).catch(function(err){
        if(ticket!==request)return;
        results.innerHTML=committed||previous;
        results.setAttribute('aria-busy','false');
        if(err.name==='AbortError'&&controller&&current!==controller)return;
        var note=document.createElement('p');note.className='pgg-home__load-error';note.setAttribute('role','alert');
        note.textContent='ارتباط با فروشگاه برقرار نشد؛ محصولات قبلی همچنان قابل مشاهده‌اند. برای تلاش دوباره همین تب را انتخاب کنید.';
        results.prepend(note);
      }).finally(function(){if(timer)clearTimeout(timer);if(current===controller)current=null;});
   }
   section.addEventListener('pgg:home-context-change',function(event){
     var newPet=event.detail&&event.detail.pet;
     globalPet=newPet==='dogs'||newPet==='cat'?newPet:'';
     // Preserve each row's selected sort while re-querying with the shared pet.
     select(null,globalPet);
   });
   section.addEventListener('click',function(evt){
     var a=evt.target.closest&&evt.target.closest('[data-pgg-sort-value],[data-pgg-pet]');
     if(!a||evt.defaultPrevented||evt.ctrlKey||evt.metaKey||evt.shiftKey||evt.altKey||evt.button!==0||!cfg.restProducts)return;
     evt.preventDefault();select(a);
   });
 });
 // Ordinary navigation from Home Builder must also preserve the chosen sort.
 // This covers card-based category links, brand links, the bulk campaign tag,
 // and catalogue CTA links. Never rewrite product links or external URLs.
 document.addEventListener('click',function(evt){
   if(evt.defaultPrevented||evt.button!==0||evt.ctrlKey||evt.metaKey||evt.shiftKey||evt.altKey)return;
   var link=evt.target.closest&&evt.target.closest('a[href]');
   if(!link||link.hasAttribute('download')||link.getAttribute('target')==='_blank')return;
   if(link.hasAttribute('data-pgg-sort-value')||link.hasAttribute('data-pgg-pet'))return;
   if(!document.querySelector('.pgg-home__products'))return;
   var section=link.closest('.pgg-home__products');
   var selected=section&&section.querySelector('[data-pgg-sort-value][aria-current="true"]');
   var sort=selected ? selected.getAttribute('data-pgg-sort-value') : (section ? section.getAttribute('data-pgg-default-sort') : latestHomeSort);
   if(!validSorts[sort])return;
   var target;try{target=new URL(link.href,location.href);}catch(e){return;}
   if(target.origin!==location.origin)return;
   // Only real catalogues and explicit catalogue CTAs carry ordering.
   var isCatalog=/(?:^|\/)(?:shop|product-category|product-tag|brands|product-brand)(?:\/|$)/i.test(target.pathname);
   if(!isCatalog&&!link.hasAttribute('data-pgg-catalog-link'))return;
   link.href=withHomeSort(target.href,sort);
 },true);
 var block=document.querySelector('[data-pgg-orders]');
 if(!block)return;
 var list=block.querySelector('[data-pgg-orders-list]');if(!list)return;
 if(!cfg.adminAjax){list.textContent='تاریخچه خرید در حساب کاربری در دسترس است.';return;}
 function node(tag,value){var el=document.createElement(tag);el.textContent=value==null?'':String(value);return el;}
 function ordersError(){list.textContent='دریافت محصولات خریداری‌شده ممکن نشد. از تاریخچه سفارش‌ها استفاده کنید.';}
 function ordersLogin(){
   list.textContent='';
   var message=document.createElement('div');message.className='pgg-home__orders-guest';
   message.appendChild(node('p','برای مشاهده خریدهای قبلی وارد حساب کاربری شوید.'));
   var account=block.querySelector('.pgg-home__view-all');
   var login=node('a','ورود / عضویت');
   login.className='pgg-home__purchased-action pgg-home__login-link';
   login.href=account&&account.href?account.href:'/my-account/';
   message.appendChild(login);list.appendChild(message);
 }
 var ordersLoaded=false;
 function loadOrders(){
  if(ordersLoaded)return;
  ordersLoaded=true;
  var endpoint=new URL(cfg.adminAjax,location.href);endpoint.searchParams.set('action','pgg_home_orders');
  fetch(endpoint.toString(),{credentials:'same-origin',cache:'no-store'})
   .then(function(r){if(!r.ok)throw Error('orders HTTP '+r.status);return r.json();})
   .then(function(json){
    if(!json||!json.success||!json.data)throw Error('private purchases unavailable');
    if(json.data.auth_required){ordersLogin();return;}
    var products=Array.isArray(json.data.products)?json.data.products:[];
    list.textContent='';
    if(!products.length){list.textContent='هنوز محصولی از سفارش‌های موفق قبلی برای نمایش ندارید.';return;}
    products.forEach(function(p){
     var article=document.createElement('article');article.className='pgg-home__purchased-product';
     var link=node('a','');link.className='pgg-home__purchased-link';link.href=p.url||'#';
     var image=document.createElement('img');image.src=p.image||'';image.alt=p.name||'';image.loading='lazy';image.decoding='async';
     var name=node('strong',p.name||'محصول');
     link.append(image,name);
     var price=node('span',p.price||'');price.className='pgg-home__purchased-price';
     var action=node('a',p.can_add?'افزودن به سبد':(p.available?'مشاهده محصول':'ناموجود'));
     action.className='pgg-home__purchased-action';
     action.href=(p.can_add && p.add_url)?p.add_url:(p.url||'#');
     if(!p.available)action.classList.add('is-unavailable');
     article.append(link,price,action);list.append(article);
    });
   }).catch(ordersError);
 }
 // Avoid an unnecessary WordPress AJAX request for visitors who never reach this section.
 if('IntersectionObserver' in window){
   var ordersObserver=new IntersectionObserver(function(entries){
     if(entries.some(function(entry){return entry.isIntersecting;})){
       ordersObserver.disconnect();
       loadOrders();
     }
   },{rootMargin:'200px 0px'});
   ordersObserver.observe(block);
 }else{loadOrders();}
})();
