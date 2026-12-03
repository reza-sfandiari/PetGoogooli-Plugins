/* Shopping start: explicit confirmation before clearing the current WooCommerce cart.
 * All URLs are derived by WordPress for the CURRENT installation (Stage or Production).
 */
(function () {
  'use strict';
  function init() {
  var entry = document.querySelector('a.pgg-dynamic-floating-entry');
  if (!entry || entry.dataset.pggStartBound === '1') return;
  entry.dataset.pggStartBound = '1';
  var config = window.PGGHomeDiscoveryEntry || {};
  var busy = false;

  function originSafe(value) {
    if (!value) throw new Error('نشانی سرویس خرید تنظیم نشده است.');
    var url = new URL(value, window.location.href);
    if (url.origin !== window.location.origin) throw new Error('نشانی سرویس خرید با دامنه فعلی مطابقت ندارد.');
    return url.href;
  }
  function errorMessage(result, fallback) {
    return result && result.data && result.data.message ? String(result.data.message) : fallback;
  }
  async function clearCart() {
    var tokenUrl = originSafe(config.tokenUrl);
    var clearUrl = originSafe(config.clearUrl);
    var tokenResponse = await fetch(tokenUrl, {credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json','Cache-Control':'no-cache'}});
    var tokenData = await tokenResponse.json().catch(function(){return null;});
    if (!tokenResponse.ok || !tokenData || !tokenData.nonce) {
      throw new Error('دریافت مجوز بازنشانی سبد ممکن نشد. لطفاً دوباره تلاش کنید.');
    }
    var body = new URLSearchParams({action:'pgg_home_discovery_clear_cart',nonce:tokenData.nonce});
    var response = await fetch(clearUrl, {
      method:'POST',credentials:'same-origin',cache:'no-store',
      headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8','Accept':'application/json'},
      body:body.toString()
    });
    var result = await response.json().catch(function(){return null;});
    if (!response.ok || !result || result.success !== true) {
      throw new Error(errorMessage(result,'سبد خرید خالی نشد. لطفاً دوباره تلاش کنید.'));
    }
  }
  entry.addEventListener('click', async function(event) {
    // Ordinary click: show confirmation and clear the session before following the link.
    // Do not hijack new-tab or download semantics.
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (busy) return;
    if (!window.confirm('برای شروع خرید جدید، تمام محصولات سبد خرید فعلی حذف می‌شوند. آیا سبد را خالی کنیم و به صفحه اصلی برویم؟')) return;
    busy = true;
    entry.setAttribute('aria-busy','true');
    entry.classList.add('is-clearing');
    try {
      var homeUrl = originSafe(entry.getAttribute('href'));
      await clearCart();
      window.location.assign(homeUrl);
    } catch(error) {
      window.alert(error && error.message ? error.message : 'خالی کردن سبد خرید انجام نشد. دوباره تلاش کنید.');
    } finally {
      busy = false;
      entry.removeAttribute('aria-busy');
      entry.classList.remove('is-clearing');
    }
  });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
}());
