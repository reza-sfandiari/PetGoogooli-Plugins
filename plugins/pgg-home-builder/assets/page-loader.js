/* Page navigation: show spinner+skeleton only for real, same-origin document navigations. */
(function(){'use strict';
  var html=document.documentElement, timer=0;
  function stop(){html.classList.remove('pgg-loader-booting','pgg-loader-navigating');if(timer){clearTimeout(timer);timer=0;}}
  function destination(raw){
    var u;try{u=new URL(raw || location.href,location.href);}catch(_){return 'generic';}
    var decoded;try{decoded=decodeURIComponent(u.pathname);}catch(_){return 'generic';}
    var path=decoded.replace(/\/+$/,'') || '/';
    if(u.searchParams.has('pgg_shop_q') || /\/(shop|product-category|product-tag)(\/|$)/.test(path))return 'catalog';
    if(/\/product\//.test(path))return 'product';
    if(/\/checkout(\/|$)/.test(path))return 'checkout';
    if(/\/cart(\/|$)/.test(path))return 'cart';
    if(/\/brands(\/|$)/.test(path))return 'categories';
    return path==='/' ? 'home' : 'generic';
  }
  function show(url){
    var overlay=document.querySelector('.pgg-page-loader');
    var kind=destination(url);
    if(overlay)overlay.className='pgg-page-loader pgg-page-loader--'+kind;
    var message=document.querySelector('[data-pgg-loader-message]');
    if(message)message.textContent=({catalog:'در حال بازکردن محصولات…',product:'در حال بازکردن محصول…',cart:'در حال بازکردن سبد خرید…',checkout:'در حال بازکردن تسویه‌حساب…',home:'در حال بازکردن صفحه اصلی…',categories:'در حال بازکردن برندها…'})[kind] || 'در حال بازکردن صفحه…';
    document.dispatchEvent(new CustomEvent('pgg:navigate'));
    html.classList.add('pgg-loader-navigating');if(timer)clearTimeout(timer);timer=setTimeout(stop,8000);}
  // Events that only update page fragments must not trigger the full-page overlay.
  function targetURL(a){
    if(!a||a.hasAttribute('download')||a.getAttribute('target')&&a.getAttribute('target').toLowerCase()!=='_self')return null;
    if(a.matches('[data-pgg-qty-change], [data-pgg-action="add-to-cart"]')||a.closest('.pgg-shop__filters, .pgg-cat-carousel__controls'))return null;
    var raw=a.getAttribute('href');if(!raw||raw[0]==='#'||/^(?:javascript:|mailto:|tel:|sms:)/i.test(raw))return null;
    var next;try{next=new URL(raw,location.href);}catch(e){return null;}
    if(next.origin!==location.origin || !/^https?:$/.test(next.protocol) || /\/(?:wp-admin|wp-json)\//.test(next.pathname))return null;
    if(next.pathname===location.pathname&&next.search===location.search&&(next.hash||location.hash))return null;
    if(next.searchParams.has('add-to-cart')||next.searchParams.has('wc-ajax')||next.searchParams.has('remove_item'))return null;
    return next;
  }
  // Bubble phase: the Home Builder/Woodmart AJAX handlers can cancel the event first.
  document.addEventListener('click',function(e){
    if(e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.altKey||e.shiftKey)return;
    var a=e.target.closest?e.target.closest('a[href]'):null;
    var next=targetURL(a);if(!next)return;
    show(next.href);
  });
  document.addEventListener('submit',function(e){
    if(e.defaultPrevented||!e.target||!e.target.matches('form')||e.target.getAttribute('target')==='_blank')return;
    // Only GET navigation forms; checkout and add-to-cart POST actions are managed by WooCommerce.
    if((e.target.getAttribute('method')||'get').toLowerCase()!=='get')return;
    show(e.target.getAttribute('action') || location.href);
  });
  document.addEventListener('keydown',function(e){if(e.key==='Escape')stop();});
  window.addEventListener('pageshow',stop);
  window.addEventListener('popstate',stop);
  document.addEventListener('visibilitychange',function(){if(!document.hidden)stop();});
  // Exposed only for other Petgoogooli sections that do real document transitions.
  window.PGGHomePageLoader={show:show,hide:stop};
})();
