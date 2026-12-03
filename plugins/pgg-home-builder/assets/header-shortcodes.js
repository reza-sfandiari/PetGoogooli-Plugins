/* Header shortcodes: cart state is fetched live, never cached in full-page HTML. */
(function () {
  'use strict';
  var lastCount = null, pending = null, refreshTicket=0, refreshAgain=false, refreshTimer=0;
  var feedbackBubble, feedbackStatus, feedbackTimer, feedbackFrame;
  var cartFeedbackText = new Map([
    ['add', 'به سبد خرید اضافه شد'],
    ['increase', 'تعداد کالا بیشتر شد'],
    ['decrease', 'تعداد کالا کمتر شد'],
    ['remove', 'کالا از سبد خرید حذف شد']
  ]);

  function showCartFeedback(event) {
    var detail = event.detail;
    var message = detail && cartFeedbackText.get(detail.action);
    if (!message || !document.body || document.hidden) return;
    if (!feedbackBubble) {
      feedbackBubble = document.createElement('span');
      feedbackBubble.setAttribute('aria-hidden', 'true');
      feedbackStatus = document.createElement('span');
      feedbackStatus.className = 'pgg-cart-feedback__live';
      feedbackStatus.setAttribute('role', 'status');
      feedbackStatus.setAttribute('aria-atomic', 'true');
      document.body.appendChild(feedbackStatus);
    }

    var anchor;
    var placement = 'page';
    if (detail.source === 'drawer') {
      var drawer = document.querySelector('.cart-widget-side.wd-opened, .wd-dropdown-cart:hover, .wd-dropdown-cart:focus-within');
      if (drawer && drawer.getClientRects().length) {
        anchor = drawer.querySelector('.wd-heading') || drawer;
        placement = 'drawer';
      }
    } else {
      var floatingCart = document.querySelector('[data-pgg-floating-cart]:not([hidden])');
      if (floatingCart && floatingCart.getClientRects().length) {
        anchor = floatingCart;
        placement = 'floating';
      }
    }
    feedbackBubble.className = 'pgg-cart-feedback pgg-cart-feedback--' + placement;
    feedbackBubble.textContent = message;
    (anchor || document.body).appendChild(feedbackBubble);
    feedbackStatus.textContent = '';
    if (feedbackFrame) window.cancelAnimationFrame(feedbackFrame);
    feedbackFrame = window.requestAnimationFrame(function () {
      feedbackFrame = 0;
      feedbackStatus.textContent = message;
    });
    clearTimeout(feedbackTimer);
    feedbackTimer = setTimeout(function () {
      feedbackBubble.remove();
      feedbackStatus.textContent = '';
    }, 3000);
  }

  document.addEventListener('pgg_home_cart_action', showCartFeedback);
  // Backward-compatibility for previously saved Elementor/Woodmart HTML menu links.
  // Only the two deprecated homepage anchors are rewritten. No AJAX or observers.
  function updateLegacyHref(anchor) {
    if (!anchor || !anchor.getAttribute) return;
    var original = anchor.getAttribute('href') || '';
    if (original.indexOf('#pgg-section-brands') < 0 && original.indexOf('#pgg-section-blog') < 0) return;
    try {
      var old = new URL(original, location.href);
      var config = window.PGGHomeHeaderLinks;
      if (!config || !config.home) return;
      var home = new URL(config.home, location.href);
      if (old.origin !== home.origin || old.pathname.replace(/\/$/, '') !== home.pathname.replace(/\/$/, '')) return;
      if (old.hash === '#pgg-section-brands') {
        if (!config.brands) return;
        anchor.setAttribute('href', config.brands);
      } else if (old.hash === '#pgg-section-blog') {
        if (!config.blog) return;
        anchor.setAttribute('href', config.blog);
      } else return;
      anchor.removeAttribute('data-pgg-home-section');
    } catch (_) {}
  }
  function updateLegacyLinks() {
    document.querySelectorAll('a[href*="#pgg-section-brands"],a[href*="#pgg-section-blog"]').forEach(updateLegacyHref);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', updateLegacyLinks, {once:true});
  else updateLegacyLinks();
  // Covers links injected later by Woodmart's lazy mobile menu.
  document.addEventListener('click', function (event) {
    var anchor = event.target && event.target.closest ? event.target.closest('a[href*="#pgg-section-"]') : null;
    if (anchor) updateLegacyHref(anchor);
  }, true);
  function digits(n) { try { return new Intl.NumberFormat('fa-IR').format(n); } catch (_) { return String(n); } }
  function updateCount(n) {
    n = Number(n);
    if (!Number.isFinite(n) || n < 0) return;
    lastCount = Math.floor(n);
    document.querySelectorAll('[data-pgg-header-count]').forEach(function (el) {
      el.textContent = digits(lastCount);
      el.hidden = lastCount <= 0;
    });
  }
  function refresh() {
    if (window.PGGHomeQuantityControllerReady) return;
    if (!hasCartContext()) {refreshTicket++;updateCount(0);return;}
    var link = document.querySelector('[data-pgg-header-cart][data-pgg-header-state-url]');
    if(!link)return;
    if(pending){refreshAgain=true;return;}
    var url = link.getAttribute('data-pgg-header-state-url');
    if (!url) return;
    var ticket=++refreshTicket;
    pending = fetch(url, {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json'}})
      .then(function (r) { if (!r.ok) throw Error('cart state unavailable'); return r.json(); })
      .then(function (result) { if (ticket===refreshTicket && result && result.success && result.data && typeof result.data.cart_count === 'number') updateCount(result.data.cart_count); })
      .catch(function () {})
      .finally(function () { pending = null;if(refreshAgain){refreshAgain=false;refresh();} });
  }
  function hasCartContext() {
    var loggedIn = document.body && document.body.classList.contains('logged-in');
    return loggedIn || !!(window.PGGHomeQuantity && window.PGGHomeQuantity.authenticatedCart) ||
      /(?:^|;\s*)(?:woocommerce_items_in_cart=1|woocommerce_cart_hash=[^;]+)(?:;|$)/.test(document.cookie);
  }
  function scheduleRefresh() {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(refresh, 100);
  }
  function closeOpened(except) {
    document.querySelectorAll('.pgg-hdr details[open]').forEach(function (item) { if (item !== except && !item.contains(except)) item.open = false; });
  }
  document.addEventListener('click', function (event) {
    var sectionLink = event.target.closest && event.target.closest('.pgg-hdr [data-pgg-home-section]');
    if (sectionLink && !event.defaultPrevented && event.button===0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
      var section = document.getElementById(sectionLink.getAttribute('data-pgg-home-section'));
      if (section) {
        event.preventDefault();
        closeOpened(null);
        section.scrollIntoView({behavior:window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});
        try { history.replaceState(history.state,'',location.pathname+location.search+'#'+section.id); } catch (_) {}
        return;
      }
    }
    var button = event.target.closest('.pgg-hdr summary');
    if (button) {
      var details = button.closest('details');
      if (details && !details.open) closeOpened(details);
      return;
    }
    if (!event.target.closest('.pgg-hdr details')) closeOpened(null);
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') { closeOpened(null); }
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scheduleRefresh, {once: true});
  else scheduleRefresh();
  document.addEventListener('pgg_home_cart_refresh',function(event) {
    if (event.detail && typeof event.detail.miniCartCount === 'number') {
      refreshTicket++;
      updateCount(event.detail.miniCartCount);
    } else scheduleRefresh();
  });
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && !window.PGGCartSync) scheduleRefresh();
  });
  // WooCommerce and the existing Home Builder quantity controller both trigger cart events.
  if (window.jQuery) window.jQuery(function ($) {
    $(document.body).on('added_to_cart removed_from_cart updated_cart_totals wc_fragments_refreshed updated_wc_div', scheduleRefresh);
  });
  document.addEventListener('pgg_home_cart_updated', function (event) {
    var detail = event && event.detail;
    if(detail && typeof detail.cart_count === 'number')refreshTicket++;
    if (detail && typeof detail.cart_count === 'number') updateCount(detail.cart_count);
    else scheduleRefresh();
  });
  document.addEventListener('pgg:cart-updated', function (event) {
    var detail = event && event.detail;
    if(detail && typeof detail.cart_count === 'number')refreshTicket++;
    if (detail && typeof detail.cart_count === 'number') updateCount(detail.cart_count);
    else scheduleRefresh();
  });
})();

// The external banner can be fixed even before Woodmart's sticky threshold.
(function () {
  'use strict';
  var away;
  function syncPromoVisibility() {
    var next = window.scrollY > 8;
    if (next === away) return;
    away = next;
    document.documentElement.classList.toggle('pgg-hdr--promo-away', away);
  }
  syncPromoVisibility();
  window.addEventListener('scroll', syncPromoVisibility, {passive:true});
  window.addEventListener('pageshow', syncPromoVisibility);
})();

/* v2.7.49: Enhance the EXISTING Woodmart off-canvas menu; no new drawer. */
(function () {
 'use strict';
 var initialized=false, drawer=null, observer=null, requested=0, inflight=null;
 function fa(n) {try{return new Intl.NumberFormat('fa-IR',{maximumFractionDigits:0}).format(n)}catch(_){return String(n)}}
 function closeMenu() {
   // Delegate closing to Woodmart to preserve its overlay, body scroll lock and focus flow.
   var close = document.querySelector('.wd-close-side');
   if (close && typeof close.click==='function') {close.click(); return;}
   var opener = document.querySelector('.wd-header-mobile-nav a');
   if (opener && typeof opener.click==='function') opener.click();
 }
 function paint(amount) {
   if (!drawer) return;
   drawer.querySelectorAll('[data-pgg-ms-threshold]').forEach(function (card) {
     var limit=Number(card.getAttribute('data-pgg-ms-limit'));
     var status=card.querySelector('.pgg-ms__benefit-status');
     var progress=card.querySelector('.pgg-ms__progress');
     var bar=card.querySelector('.pgg-ms__progress-bar');
     if (!limit || !status || !bar) return;
     var pct=Math.min(100,Math.max(0,Math.round(100*amount/limit)));
     bar.style.width=pct+'%';
     if(progress) progress.setAttribute('aria-valuenow',String(pct));
     if (amount>=limit) {
       status.textContent=card.getAttribute('data-pgg-ms-threshold')==='free'
          ? 'به آستانه مبلغی رسیدی! شرایط ارسال تهران در تسویه‌حساب بررسی می‌شود.'
          : 'مبلغ کالاهای سبد به حداقل تعیین‌شده رسیده است.';
       card.classList.add('pgg-ms__benefit--ready');
     } else {
       status.textContent='تا رسیدن به آستانه: '+fa(Math.max(0,limit-amount))+' تومان';
       card.classList.remove('pgg-ms__benefit--ready');
     }
   });
 }
 function refresh(force) {
   if (!drawer || !drawer.classList.contains('wd-opened')) return;
   var state = window.PGGHomeCartState;
   if (window.PGGHomeQuantityControllerReady && state && typeof state.cart_eligible_amount === 'number') {
     paint(state.cart_eligible_amount);
     return;
   }
   if (!(document.body && document.body.classList.contains('logged-in')) &&
       !(window.PGGHomeQuantity && window.PGGHomeQuantity.authenticatedCart) &&
       !/(?:^|;\s*)(?:woocommerce_items_in_cart=1|woocommerce_cart_hash=[^;]+)(?:;|$)/.test(document.cookie)) {
     paint(0);
     return;
   }
   if (window.PGGHomeQuantityControllerReady && !force) return;
   if (!force && Date.now()-requested<5500) return;
   var root=drawer.querySelector('[data-pgg-ms-state-url]');
   if (!root) return;
   var url=root.getAttribute('data-pgg-ms-state-url');
   if (!url) return;
   if (inflight) return;
   var ctrl=new AbortController();inflight=ctrl;requested=Date.now();
   fetch(url,{credentials:'same-origin',cache:'no-store',signal:ctrl.signal,headers:{'Accept':'application/json'}})
     .then(function(res){if(!res.ok)throw Error('cart-unavailable');return res.json()})
     .then(function(data){if(inflight!==ctrl)return;
       if(data&&data.success&&data.data&&typeof data.data.cart_eligible_amount==='number') paint(Math.max(0,data.data.cart_eligible_amount));
       else throw Error('invalid-cart-state');
     })
     .catch(function(e){if(e.name==='AbortError')return;
       root.querySelectorAll('[data-pgg-ms-limit]').forEach(function(c){
          if(Number(c.getAttribute('data-pgg-ms-limit'))>0){var t=c.querySelector('.pgg-ms__benefit-status');if(t)t.textContent='مبلغ سبد در دسترس نیست؛ در صفحه سبد بررسی کن.';}
       });
     }).finally(function(){if(inflight===ctrl)inflight=null});
 }
 function enhance() {
   if(initialized) return true;
   var template=document.getElementById('pgg-hb-mobile-sidebar-template');
   var found=document.querySelector('.mobile-nav.wd-side-hidden-nav');
   if(!template || !found || !template.content) return false;
   // Critical head script may have already inserted the template while
   // Woodmart's deferred footer JS was waiting; never insert it twice.
   if (!found.querySelector('.pgg-ms')) {
     var fragment=template.content.cloneNode(true);
     found.insertBefore(fragment,found.firstChild);
   }
   found.classList.add('pgg-hb-mobile-sidebar');
   drawer=found;initialized=true;
   found.addEventListener('click',function(e){
     var button=e.target.closest('[data-pgg-ms-close]');
     if(button){e.preventDefault();closeMenu();return}
     var tab=e.target.closest('[data-pgg-ms-tab]');
     if(tab && found.contains(tab)) {
       e.preventDefault();
       var categories=tab.getAttribute('data-pgg-ms-tab')==='categories';
       var panel=found.querySelector('#pgg-ms-category-panel');
       if(panel){
         found.classList.toggle('pgg-ms--categories',categories);
         panel.hidden=!categories;
         found.querySelectorAll('[data-pgg-ms-tab]').forEach(function(b){
           var selected=(b.getAttribute('data-pgg-ms-tab')==='categories')===categories;
           b.classList.toggle('is-active',selected);
           b.setAttribute('aria-pressed',selected?'true':'false');
         });
       }
       return;
     }
     var link=e.target.closest('.pgg-ms__pet-links a, .pgg-ms__shortcuts a, .pgg-ms__categories a');
     if(link && (!link.getAttribute('href') || link.getAttribute('href').indexOf('#')>=0)) closeMenu();
   });
   observer=new MutationObserver(function(){if(found.classList.contains('wd-opened'))refresh(false)});
   observer.observe(found,{attributes:true,attributeFilter:['class']});
   refresh(false);
   return true;
 }
 function start(){
   if(enhance()) return;
   var delayed=new MutationObserver(function(){if(enhance())delayed.disconnect()});
   delayed.observe(document.body,{childList:true,subtree:true});
   window.addEventListener('load',function(){if(enhance())delayed.disconnect()},{once:true});
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
 if(window.jQuery) window.jQuery(function($){$(document.body).on('added_to_cart removed_from_cart updated_cart_totals wc_fragments_refreshed updated_wc_div',function(){
   if (!window.PGGHomeQuantityControllerReady) refresh(true);
 })});
 document.addEventListener('pgg_home_cart_refresh',function(){
   if (!window.PGGHomeQuantityControllerReady) refresh(true);
 });
 document.addEventListener('pgg_home_cart_updated',function(event){
   if (event.detail && typeof event.detail.cart_eligible_amount === 'number') paint(event.detail.cart_eligible_amount);
 });
 document.addEventListener('pgg:cart-updated',function(){refresh(true)});
})();
