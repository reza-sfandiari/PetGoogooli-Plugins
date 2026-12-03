/* Product gallery: zero dependencies, event handling scoped to each [pgg-pdp]. */
(function(){'use strict';
function init(root){
  if(root.dataset.pggPdpReady==='1')return;root.dataset.pggPdpReady='1';
  var gal=root.querySelector('[data-pgg-pdp-gallery]');if(!gal)return;
  var main=gal.querySelector('[data-pgg-main-image]');if(!main)return;
  var thumbs=Array.prototype.slice.call(gal.querySelectorAll('[data-pgg-pdp-thumb]'));
  var lightbox=gal.querySelector('[data-pgg-pdp-dialog]');var lightImg=gal.querySelector('[data-pgg-pdp-dialog-image]');
  var current=0;
  function show(n){
    if(!thumbs.length)return;
    current=(n+thumbs.length)%thumbs.length;
    var b=thumbs[current];var src=b.getAttribute('data-src');
    if(src){main.removeAttribute('srcset');main.removeAttribute('sizes');main.src=src;}
    thumbs.forEach(function(t,i){t.classList.toggle('is-active',i===current);t.setAttribute('aria-pressed',i===current?'true':'false');});
    if(lightImg)lightImg.src=b.getAttribute('data-full')||src;
  }
  gal.addEventListener('click',function(ev){
    var btn=ev.target.closest('button');if(!btn||!gal.contains(btn))return;
    if(btn.hasAttribute('data-pgg-pdp-thumb')){show(Number(btn.getAttribute('data-index'))||0);return;}
    if(btn.hasAttribute('data-pgg-pdp-next')){show(current+1);return;}
    if(btn.hasAttribute('data-pgg-pdp-prev')){show(current-1);return;}
    if(btn.hasAttribute('data-pgg-pdp-zoom')&&lightbox){
      if(thumbs.length)show(current);else if(lightImg)lightImg.src=main.currentSrc||main.src;
      if(typeof lightbox.showModal==='function')lightbox.showModal();else lightbox.setAttribute('open','');return;
    }
    if(btn.hasAttribute('data-pgg-pdp-close')&&lightbox){
      if(typeof lightbox.close==='function')lightbox.close();else lightbox.removeAttribute('open');
    }
  });
  if(lightbox){
    lightbox.addEventListener('click',function(e){if(e.target===lightbox){if(typeof lightbox.close==='function')lightbox.close();else lightbox.removeAttribute('open');}});
    lightbox.addEventListener('keydown',function(e){if(e.key==='ArrowLeft'){e.preventDefault();show(current+1);}else if(e.key==='ArrowRight'){e.preventDefault();show(current-1);}});
  }
}
function boot(){document.querySelectorAll('[data-pgg-pdp]').forEach(init);}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot);else boot();
})();

/* v2.4.0: current-cart payment methods from WooCommerce WC-AJAX.
 * No gateway check in cacheable HTML, no second checkout/payment integration.
 */
(function(){'use strict';
  var conf=window.PGGHomePaymentMethods||{};
  if(!conf.url)return;
  var els=[].slice.call(document.querySelectorAll('[data-pgg-payment-state]'));
  if(!els.length)return;
  var timer=0,controller=null,revision=0,loading=false;
  function message(root,txt){var e=root.querySelector('[data-pgg-payment-message]');if(e)e.textContent=txt;}
  function empty(root){var list=root.querySelector('[data-pgg-payment-list]');var act=root.querySelector('[data-pgg-payment-action]');if(list){list.replaceChildren();list.hidden=true;}if(act){act.replaceChildren();act.hidden=true;}}
  function render(root,data){
    empty(root);
    var status=data&&data.state||'unavailable';
    message(root,String(data&&data.message||'روش‌های پرداخت را در تسویه‌حساب بررسی کنید.'));
    if(status!=='ready'||!Array.isArray(data.methods)||!data.methods.length)return;
    var list=root.querySelector('[data-pgg-payment-list]'),action=root.querySelector('[data-pgg-payment-action]');
    if(!list||!action)return;
    data.methods.forEach(function(it){
      if(!it||typeof it.title!=='string')return;
      var el=document.createElement('span');el.className='pgg-pdp__payment-pill';
      el.textContent=it.title;el.dataset.pggPayment=it.key||'';list.appendChild(el);
    });
    list.hidden=!list.children.length;
    if(list.children.length && typeof data.checkout_url==='string' && data.checkout_url){
      try{var url=new URL(data.checkout_url,location.href);if(url.origin===location.origin){
        var a=document.createElement('a');a.className='pgg-pdp__checkout-link';a.href=url.href;a.textContent='ادامه برای انتخاب روش پرداخت ←';action.appendChild(a);action.hidden=false;
      }}catch(e){}
    }
  }
  function refresh(){
    if(controller)controller.abort();controller=new AbortController();
    var ticket=++revision,activeController=controller;
    els.forEach(function(root){empty(root);message(root,'در حال بررسی سبد فعلی…');root.setAttribute('aria-busy','true');});
    var id=els[0].getAttribute('data-product-id');
    var url=conf.url+(conf.url.indexOf('?')>=0?'&':'?')+'product_id='+encodeURIComponent(id);
    fetch(url,{method:'GET',credentials:'same-origin',cache:'no-store',signal:activeController.signal,headers:{'X-Requested-With':'XMLHttpRequest'}})
      .then(function(res){if(!res.ok)throw Error('HTTP '+res.status);return res.json();})
      .then(function(body){if(ticket!==revision)return;if(!body||!body.success)throw Error('invalid response');els.forEach(function(root){render(root,body.data||{});root.setAttribute('aria-busy','false');});})
      .catch(function(e){if(ticket!==revision||e.name==='AbortError')return;els.forEach(function(root){render(root,{state:'unavailable',message:'ارتباط برقرار نشد؛ روش‌های پرداخت را در تسویه‌حساب بررسی کنید.'});root.setAttribute('aria-busy','false');});});
  }
  function schedule(){clearTimeout(timer);timer=setTimeout(refresh,300);}
  // The shared quantity engine tells us whether a mutation is in flight.
  // Only check once WooCommerce has confirmed the updated cart.
  document.addEventListener('pgg_home_cart_updated',function(ev){
    if(ev.detail && ev.detail.total_pending){
      // Never keep an old eligible-payment label visible during cart changes.
      clearTimeout(timer);if(controller)controller.abort();revision++;
      els.forEach(function(root){empty(root);message(root,'در حال به‌روزرسانی سبد خرید…');});
      return;
    }
    schedule();
  });
  document.body.addEventListener('added_to_cart',schedule);
  document.body.addEventListener('removed_from_cart',schedule);
  // WooCommerce/Woodmart also use jQuery-only custom events.
  if(window.jQuery)window.jQuery(document.body).on('added_to_cart.pggpayments removed_from_cart.pggpayments wc_fragments_refreshed.pggpayments',schedule);
  document.addEventListener('visibilitychange',function(){if(document.visibilityState==='visible')schedule();});
  schedule();
})();
