/* PetGoogooli Home Builder v2.7.104 — native Woodmart drawers and shared mini-cart UX.
 * Mounted early to survive delayed theme scripts. Never duplicates the native
 * shopping cart; a session-private WooCommerce AJAX fallback is used only when
 * Woodmart supplied an EMPTY panel (as seen on some header presets).
 */
(function () {
  'use strict';
  if (window.PGGHomeNativeDrawersV2785) return;
  window.PGGHomeNativeDrawersV2785 = true;
  var config = window.PGGHomeNativeDrawerConfig || {};
  var selectors = {menu: '.mobile-nav', cart: '.cart-widget-side'};
  var triggers = '[data-pgg-mobile-menu-trigger], [data-pgg-mobile-cart-trigger], .wd-header-mobile-nav > a, .wd-header-cart > a, .pgg-hdr__tool[data-pgg-header-cart]';
  var active = null, launcher = null, shade = null, shadeCreated = false;
  var touchTimer = null, touchButton = null, cartRequest = null, cartRequestTarget = null;
  var cartRequestGeneration = 0, cartRefreshTimer = 0;
  var watched = [];
  var cartNonce = '', cartLines = {}, pendingKeys = {};
  var cartGeneration=0, cartMutating=false, cardMutationPending=false;
  var cartReloadTargets = new Set();
  var cartMarkup = new WeakMap();
  window.PGGHomeMiniCartManaged=true;
  var desktopMiniSelector = '.wd-dropdown-cart';
  function digits(value) {return String(value).replace(/[0-9]/g,function (n) {return '۰۱۲۳۴۵۶۷۸۹'[Number(n)];});}
  function cartKey(row) {
    if (!row) return '';
    var rem = row.querySelector('a.remove[data-cart_item_key]');
    return row.getAttribute('data-key') || (rem && rem.getAttribute('data-cart_item_key')) || '';
  }
  // Refresh only the existing Woodmart row: never clone a cart item or alter its link/key.
  function decorateCartLine(row, line) {
    if (!row || !row.querySelector('.cart-info')) return;
    row.classList.add('pgg-hdr__mini-modern');
    var remove = row.querySelector('a.remove');
    if (remove && !remove.hasAttribute('data-pgg-mini-remove-labelled')) {
      remove.textContent = 'حذف';
      remove.setAttribute('data-pgg-mini-remove-labelled', '1');
      remove.setAttribute('title', 'حذف این کالا از سبد خرید');
    }
    var viewLink = row.querySelector('a.cart-item-link');
    if (viewLink && viewLink.textContent.trim() !== 'مشاهده محصول') {
      viewLink.textContent = 'مشاهده محصول';
      viewLink.setAttribute('aria-label', 'مشاهده جزئیات محصول');
    }
    if (viewLink && remove && viewLink.parentElement === row && remove.parentElement === row) {
      var actions = document.createElement('div');
      actions.className = 'pgg-hdr__mini-actions';
      // Keep the WooCommerce anchors, URLs and data attributes intact.
      viewLink.classList.remove('wd-fill');
      actions.append(remove, viewLink);
      row.appendChild(actions);
    }
    if (!line) return;
    var price = row.querySelector('.cart-info > .quantity');
    if (!price || !line.unit_price_html) return;
    var quantity = Number(line.quantity) || 1;
    var signature = String(quantity) + '|' + line.unit_price_html + '|' + (line.line_subtotal_html || '');
    if (price.getAttribute('data-pgg-price-signature') !== signature) {
      // The HTML comes from WooCommerce's own price formatting, not customer input.
      price.innerHTML = '<span class="pgg-hdr__mini-unit-label">قیمت هر عدد:</span> ' + line.unit_price_html;
      price.setAttribute('data-pgg-price-signature', signature);
    }
    var total = row.querySelector('.pgg-hdr__mini-line-total');
    if (!total) {
      total = document.createElement('span');
      total.className = 'pgg-hdr__mini-line-total';
      price.insertAdjacentElement('afterend', total);
    }
    var showTotal = quantity > 1 && !!line.line_subtotal_html;
    total.classList.toggle('is-placeholder', !showTotal);
    if (showTotal) {
      var totalSig = String(quantity) + '|' + line.line_subtotal_html;
      if (total.getAttribute('data-pgg-total-signature') !== totalSig) {
        total.innerHTML = '<span class="pgg-hdr__mini-total-label">جمع این کالا:</span> ' + line.line_subtotal_html;
        total.setAttribute('data-pgg-total-signature', totalSig);
      }
    } else if (total.hasAttribute('data-pgg-total-signature')) {
      total.textContent = '';
      total.removeAttribute('data-pgg-total-signature');
    }
  }
  function paintQuantities(target) {
    if (!target) return;
    var empty=target.querySelector('.woocommerce-mini-cart__empty-message, .wd-empty-mini-cart');
    var hasItems=!!target.querySelector('.mini_cart_item, .woocommerce-mini-cart-item');
    target.classList.toggle('pgg-hdr--empty-cart',!!empty && !hasItems);
    if(empty && !hasItems && !empty.querySelector('.pgg-hdr__mini-empty')){
      var content=document.createElement('span');content.className='pgg-hdr__mini-empty';
      var icon=document.createElement('span');icon.className='pgg-hdr__mini-empty-icon';icon.textContent='🐾';icon.setAttribute('aria-hidden','true');
      var title=document.createElement('strong');title.textContent='سبد خریدت هنوز خالیه';
      var hint=document.createElement('span');hint.textContent='از فروشگاه، محصول دلخواهت را انتخاب کن.';
      content.appendChild(icon);content.appendChild(title);content.appendChild(hint);
      empty.replaceChildren(content);
    }
    if(empty && !hasItems && !target.querySelector('[data-pgg-empty-shop]')){
      var link=makeLink('رفتن به فروشگاه',config.shop || '/shop/','pgg-hdr__mini-empty-shop');
      link.setAttribute('data-pgg-empty-shop','');empty.insertAdjacentElement('afterend',link);
    }
    if(hasItems){var old=target.querySelector('[data-pgg-empty-shop]');if(old)old.remove();}
    target.querySelectorAll('.woocommerce-mini-cart-item, .mini_cart_item').forEach(function (row) {
      var key = cartKey(row), line = cartLines[key];
      decorateCartLine(row, line);
      var box = row.querySelector('.pgg-hdr__mini-qty');
      var remove=row.querySelector('.remove_from_cart_button');
      if(remove)remove.setAttribute('aria-disabled',pendingKeys[key] ? 'true' : 'false');
      if (!key || !line || !line.editable || !line.quantity) { if(box) box.remove(); return; }
      if (!box) {
        box = document.createElement('div'); box.className = 'pgg-hdr__mini-qty';
        box.setAttribute('role','group'); box.setAttribute('aria-label','تغییر تعداد کالا در سبد');
        var minus = document.createElement('button'); minus.type='button';minus.textContent='−';minus.setAttribute('data-pgg-mini-step','-1');minus.setAttribute('aria-label','یک عدد کمتر');
        var value=document.createElement('output');value.className='pgg-hdr__mini-qty-value';value.setAttribute('aria-live','polite');
        var plus=document.createElement('button'); plus.type='button';plus.textContent='+';plus.setAttribute('data-pgg-mini-step','1');plus.setAttribute('aria-label','یک عدد بیشتر');
        var error=document.createElement('span');error.className='pgg-hdr__mini-qty-error';error.setAttribute('role','status');
        box.appendChild(minus);box.appendChild(value);box.appendChild(plus);box.appendChild(error);
        var destination = row.querySelector('.cart-info') || row;
        destination.appendChild(box);
      }
      box.setAttribute('data-pgg-mini-key', key);
      var qtyOutput = box.querySelector('output'), qtyText = digits(line.quantity);
      if (qtyOutput.textContent !== qtyText) qtyOutput.textContent = qtyText;
      box.querySelector('[data-pgg-mini-step="-1"]').disabled = !!pendingKeys[key] || line.quantity <= 1;
      box.querySelector('[data-pgg-mini-step="1"]').disabled = !!pendingKeys[key] || line.quantity >= Math.min(999, Number(line.max) || 999);
      box.setAttribute('aria-busy', pendingKeys[key] ? 'true' : 'false');
    });
  }
  function updateNativeTotals(target, data) {
    if (!target) return;
    target.querySelectorAll('.woocommerce-mini-cart-item, .mini_cart_item').forEach(function (row) {
      var item = (data.lines || {})[cartKey(row)];
      if (!item) return;
      decorateCartLine(row, item);
    });
    if (data.subtotal_html) {
      target.querySelectorAll('.woocommerce-mini-cart__total').forEach(function (el) {
        var value = el.querySelector('.woocommerce-Price-amount');
        if (value && value.parentNode) {
          // Only rewrite the price part; retain Woodmart's label and layout.
          var html = document.createElement('span');html.innerHTML = data.subtotal_html;
          var amount = html.querySelector('.woocommerce-Price-amount');
          if (amount && !value.isEqualNode(amount)) value.replaceWith(amount);
        }
      });
    }
    if (typeof data.count === 'number') {
      document.querySelectorAll('.wd-header-cart .wd-cart-number, [data-pgg-header-count]').forEach(function (badge) {
        if (badge.hasAttribute('data-pgg-header-count')) {
          badge.textContent = digits(data.count);
          badge.hidden = data.count <= 0;
        }
        else {
          var node = badge.firstChild;
          if (node && node.nodeType === 3) node.textContent = digits(data.count);
        }
      });
    }
  }
  function changeCartQuantity(button, remove) {
    var row=button.closest('.mini_cart_item, .woocommerce-mini-cart-item');
    var cartTarget=button.closest('.cart-widget-side, .wd-dropdown-cart');
    var key=row && cartKey(row), line=key && cartLines[key];
    if(!row || !cartTarget || !key || pendingKeys[key] || !window.PGGCartSync || !config.cartQtyUrl)return;
    if(!remove && (!line || !line.editable))return;
    var change=remove ? 0 : Number(button.getAttribute('data-pgg-mini-step'));
    if(!remove && change!==1 && change!==-1)return;
    pendingKeys[key]=true;cartGeneration++;cartMutating=true;
    row.setAttribute('aria-busy','true');paintQuantities(cartTarget);
    var removalIndicator;
    var rendered = false, confirmedCount, previousQuantity, action;
    if (remove) {
      removalIndicator = document.createElement('span');
      removalIndicator.className = 'pgg-hdr__mini-remove-indicator';
      removalIndicator.setAttribute('role', 'status');
      removalIndicator.textContent = 'در حال حذف…';
      row.classList.add('pgg-hdr__mini-removing');
      row.appendChild(removalIndicator);
    }
    var note=row.querySelector('.pgg-hdr__mini-qty-error');if(note)note.textContent='';
    window.PGGCartSync.run(async function(){
      var stateUrl=new URL(config.miniCartUrl,location.href);stateUrl.searchParams.set('state_only','1');
      var fresh=await window.PGGCartSync.json(stateUrl.href,{headers:{'X-Requested-With':'XMLHttpRequest'}});
      var current=fresh.lines && fresh.lines[key];
      if (!current) {
        if (remove) return window.PGGCartSync.json(config.miniCartUrl, {headers:{'X-Requested-With':'XMLHttpRequest'}});
        throw Error('این کالا دیگر در سبد نیست؛ سبد تازه شد.');
      }
      var target=remove ? 0 : Number(current.quantity)+change;
      if(!remove && (target<1 || target>Math.min(999,Number(current.max)||999)))throw Error('تعداد درخواستی مجاز نیست.');
      var data=new URLSearchParams({nonce:fresh.nonce,cart_key:key,quantity:String(target),expected_quantity:String(current.quantity)});
      previousQuantity = Number(current.quantity);
      return window.PGGCartSync.json(config.cartQtyUrl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','X-Requested-With':'XMLHttpRequest'},body:data.toString()});
    }).then(function(json){
      applyMiniCartData(cartTarget, json);
      rendered = typeof json.html === 'string';
      confirmedCount = json.count;
      var previousError = cartTarget.querySelector('[data-pgg-cart-mutation-error]');
      if (previousError) previousError.remove();
      if (previousQuantity > 0 && json.lines && Number.isFinite(confirmedCount)) {
        var newQuantity = json.lines[key] ? Number(json.lines[key].quantity) : 0;
        if (remove && newQuantity === 0) action = 'remove';
        else if (change > 0 && newQuantity > previousQuantity) action = 'increase';
        else if (change < 0 && newQuantity > 0 && newQuantity < previousQuantity) action = 'decrease';
      }
    }).catch(function(err){
      if(note && note.isConnected)note.textContent=err.message;
      document.dispatchEvent(new CustomEvent('pgg_home_cart_error',{detail:{message:err.message}}));
      // Keep a persistent, visible message if the row disappears on reconciliation.
      var existing=cartTarget.querySelector('[data-pgg-cart-mutation-error]');if(existing)existing.remove();
      var notice=makeLink(err.message+' — بررسی سبد خرید',config.cart || '/cart/','pgg-hdr__mini-notice is-error');
      notice.setAttribute('data-pgg-cart-mutation-error','');notice.setAttribute('role','status');cartTarget.appendChild(notice);
    }).finally(function(){
      delete pendingKeys[key];row.removeAttribute('aria-busy');
      if (removalIndicator) {
        removalIndicator.remove();
        row.classList.remove('pgg-hdr__mini-removing');
      }
      paintQuantities(cartTarget);
      cartMutating=Object.keys(pendingKeys).length>0 || cardMutationPending;
      document.dispatchEvent(new CustomEvent('pgg_home_cart_refresh', {
        detail:{miniCartTarget:cartTarget, miniCartRendered:rendered, miniCartCount:confirmedCount}
      }));
      if (action) {
        document.dispatchEvent(new CustomEvent('pgg_home_cart_action', {
          detail: {action: action, source: 'drawer', count: confirmedCount}
        }));
      }
    });
  }

  function isMobile() { return !window.matchMedia || window.matchMedia('(max-width:1024px)').matches; }
  function panel(type) {
    return document.querySelector(selectors[type] + ':not(.pgg-hdr__generated-drawer)') ||
           document.querySelector(selectors[type] + '.pgg-hdr__generated-drawer');
  }
  function buttonType(button) {
    if (!button) return null;
    if (button.hasAttribute('data-pgg-mobile-menu-trigger') || button.matches('.wd-header-mobile-nav > a')) return 'menu';
    if (button.hasAttribute('data-pgg-mobile-cart-trigger') || button.matches('.wd-header-cart > a, .pgg-hdr__tool[data-pgg-header-cart]')) return 'cart';
    return null;
  }
  function findTrigger(el) {
    var button = el && el.closest && el.closest(triggers);
    var type = buttonType(button);
    return type ? {button:button, type:type} : null;
  }
  function updateButtons() {
    document.querySelectorAll(triggers).forEach(function (button) {
      var type = buttonType(button), target = type && panel(type);
      if (!type) return;
      button.setAttribute('aria-expanded', target && target.classList.contains('wd-opened') ? 'true' : 'false');
      if (target) {
        if (!target.id) target.id = 'pgg-woodmart-' + type + '-panel';
        button.setAttribute('aria-controls', target.id);
      }
    });
  }
  function allOpened() {
    return document.querySelectorAll('.wd-side-hidden.wd-opened, .mobile-nav.wd-opened, .cart-widget-side.wd-opened');
  }
  function overlay() {
    if (shade && shade.isConnected) return shade;
    shade = document.querySelector('.wd-close-side');
    if (!shade && document.body) {
      shade = document.createElement('div');
      shade.className = 'wd-close-side pgg-hdr__fallback-shade';
      shade.setAttribute('aria-hidden', 'true');
      document.body.appendChild(shade);
      shadeCreated = true;
    }
    return shade;
  }
  function setOverlay(open) {
    var node = overlay();
    if (node) node.classList.toggle('wd-close-side-opened', !!open);
  }
  function lockPage(open, kind) {
    document.documentElement.classList.toggle('pgg-hdr--side-open', !!open);
    document.documentElement.classList.toggle('pgg-hdr--menu-open', !!open && kind === 'menu');
    document.documentElement.classList.toggle('pgg-hdr--cart-open', !!open && kind === 'cart');
    if (document.body) {
      document.body.classList.toggle('pgg-hdr--side-open', !!open);
      document.body.classList.toggle('pgg-hdr--menu-open', !!open && kind === 'menu');
      document.body.classList.toggle('pgg-hdr--cart-open', !!open && kind === 'cart');
    }
  }
  function makeLink(label, url, className) {
    var link = document.createElement('a');
    link.textContent = label;
    link.href = url || '/';
    if (className) link.className = className;
    return link;
  }
  function makeFallback(type) {
    if (!document.body) return null;
    var node = document.createElement('div');
    node.className = type === 'menu'
      ? 'mobile-nav wd-side-hidden-nav wd-side-hidden pgg-hdr__generated-drawer'
      : 'cart-widget-side wd-side-hidden wd-left pgg-hdr__generated-drawer';
    node.id = 'pgg-woodmart-' + type + '-panel';
    if (type === 'cart') {
      var heading = document.createElement('div'); heading.className = 'wd-heading';
      var title = document.createElement('span'); title.className = 'title'; title.textContent = 'سبد خرید';
      var wrap = document.createElement('div'); wrap.className = 'close-side-widget wd-action-btn wd-style-text wd-cross-icon';
      var closeLink = makeLink('بستن', '#'); wrap.appendChild(closeLink);
      heading.appendChild(title); heading.appendChild(wrap); node.appendChild(heading);
    }
    document.body.appendChild(node);
    return node;
  }
  function ensureMenu(target) {
    if (!target) return;
    var template = document.getElementById('pgg-hb-mobile-sidebar-template');
    if (!target.querySelector('.pgg-ms') && template && template.content) {
      target.insertBefore(template.content.cloneNode(true), target.firstChild);
    }
    if (target.querySelector('.pgg-ms')) target.classList.add('pgg-hb-mobile-sidebar');
    // Some Woodmart header presets have no menu items or render them only after
    // JavaScript runs. Keep a minimal functional menu even in that case.
    var nativeItems = target.querySelector('.wd-nav-mobile > li > a, .mobile-pages-menu > li > a');
    if (!nativeItems && !target.querySelector('.pgg-hdr__menu-recovery')) {
      var list = document.createElement('nav');
      list.className = 'pgg-hdr__menu-recovery';
      list.setAttribute('aria-label', 'دسترسی سریع فروشگاه');
      [['خانه', 'home'], ['فروشگاه', 'shop'], ['وبلاگ', 'blog'], ['سبد خرید', 'cart'], ['حساب کاربری', 'account']]
        .forEach(function (entry) { list.appendChild(makeLink(entry[0], config[entry[1]] || '/', 'pgg-hdr__menu-recovery-link')); });
      target.appendChild(list);
    }
  }
  function nativeCartPresent(target) {
    // A widget wrapper alone is NOT enough: the report contained only .wd-heading.
    // Never mistake OUR injected fallback for a pre-existing Woodmart cart.
    var matches = target.querySelectorAll('.woocommerce-mini-cart, .woocommerce-mini-cart__empty-message, .wd-empty-mini-cart');
    for (var i=0; i<matches.length; i++) {
      if (!matches[i].closest('.pgg-hdr__mini-fallback')) return true;
    }
    return false;
  }
  function miniFallback(target) {
    var existing = target.querySelector('.pgg-hdr__mini-fallback');
    if (existing) return existing;
    var holder = document.createElement('div');
    holder.className = 'pgg-hdr__mini-fallback';
    holder.setAttribute('aria-live', 'polite');
    target.appendChild(holder);
    return holder;
  }
  function miniNotice(holder, text, error) {
    while (holder.firstChild) holder.removeChild(holder.firstChild);
    var status = document.createElement('div');
    status.className = 'pgg-hdr__mini-notice' + (error ? ' is-error' : '');
    status.textContent = text;
    holder.appendChild(status);
    if (error) holder.appendChild(makeLink('رفتن به صفحه سبد خرید', config.cart || '/', 'pgg-hdr__mini-cart-link'));
  }
  function showInitialMiniSkeleton(target) {
    if (!target.matches('.cart-widget-side') || target.querySelector('.pgg-hdr__mini-skeleton')) return;
    var skeleton = document.createElement('div');
    skeleton.className = 'pgg-hdr__mini-skeleton';
    skeleton.setAttribute('role', 'status');
    var label = document.createElement('div');
    label.className = 'pgg-hdr__mini-skeleton-label';
    label.textContent = 'در حال دریافت سبد خرید…';
    skeleton.appendChild(label);
    for (var i = 0; i < 2; i++) {
      var placeholder = document.createElement('div');
      placeholder.className = 'pgg-hdr__mini-skeleton-row';
      placeholder.setAttribute('aria-hidden', 'true');
      skeleton.appendChild(placeholder);
    }
    target.appendChild(skeleton);
    target.classList.add('pgg-hdr--mini-initial-loading');
  }
  function hideInitialMiniSkeleton(target) {
    var skeleton = target.querySelector('.pgg-hdr__mini-skeleton');
    if (!skeleton) return;
    target.classList.remove('pgg-hdr--mini-initial-loading');
    skeleton.remove();
  }
  function miniCartStructure(html, lines) {
    var template = document.createElement('template');
    template.innerHTML = html;
    // Ignore only fields that the confirmed cart data can update in place.
    template.content.querySelectorAll('.mini_cart_item, .woocommerce-mini-cart-item').forEach(function (row) {
      var item = lines[cartKey(row)];
      var price = row.querySelector('.cart-info > .quantity');
      if (item && item.unit_price_html && price) price.textContent = '';
    });
    template.content.querySelectorAll('.woocommerce-mini-cart__total').forEach(function (subtotal) {
      var amount = subtotal.querySelector('.woocommerce-Price-amount');
      if (amount) amount.textContent = '';
    });
    return template.innerHTML;
  }
  function applyMiniCartData(target, data) {
    cartNonce = data.nonce || '';
    cartLines = data.lines || {};
    if (typeof data.html === 'string') {
      var content = target.querySelector('.widget_shopping_cart_content');
      if (content) {
        var fallback = target.querySelector('.pgg-hdr__mini-fallback');
        if (fallback) fallback.remove();
      } else {
        content = miniFallback(target);
      }
      var previous = cartMarkup.get(target);
      var structure = miniCartStructure(data.html, cartLines);
      if (!previous || previous.content !== content || previous.structure !== structure ||
          previous.firstElement !== content.firstElementChild) {
        var scroller = content.querySelector('.wd-scroll-content');
        var scrollTop = scroller ? scroller.scrollTop : 0;
        content.innerHTML = data.html;
        scroller = content.querySelector('.wd-scroll-content');
        if (scroller) scroller.scrollTop = scrollTop;
      }
      cartMarkup.set(target, {
        content:content, structure:structure, firstElement:content.firstElementChild,
        generation:cartGeneration, fetchedAt:Date.now()
      });
      var oldError = target.querySelector('[data-pgg-cart-refresh-error]');
      if (oldError) oldError.remove();
      hideInitialMiniSkeleton(target);
    }
    paintQuantities(target);
    updateNativeTotals(target, data);
  }
  function drainMiniCartQueue() {
    while (!cartRequest && !cartMutating && cartReloadTargets.size) {
      var next = cartReloadTargets.values().next().value;
      cartReloadTargets.delete(next);
      if (next.isConnected && isMiniCartVisible(next) && !freshMiniCartMarkup(next)) loadMiniCart(next, false);
    }
  }
  function freshMiniCartMarkup(target) {
    var previous = cartMarkup.get(target);
    return previous && previous.generation === cartGeneration && Date.now() - previous.fetchedAt < 10000;
  }
  function loadMiniCart(target, force) {
    if (!target) return;
    var hasNative = nativeCartPresent(target);
    var holder = hasNative ? null : miniFallback(target);
    if (hasNative) {
      var stale = target.querySelector('.pgg-hdr__mini-fallback');
      if (stale) stale.remove();
    }
    if (!config.miniCartUrl || typeof window.fetch !== 'function') {
      if (holder) miniNotice(holder, 'برای مشاهده کالاها، صفحه سبد خرید را باز کنید.', true);
      return;
    }
    if (!cartMarkup.has(target)) showInitialMiniSkeleton(target);
    if (!force && freshMiniCartMarkup(target)) {paintQuantities(target);return;}
    if (cartMutating || cartRequest) {
      if (cartRequestTarget !== target || cartRequestGeneration !== cartGeneration) cartReloadTargets.add(target);
      return;
    }
    if (holder && !cartMarkup.has(target)) miniNotice(holder, 'در حال دریافت سبد خرید…', false);
    cartReloadTargets.delete(target);
    var generation=cartGeneration;
    var controller=new AbortController();
    var deadline=setTimeout(function(){controller.abort();},10000);
    target.setAttribute('aria-busy','true');
    var request = fetch(config.miniCartUrl, {
      signal:controller.signal,
      credentials:'same-origin', cache:'no-store',
      headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}
    });
    cartRequest = request; cartRequestTarget = target; cartRequestGeneration = generation;
    request.then(function(res){if(!res.ok)throw new Error('cart HTTP '+res.status);return res.json();})
      .then(function(data){
        if(generation!==cartGeneration){
          if (!freshMiniCartMarkup(target)) cartReloadTargets.add(target);
          return;
        }
        if(!data || !data.success || !data.data || typeof data.data.html !== 'string') throw new Error('cart invalid');
        applyMiniCartData(target, data.data);
      }).catch(function(){
        if(generation!==cartGeneration){
          if (!freshMiniCartMarkup(target)) cartReloadTargets.add(target);
          return;
        }
        hideInitialMiniSkeleton(target);
        if(!holder && !target.querySelector('[data-pgg-cart-refresh-error]')){
          var notice=makeLink('به‌روزرسانی سبد انجام نشد؛ مشاهده سبد خرید',config.cart || '/cart/','pgg-hdr__mini-notice is-error');
          notice.setAttribute('data-pgg-cart-refresh-error','');notice.setAttribute('role','status');target.appendChild(notice);
        }
        if (holder && holder.isConnected) miniNotice(holder, 'دریافت سبد خرید انجام نشد. دوباره تلاش کنید.', true);
      }).finally(function(){
        clearTimeout(deadline);target.removeAttribute('aria-busy');
        if(cartRequest === request){cartRequest=null;cartRequestTarget=null;}
        drainMiniCartQueue();
      });
  }
  function reset(target) {
    if (!target) return;
    target.classList.remove('wd-opened');
    target.removeAttribute('data-pgg-hdr-panel-open');
    target.removeAttribute('aria-modal');
  }
  function close(focus) {
    var previous = active;
    active = null;
    reset(previous);
    var other = allOpened().length > 0;
    var remaining = other ? (document.querySelector('.mobile-nav.wd-opened') ? 'menu' : 'cart') : null;
    lockPage(other && isMobile(), remaining);
    setOverlay(other);
    if (!other && shadeCreated && shade && shade.parentNode) {
      shade.parentNode.removeChild(shade);
      shade = null; shadeCreated = false;
    }
    updateButtons();
    if (focus && launcher && launcher.isConnected && launcher.focus) {
      try {launcher.focus({preventScroll:true});} catch (e) {launcher.focus();}
    }
    launcher = null;
  }
  document.addEventListener('pgg:navigate',function(){
    allOpened().forEach(reset);close(false);
    var search=document.querySelector('.wd-search-full-screen.wd-opened');
    if(search)search.classList.remove('wd-opened');
    document.body.classList.remove('wd-search-opened');
  });
  function show(type, from) {
    var target = panel(type) || makeFallback(type);
    if (!target) return false;
    if (active === target && target.classList.contains('wd-opened')) {
      close(true); return true;
    }
    allOpened().forEach(function (opened) { if (opened !== target) reset(opened); });
    if (active && active !== target) reset(active);
    active = target; launcher = from;
    if (type === 'menu') ensureMenu(target);
    if (type === 'cart') paintQuantities(target);
    target.classList.add('wd-opened');
    target.setAttribute('data-pgg-hdr-panel-open', '1');
    target.setAttribute('role', 'dialog');
    target.setAttribute('aria-modal', 'true');
    if (!target.getAttribute('aria-label')) target.setAttribute('aria-label', type === 'menu' ? 'فهرست و دسته‌بندی‌های فروشگاه' : 'سبد خرید');
    lockPage(true, type); setOverlay(true); updateButtons();
    if (type === 'cart') loadMiniCart(target, false);
    return true;
  }
  document.addEventListener('click', function (event) {
    if (event.target && event.target.closest && event.target.closest('.pgg-hdr__mini-removing')) {
      event.preventDefault();
      event.stopImmediatePropagation();
      return;
    }
    var removeButton=event.target && event.target.closest && event.target.closest('.cart-widget-side .remove_from_cart_button, .wd-dropdown-cart .remove_from_cart_button');
    if(removeButton && window.PGGCartSync && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && !event.button){
      event.preventDefault();event.stopImmediatePropagation();changeCartQuantity(removeButton,true);return;
    }
    var quantityButton = event.target && event.target.closest && event.target.closest('.cart-widget-side .pgg-hdr__mini-qty [data-pgg-mini-step], .wd-dropdown-cart .pgg-hdr__mini-qty [data-pgg-mini-step]');
    if (quantityButton && quantityButton.closest('.cart-widget-side, .wd-dropdown-cart')) {
      event.preventDefault(); event.stopImmediatePropagation();
      if (!quantityButton.disabled) changeCartQuantity(quantityButton);
      return;
    }
    var trigger = findTrigger(event.target);
    if (trigger && isMobile() && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && (event.button === undefined || event.button === 0)) {
      if (touchTimer !== null) {clearTimeout(touchTimer); touchTimer=null; touchButton=null;}
      if (show(trigger.type, trigger.button)) {
        event.preventDefault(); event.stopImmediatePropagation();
      }
      return;
    }
    if (!active || !event.target || !event.target.closest) return;
    var tab = event.target.closest('.mobile-nav [data-pgg-ms-tab]');
    if (tab && active.contains(tab)) {
      var categories = tab.getAttribute('data-pgg-ms-tab') === 'categories';
      var list = active.querySelector('#pgg-ms-category-panel');
      if (list) {
        event.preventDefault();
        active.classList.toggle('pgg-ms--categories', categories);
        list.hidden = !categories;
        active.querySelectorAll('[data-pgg-ms-tab]').forEach(function (button) {
          var selected = (button.getAttribute('data-pgg-ms-tab') === 'categories') === categories;
          button.classList.toggle('is-active', selected);
          button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
      }
      return;
    }
    var shadeHit = event.target.closest('.wd-close-side');
    var closeHit = event.target.closest('.cart-widget-side .close-side-widget a, .mobile-nav [data-pgg-ms-close], .mobile-nav .close-side-widget a');
    if (shadeHit || (closeHit && active.contains(closeHit))) {
      event.preventDefault(); event.stopImmediatePropagation(); close(true);
    }
  }, true);
  if (window.PointerEvent) {
    document.addEventListener('pointerup', function (event) {
      if (event.pointerType !== 'touch' || !isMobile()) return;
      var found = findTrigger(event.target);
      if (!found) return;
      if (touchTimer !== null) clearTimeout(touchTimer);
      touchButton = found;
      // Fallback only when another script cancels the synthesized click.
      touchTimer = setTimeout(function () {
        var fallback = touchButton;
        touchTimer = null; touchButton = null;
        if (fallback && fallback.button && fallback.button.isConnected) show(fallback.type, fallback.button);
      }, 380);
    }, true);
  }
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && active) {event.preventDefault(); close(true);}
  }, true);
  // Woodmart's desktop header cart is often a dropdown, not .cart-widget-side.
  // Load its editable cart lines only on user intent; no new page-load requests.
  function desktopMiniIntent(node) {
    if (!node || isMobile() || !node.closest) return;
    var host = node.closest('.wd-header-cart, .wd-dropdown-cart');
    if (!host) return;
    var target = host.matches(desktopMiniSelector) ? host : host.querySelector(desktopMiniSelector);
    if (target && target.querySelector('.woocommerce-mini-cart')) {
      paintQuantities(target);
      loadMiniCart(target, false);
    }
  }
  document.addEventListener('pointerover', function (event) { desktopMiniIntent(event.target); }, {passive:true});
  document.addEventListener('focusin', function (event) { desktopMiniIntent(event.target); }, true);
  function watch() {
    ['menu', 'cart'].forEach(function (type) {
      var el = panel(type);
      if (!el || watched.indexOf(el) !== -1) return;
      watched.push(el);
      // Do not treat later theme mutations as an instruction to make two drawers.
      new MutationObserver(function () {
        if (active === el && !el.classList.contains('wd-opened')) close(false);
        if (type === 'cart' && el.classList.contains('wd-opened') && active !== el) loadMiniCart(el, false);
        updateButtons();
      }).observe(el, {attributes:true, attributeFilter:['class']});
      if (type === 'cart') {
        // Apply the layout immediately; live prices and quantity controls wait for the private cart response.
        paintQuantities(el);
        // Native Woodmart replaces mini-cart rows after fragments refresh.
        // Re-decorate only when WooCommerce actually changes its DOM.
        var queued=false;
        new MutationObserver(function(changes){
          if(!el.classList.contains('wd-opened') || queued) return;
          if(!changes.some(function(c){return c.type==='childList' && (c.addedNodes.length || c.removedNodes.length);})) return;
          queued=true;
          Promise.resolve().then(function(){queued=false;paintQuantities(el);});
        }).observe(el,{childList:true,subtree:true});
        if(el.classList.contains('wd-opened')) loadMiniCart(el,false);
      }
    });
    updateButtons();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch, {once:true});
  else watch();
  window.addEventListener('load', watch, {once:true});
  function isMiniCartVisible(target) {
    if (target.matches('.cart-widget-side')) return target.classList.contains('wd-opened');
    if (isMobile()) return false;
    var host = target.closest('.wd-header-cart') || target;
    return host.matches(':hover') || host.contains(document.activeElement);
  }
  function refreshVisibleMiniCarts() {
    var cart = panel('cart');
    if (cart && isMiniCartVisible(cart)) loadMiniCart(cart, false);
    document.querySelectorAll(desktopMiniSelector).forEach(function (dropdown) {
      if (isMiniCartVisible(dropdown)) loadMiniCart(dropdown, false);
    });
    drainMiniCartQueue();
  }
  function scheduleMiniCartRefresh() {
    clearTimeout(cartRefreshTimer);
    // WooCommerce may emit several fragment/total events for one transition.
    cartRefreshTimer = setTimeout(refreshVisibleMiniCarts, 100);
  }
  if (window.jQuery) {
    window.jQuery(function ($) {
      $(document.body).on('added_to_cart removed_from_cart wc_fragments_refreshed updated_cart_totals', function () {
        cartGeneration++;
        scheduleMiniCartRefresh();
      });
    });
  }
  document.addEventListener('pgg_home_cart_refresh',function(event){
    var detail = event.detail || {};
    // Drawer mutations invalidate readers before posting. A confirmed removal
    // already includes replacement HTML for the affected drawer.
    if (!detail.miniCartTarget) cartGeneration++;
    if (detail.miniCartRendered) cartReloadTargets.delete(detail.miniCartTarget);
    scheduleMiniCartRefresh();
  });
  document.addEventListener('pgg_home_cart_updated', function (event) {
    var detail = event.detail || {};
    cardMutationPending = !!detail.total_pending;
    cartMutating=Object.keys(pendingKeys).length>0 || cardMutationPending;
    if(cartMutating){
      document.querySelectorAll('.cart-widget-side.wd-opened, .wd-dropdown-cart.wd-opened').forEach(function(el){el.setAttribute('aria-busy','true');});
      return;
    }
    if (detail.cart_changed) {
      cartGeneration++;
      scheduleMiniCartRefresh();
    } else if (cartReloadTargets.size) {
      scheduleMiniCartRefresh();
    } else if (!cartRequest) {
      document.querySelectorAll('.cart-widget-side.wd-opened, .wd-dropdown-cart.wd-opened').forEach(function (el) {
        el.removeAttribute('aria-busy');
      });
    }
  });
})();
