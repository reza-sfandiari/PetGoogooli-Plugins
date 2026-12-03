/* Home Builder → UTM Tracker v2.48 bridge. Never invent new Tracker event names. */
(function(){
 'use strict';
 var cfg=window.PGGHomeJourneySettings||{};
 // UTM Tracker owns all journey event writes on a shared installation.
 // Keep Home Builder's local first-touch/action cookies for its legacy order metadata.
 var trackerOwnsEvents=!!cfg.nativeTracker;
 if(!cfg.endpoint) return;
 var allow=Object.create(null);
 (Array.isArray(cfg.supported)?cfg.supported:['category_click','product_click','product_view','cart_intent','cart_add','checkout_start']).forEach(function(event){allow[event]=1;});
 var mem=Object.create(null);
 function cookie(name){var m=document.cookie.match(new RegExp('(?:^|; )'+name+'=([^;]*)'));try{return m?decodeURIComponent(m[1]):'';}catch(e){return '';}}
 function setCookie(name,value,age){document.cookie=name+'='+encodeURIComponent(value)+'; Path=/; Max-Age='+age+'; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');}
 function uuid(){
   if(window.crypto&&crypto.randomUUID)return crypto.randomUUID().replace(/-/g,'');
   if(window.crypto&&crypto.getRandomValues){var a=new Uint8Array(16);crypto.getRandomValues(a);return Array.prototype.map.call(a,function(n){return n.toString(16).padStart(2,'0');}).join('');}
   return 'hb'+Date.now().toString(36)+Math.random().toString(36).slice(2,12);
 }
 function id(name,ttl){var v=cookie(name);if(!/^[A-Za-z0-9_-]{8,90}$/.test(v))v=uuid();setCookie(name,v,ttl);return v;}
 var ownVisitor=id('pgg_hb_vid',31536000);
 var ownSession=id('pgg_hb_sid',1800);
 // Existing Tracker identity can be mapped by its maintainers without changing attribution.
 var identity=window.PGGJourney&&window.PGGJourney.identity||{};
 var visitor=(identity.visitor_id||identity.visitorId||ownVisitor);
 var session=(identity.session_id||identity.sessionId||ownSession);
 visitor=String(visitor).slice(0,90);session=String(session).slice(0,90);
 function origin(ref){try{return new URL(ref,location.href).origin;}catch(e){return '';}}
 function utms(){var p=new URLSearchParams(location.search);var source=p.get('utm_source')||'';var medium=p.get('utm_medium')||'';var campaign=p.get('utm_campaign')||'';var external=!!document.referrer&&origin(document.referrer)!==location.origin;
   // Never treat legacy internal marketing UTM links as a new source.
   if(!external&&document.referrer)return null;
   if(!source&&!external)return null;
   return {source:String(source||'referral').slice(0,120),medium:String(medium||'').slice(0,120),campaign:String(campaign||'').slice(0,120),referrer:external?(function(){try{var r=new URL(document.referrer);return (r.origin+r.pathname).slice(0,160);}catch(e){return '';}})():'',landing:location.pathname.slice(0,160)};
 }
 var incoming=utms();
 if(!cookie('pgg_hb_first'))setCookie('pgg_hb_first',JSON.stringify(incoming||{source:'direct',landing:location.pathname.slice(0,160)}),31536000);
 if(incoming)setCookie('pgg_hb_last',JSON.stringify(incoming),31536000);
 function send(event,objectId,extras){
   if(trackerOwnsEvents||!allow[event])return;
   var key=event+':'+(objectId||0),time=Date.now();
   var verified=!!(extras&&extras.verifiedCartChange);
   if(!verified&&mem[key]&&time-mem[key]<950)return;
   if(event==='cart_add'&&!verified){
      try {var last=Number(sessionStorage.getItem('pgg_hb_cart_sent_'+objectId)||0);if(last&&time-last<15000)return;sessionStorage.setItem('pgg_hb_cart_sent_'+objectId,String(time));}catch(e){}
   }
   mem[key]=time;
   var payload={event:event,event_id:uuid(),visitor_id:visitor,session_id:session,page_url:location.origin+location.pathname};
   if(event==='category_click')payload.term_id=Number(objectId)||0;
   if(event==='product_click'||event==='product_view'||event==='cart_intent'||event==='cart_add')payload.product_id=Number(objectId)||0;
   if(event==='brand_click')payload.brand_id=Number(objectId)||0;
   if(event==='banner_click')payload.banner_id=String(objectId||'').slice(0,60);
   if(event==='campaign_click'||event==='campaign_impression')payload.campaign_id=String(objectId||'').slice(0,90);
   if(extras&&extras.placement)payload.placement=extras.placement;
   if(extras&&extras.quantity)payload.quantity=extras.quantity;
   var body=JSON.stringify(payload);
   // A beacon persists across navigation; do not duplicate it with fetch on success.
   try { if(navigator.sendBeacon&&navigator.sendBeacon(cfg.endpoint,new Blob([body],{type:'application/json'})))return; }catch(e){}
   try {fetch(cfg.endpoint,{method:'POST',body:body,headers:{'Content-Type':'application/json'},credentials:'same-origin',keepalive:true,cache:'no-store'}).catch(function(){});}catch(e){}
 }
 function remember(action,idValue){setCookie('pgg_hb_last_action',[action,String(idValue||'').replace(/[^0-9A-Za-z_-]/g,'').slice(0,55),Date.now()].join(':'),1800);}
 document.addEventListener('click',function(evt){
   var link=evt.target.closest&&evt.target.closest('a[data-pgg-action]');if(!link)return;
   var type=link.getAttribute('data-pgg-action');
   var product=Number(link.getAttribute('data-product-id')||0),term=Number(link.getAttribute('data-term-id')||0);
   if(type==='cart'&&product){remember('cart_intent',product);send('cart_intent',product,{placement:'home'});}
   else if(term){remember('category_click',term);send('category_click',term,{placement:type||'home'});}
   else if(product){remember('product_click',product);send('product_click',product,{placement:type||'home'});}
   else if(type==='brand'||type==='slide'||type==='campaign'){
     // v2.48 does not accept brand_click, banner_click or campaign_click.
     // Keep local order context; the Tracker v2.49+ adapter can opt in separately.
     var extraId=link.getAttribute('data-campaign-id')||link.getAttribute('data-brand-id')||link.getAttribute('data-pgg-slot')||'';
     remember(type,extraId);
     if(type==='brand'&&extraId)send('brand_click',extraId,{placement:'home'});
     if(type==='slide')send('banner_click',extraId,{placement:'hero'});
     if(type==='campaign'&&extraId)send('campaign_click',extraId,{placement:'home'});
   }
 },{capture:true,passive:true});
 document.addEventListener('pgg_home_cart_intent',function(e){
   var d=e.detail||{},pid=Number(d.product_id)||0;
   if(pid){remember('cart_intent',pid);send('cart_intent',pid,{placement:'home'});}
 });
 document.addEventListener('pgg_home_cart_success',function(e){
   var d=e.detail||{},pid=Number(d.product_id)||0;
   if(pid&&Number(d.delta)>0)send('cart_add',pid,{placement:'home',quantity:Number(d.delta)||1,verifiedCartChange:true});
 });
 // WooCommerce emits this only after a successful AJAX add-to-cart action.
 if(window.jQuery&&window.jQuery(document.body).on){
   window.jQuery(document.body).on('added_to_cart',function(e,fragments,cartHash,$button){
      var b=$button&&$button[0];var pid=b&&Number(b.getAttribute('data-product-id')||b.closest('[data-product-id]')?.getAttribute('data-product-id')||0);
      if(pid)send('cart_add',pid,{placement:'home'});
   });
 }
 // Classic non-AJAX cart success is confirmed on the server and sent from a one-use cookie.
 var success=cookie('pgg_hb_cart_ok');
 if(/^\d{1,10}$/.test(success)){setCookie('pgg_hb_cart_ok','',0);send('cart_add',Number(success),{placement:'home'});}
 var path=(cfg.checkoutPath||'/checkout/').replace(/\/$/,'');
 if(path&&location.pathname.replace(/\/$/,'').indexOf(path)===0){
   var key='pgg_home_checkout_sent_'+ownSession;
   try{if(!sessionStorage.getItem(key)){sessionStorage.setItem(key,'1');send('checkout_start',0,{placement:'checkout'});}}catch(e){send('checkout_start',0,{placement:'checkout'});}
 }
 // Only if explicitly enabled; v2.48 Tracker may already capture PDP views natively.
 if(cfg.emitProductView&&cfg.productId){
    var pv=Number(cfg.productId)||0;
    if(pv){try{var token='pgg_hb_pv_'+ownSession+'_'+pv;var time=Date.now();var prev=Number(sessionStorage.getItem(token)||0);if(!prev||time-prev>30000){sessionStorage.setItem(token,String(time));send('product_view',pv,{placement:'pdp'});}}catch(e){send('product_view',pv,{placement:'pdp'});}}
 }
 if(allow.campaign_impression&&'IntersectionObserver' in window){
   var obs=new IntersectionObserver(function(entries){entries.forEach(function(entry){
     if(!entry.isIntersecting)return;
     obs.unobserve(entry.target);
     var idValue=entry.target.getAttribute('data-campaign-id');
     if(idValue)send('campaign_impression',idValue,{placement:'home'});
   });},{threshold:0.5});
   document.querySelectorAll('[data-pgg-action="campaign"][data-campaign-id]').forEach(function(el){obs.observe(el);});
 }
 window.PGGHomeJourneyBridge={getIdentity:function(){return{home_visitor_id:ownVisitor,home_session_id:ownSession,tracker_visitor_id:visitor,tracker_session_id:session};}};
})();
