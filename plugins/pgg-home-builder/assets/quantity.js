/* Petgoogooli Home Builder 2.3.2 — instant mobile feedback, debounced cart updates.
   User-specific quantities are NEVER written to cacheable homepage HTML. */
(function () {
  'use strict';
  var cfg = window.PGGHomeQuantity || {};
  var mayHaveElementorCards = !!(window.PGGWoodmartElementorCardsEnabled &&
    (window.PGGWoodmartElementorCardsSitewide || document.querySelector('.pgg-wdb-enable')));
  if (!cfg.stateUrl || !cfg.updateUrl || (!document.querySelector('[data-pgg-qty-product]') && !document.querySelector('[data-pgg-floating-cart]') && !document.querySelector('[data-pgg-shop]') && !document.querySelector('[data-pgg-dynamic]') && !mayHaveElementorCards)) return;

  var confirmed = Object.create(null);
  var pending = Object.create(null); // unsent local changes
  var inFlight = Object.create(null); // optimistic changes sent but not confirmed
  var errors = Object.create(null);
  var stateTicket = 0;
  var loaded = false, statePromise = null, flushTimer = 0;
  var running = false, fragmentTimer = 0, fragmentRequest = 0;
  var cartRevision = 0, refreshAfterMutation = false, repaintFrame = 0, cartChanged = false;
  var cartCount = 0, cartTotalText = '', cartTotalNote = '', lastCartEvent = 'added_to_cart', dispatchingOwnFragments = false;
  var cartEligibleAmount = null;
  function hasCartHint() {
    if (cfg.authenticatedCart) return true;
    // Public WooCommerce cookies are only hints to hydrate. The server owns all quantities.
    return /(?:^|;\s*)(?:woocommerce_items_in_cart=1|woocommerce_cart_hash=[^;]+)(?:;|$)/.test(document.cookie);
  }
  function qty(v) { return Math.max(0, Number(v) || 0); }
  function fa(v) { try { return Number(v).toLocaleString('fa-IR'); } catch (e) { return String(v); } }
  function count(map, id) { return Number(map[id] || 0); }
  function displayed(id) { return Math.max(0, count(confirmed, id) + count(inFlight, id) + count(pending, id)); }
  function controls(id) { return document.querySelectorAll('[data-pgg-qty-product="' + id + '"]'); }
  function paint(el) {
    var id = Number(el.getAttribute('data-pgg-qty-product')) || 0;
    var q = displayed(id), isPending = !!count(inFlight, id) || !!count(pending, id);
    var minus = el.querySelector('[data-pgg-qty-change="minus"]');
    // The PDP has a full-width first-add CTA and a compact + button after
    // adding. Keep BOTH in sync with WooCommerce limits and sold-individually.
    var plusButtons = el.querySelectorAll('[data-pgg-qty-change="plus"]');
    var value = el.querySelector('[data-pgg-qty-value]');
    var err = el.querySelector('[data-pgg-qty-error]');
    var max = qty(el.getAttribute('data-pgg-qty-max'));
    var single = el.getAttribute('data-pgg-qty-single') === '1';
    el.setAttribute('data-quantity', String(q));
    el.setAttribute('data-pgg-qty-pending', isPending ? '1' : '0');
    el.setAttribute('aria-busy', isPending ? 'true' : 'false');
    if (value) { value.textContent = fa(q); value.setAttribute('aria-label', fa(q) + ' عدد در سبد'); }
    // Buttons stay tappable while the network is busy; further taps are coalesced.
    if (minus) minus.disabled = q <= 0;
    plusButtons.forEach(function (plus) { plus.disabled = (single && q >= 1) || (max > 0 && q >= max); });
    if (err) { err.textContent = errors[id] || ''; err.classList.toggle('is-visible', !!errors[id]); }
  }
  function paintProduct(id) { controls(id).forEach(paint); }
  function paintAll() { document.querySelectorAll('[data-pgg-qty-product]').forEach(paint); }
  function paintAfterSwap() {
    if (repaintFrame) return;
    repaintFrame = requestAnimationFrame(function () { repaintFrame = 0; paintAll(); });
  }
  function broadcastCart() {
    var delta = 0;
    Object.keys(pending).forEach(function (id) { delta += count(pending, id); });
    Object.keys(inFlight).forEach(function (id) { delta += count(inFlight, id); });
    var predicted = Math.max(0, cartCount + delta);
    var calculating = !!nextPendingId() || running || (!loaded && !!statePromise);
    document.querySelectorAll('[data-pgg-cart-count]').forEach(function (el) { el.textContent = fa(predicted); });
    // Woodmart cart counter is cheap to update; rebuilding its mini-cart HTML isn't.
    document.querySelectorAll('.wd-header-cart .wd-cart-number').forEach(function (el) {
      if (!el.children.length) el.textContent = fa(predicted);
      else if (el.firstChild && el.firstChild.nodeType === 3) el.firstChild.textContent = fa(predicted);
    });
    var snapshot = {cart_count: predicted, confirmed_cart_count: cartCount, cart_total_text: cartTotalText, total_note: cartTotalNote, total_pending: calculating, loaded: loaded};
    if (cartEligibleAmount !== null) snapshot.cart_eligible_amount = cartEligibleAmount;
    if (cartChanged && !calculating) {
      snapshot.cart_changed = true;
      cartChanged = false;
    }
    window.PGGHomeCartState = snapshot;
    document.dispatchEvent(new CustomEvent('pgg_home_cart_updated', {detail: snapshot}));
  }
  function notifyCount(number) {
    cartCount = qty(number);
    broadcastCart();
  }
  function responseJSON(res) {
    return res.json().then(function (body) {
      if (!res.ok || !body || !body.success) throw Error((body && body.data && body.data.message) || 'ارتباط با سبد خرید برقرار نشد');
      return body.data || {};
    });
  }
  function applyServer(data) {
    if (!data || !data.items || typeof data.items !== 'object') throw Error('وضعیت سبد خرید معتبر نیست');
    confirmed = data.items;
    loaded = true;
    if (typeof data.cart_total_text === 'string') cartTotalText = data.cart_total_text;
    if (typeof data.total_note === 'string') cartTotalNote = data.total_note;
    if (typeof data.cart_eligible_amount === 'number') cartEligibleAmount = data.cart_eligible_amount;
    if (typeof data.cart_count === 'number') notifyCount(data.cart_count);
    paintAll();
  }
  function readState() {
    var get=window.PGGCartSync ? window.PGGCartSync.json : function(url,opts){return fetch(url,opts).then(responseJSON);};
    return get(cfg.stateUrl, {
      method: 'GET', credentials: 'same-origin', cache: 'no-store',
      headers: {'X-Requested-With': 'XMLHttpRequest'}
    });
  }
  function fetchState() {
    // A GET started before a cart mutation must never overwrite a newer POST response.
    var launchedAt = cartRevision, ticket = ++stateTicket;
    var request = readState().then(function (data) {
      if (ticket===stateTicket && cartRevision === launchedAt && !running) applyServer(data);
      return data;
    });
    statePromise = request;
    request.then(function () { if (statePromise === request) statePromise = null; },
                 function () { if (statePromise === request) {statePromise = null;broadcastCart();} });
    return request;
  }
  function track(name, id, delta) {
    document.dispatchEvent(new CustomEvent(name, {detail: {product_id: id, delta: delta}}));
  }
  function fragmentsSoon() {
    if(window.PGGHomeMiniCartManaged)return; // Confirmed cart events refresh the shared drawer once.
    if (!cfg.fragmentsUrl) return;
    // Expensive mini-cart HTML is fetched ONLY while its drawer is actually visible.
    // Closing/opening the drawer can request a fresh fragment on demand.
    if (!document.querySelector('.cart-widget-side.wd-opened, .wd-dropdown-cart.wd-opened')) return;
    clearTimeout(fragmentTimer);
    var ticket = ++fragmentRequest;
    fragmentTimer = setTimeout(function () {
      if (running || Object.keys(pending).some(function (id) { return count(pending, id) !== 0; })) {
        fragmentsSoon(); return;
      }
      if (document.visibilityState === 'hidden') return;
      fetch(cfg.fragmentsUrl, {method: 'GET', credentials: 'same-origin', cache: 'no-store',
        headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(responseJSON).then(function (data) {
          if (ticket !== fragmentRequest || !data.fragments) return;
          if (window.jQuery && window.jQuery.fn) {
            // The empty button avoids duplicate UTM product cart_add tracking.
            dispatchingOwnFragments = true;
            try { window.jQuery(document.body).trigger(lastCartEvent, [data.fragments, data.cart_hash, window.jQuery()]); }
            finally { dispatchingOwnFragments = false; }
          } else {
            Object.keys(data.fragments).forEach(function (sel) {
              try { document.querySelectorAll(sel).forEach(function (el) {
                var t = document.createElement('template'); t.innerHTML = data.fragments[sel];
                if (t.content.firstElementChild) el.replaceWith(t.content.firstElementChild);
              }); } catch (e) { /* A third-party selector must not break cart controls. */ }
            });
          }
        }).catch(function () { /* Cart is already updated; mini-cart can refresh on navigation. */ });
    }, 1000);
  }
  function nextPendingId() {
    return Object.keys(pending).find(function (key) { return count(pending, key) !== 0; });
  }
  function schedule() {
    clearTimeout(flushTimer);
    flushTimer = setTimeout(flush, 145); // groups rapid taps into one request
  }
  function flush() {
    if (running) return;
    var id = nextPendingId();
    if (id === undefined) return;
    var delta = count(pending, id);
    delete pending[id];
    inFlight[id] = delta;
    running = true;
    paintProduct(id);
    broadcastCart();
    var sync=window.PGGCartSync;
    var execute=sync ? sync.run : function(task){return task();};
    var writeAttempted = false;
    var previousQuantity;
    var action;
    execute(async function(){
      // Rebase the user's delta inside the shared tab lock, never on a stale card.
      var fresh = await readState();
      if (!fresh.items || !fresh.nonce) throw Error('وضعیت سبد معتبر نیست');
      var latest=count(fresh.items,id);
      previousQuantity = latest;
      var data=new URLSearchParams({nonce:String(fresh.nonce || ''),product_id:String(id),quantity:String(Math.max(0,latest+delta)),expected_quantity:String(latest)});
      var options={method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','X-Requested-With':'XMLHttpRequest'},body:data.toString()};
      writeAttempted = true;
      if(sync)return sync.json(cfg.updateUrl,options);
      return fetch(cfg.updateUrl,Object.assign(options,{credentials:'same-origin',cache:'no-store'})).then(responseJSON);
    }).then(function (payload) {
      // Keep subsequent taps in pending; server state contains only confirmed changes.
      delete inFlight[id];
      ++cartRevision; // invalidate any GET started before this confirmed mutation
      applyServer(payload);
      delete errors[id];
      var actualDelta = Number(payload.delta) || 0;
      if (actualDelta > 0) track('pgg_home_cart_success', Number(id), actualDelta);
      if (actualDelta !== 0) {
        cartChanged = true;
        lastCartEvent = actualDelta > 0 ? 'added_to_cart' : 'removed_from_cart';
        fragmentsSoon();
        var newQuantity = count(payload.items, id);
        if (actualDelta > 0 && newQuantity > previousQuantity) {
          action = previousQuantity === 0 ? 'add' : 'increase';
        } else if (actualDelta < 0 && newQuantity < previousQuantity) {
          action = newQuantity === 0 ? 'remove' : 'decrease';
        }
      }
    }).catch(function (e) {
      delete inFlight[id];
      delete pending[id]; // no speculative retry of a potentially processed mutation
      errors[id] = (e && e.message) || 'ثبت تعداد انجام نشد؛ دوباره تلاش کنید.';
      paintProduct(id);
      broadcastCart();
      document.dispatchEvent(new CustomEvent('pgg_home_cart_error',{detail:{message:errors[id]}}));
      // A timed-out/failed POST may still have reached WooCommerce.
      // Recover from the authoritative cart AFTER the mutation leaves the critical path.
      if (writeAttempted) {
        cartChanged = true;
        refreshAfterMutation = true;
      }
    }).finally(function () {
      running = false;
      paintProduct(id);
      broadcastCart();
      if (action) {
        document.dispatchEvent(new CustomEvent('pgg_home_cart_action', {
          detail: {action: action, source: 'product', count: cartCount}
        }));
      }
      if (refreshAfterMutation) {
        refreshAfterMutation = false;
        fetchState(true).catch(function () {});
      }
      if (nextPendingId() !== undefined) schedule();
    });
  }
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest && ev.target.closest('button[data-pgg-qty-change]');
    if (!btn) return;
    var box = btn.closest('[data-pgg-qty-product]');
    if (!box) return;
    ev.preventDefault(); ev.stopPropagation();
    var id = Number(box.getAttribute('data-pgg-qty-product')) || 0;
    var direction = btn.getAttribute('data-pgg-qty-change');
    if (!id || (direction !== 'plus' && direction !== 'minus') || btn.disabled) return;
    var old = displayed(id), next = old + (direction === 'plus' ? 1 : -1);
    var max = qty(box.getAttribute('data-pgg-qty-max'));
    if (next < 0 || (max > 0 && next > max) || (box.getAttribute('data-pgg-qty-single') === '1' && next > 1)) return;
    delete errors[id];
    pending[id] = count(pending, id) + (direction === 'plus' ? 1 : -1);
    if (pending[id] === 0) delete pending[id];
    // Paint immediately, before any network, cart totals, jQuery or timers.
    paintProduct(id);
    broadcastCart();
    if (direction === 'plus') track('pgg_home_cart_intent', id, 1);
    schedule();
  }, true);

  document.querySelectorAll('[data-pgg-product-results]').forEach(function (node) {
    if ('MutationObserver' in window) new MutationObserver(paintAfterSwap).observe(node, {childList: true});
  });
  // Explicit handshake for the AJAX shop filter replacement; never refetch cart on sorting.
  document.addEventListener('pgg_home_shop_cards_updated', paintAfterSwap);
  document.addEventListener('pgg:cards-inserted', paintAfterSwap);
  // WooCommerce/Woodmart actions outside the Home Builder quantity control:
  // refetch the private cart state, never take a cart total from cached HTML.
  var externalTimer = 0;
  if (window.jQuery && window.jQuery.fn) {
    window.jQuery(document.body).on('added_to_cart removed_from_cart', function () {
      if (dispatchingOwnFragments) return; // Do not reload private state for our own reconciliation event.
      if(window.PGGCartSync)window.PGGCartSync.changed();
      ++cartRevision;
      clearTimeout(externalTimer);
      externalTimer = setTimeout(function () {
        if (running) refreshAfterMutation = true;
        else fetchState().catch(function () {});
      }, 250);
    });
  }
  document.addEventListener('pgg_home_cart_refresh', function (event) {
    var fromDrawer = event.detail && event.detail.miniCartTarget;
    if (!fromDrawer && !loaded && !statePromise && !running && !hasCartHint()) return;
    ++cartRevision;
    if (running) refreshAfterMutation = true;
    else fetchState().catch(function () {});
  });
  // If a Woodmart mini-cart opens later, render it only then, off the touch path.
  document.addEventListener('click', function (ev) {
    if (!ev.target.closest || !ev.target.closest('.wd-header-cart, .wd-toolbar .wd-header-cart')) return;
    setTimeout(fragmentsSoon, 250);
  }, {passive: true});
  window.PGGHomeQuantityControllerReady = true;
  if (hasCartHint()) fetchState().catch(function () { /* The first tap reads private state again. */ });
})();
