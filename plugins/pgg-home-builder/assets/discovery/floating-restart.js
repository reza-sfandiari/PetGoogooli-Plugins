/* Petgoogooli Home Builder v2.7.80 — deliberate reset + home redirect. */
(function () {
  'use strict';
  function ready() {
    var button = document.querySelector('[data-pgg-discovery-reset]');
    if (!button || button.dataset.pggRestartBound === '1') return;
    button.dataset.pggRestartBound = '1';
    var label = button.querySelector('[data-pgg-reset-label]');
    var originalLabel = label ? label.textContent : 'شروع دوباره';
    var busy = false, confirming = false, dockTimer = 0;
    var expandedLabel = button.getAttribute('data-pgg-reset-expanded-label') || button.getAttribute('aria-label') || originalLabel;
    var closeButton=document.querySelector('[data-pgg-restart-close]');
    var expandedAt = 0;
    function dock(force) {
      clearTimeout(dockTimer);
      if (busy || confirming || (!force && (button.contains(document.activeElement) || button.matches(':hover')))) return;
      button.classList.add('pgg-restart--docked');
      if(closeButton)closeButton.hidden=true;
      button.setAttribute('aria-label', 'نمایش دکمه شروع دوباره');
      button.setAttribute('aria-expanded', 'false');
      button.setAttribute('title', 'شروع دوباره');
    }
    function scheduleDock() { clearTimeout(dockTimer); dockTimer = setTimeout(dock, 5000); }
    function expand() {
      expandedAt = window.scrollY || 0;
      button.classList.remove('pgg-restart--docked');
      if(closeButton)closeButton.hidden=false;
      button.setAttribute('aria-label', expandedLabel);
      button.setAttribute('aria-expanded', 'true');
      button.removeAttribute('title');
      scheduleDock();
    }
    button.addEventListener('blur', scheduleDock);
    button.addEventListener('mouseleave', scheduleDock);
    button.addEventListener('keydown', function(event) {
      if(event.key === 'Escape' && !busy && !confirming) {
        button.blur(); dock(true);
      }
    });
    if(closeButton)closeButton.addEventListener('click',function(){
      if(busy || confirming)return;
      dock(true);button.focus({preventScroll:true});
    });
    window.addEventListener('scroll', function () {
      if (button.classList.contains('pgg-restart--docked')) return;
      if (Math.abs((window.scrollY || 0) - expandedAt) >= 16) dock(true);
    }, {passive:true});
    dock(true);
    var controls=button.parentElement;
    if(controls && controls.id==='pgg-restart-controls'){
      var frame=0;
      var previousBottom = '';
      var obstacles = document.querySelectorAll('.scrollToTop,.wd-scroll-to-top,[data-scroll-to-top]');
      function place(){
        frame=0;
        var box = controls.getBoundingClientRect();
        var bottom = 0;
        obstacles.forEach(function (obstacle) {
          var rect = obstacle.getBoundingClientRect();
          if (!rect.width || !rect.height || rect.top < 0 || rect.top >= window.innerHeight ||
              box.left >= rect.right + 8 || box.right <= rect.left - 8) return;
          var style = window.getComputedStyle(obstacle);
          if (style.visibility !== 'visible' || Number(style.opacity) === 0 || style.pointerEvents === 'none') return;
          bottom = Math.max(bottom, window.innerHeight - rect.top + 10);
        });
        var position = Math.ceil(bottom) + 'px';
        if (position === previousBottom) return;
        previousBottom = position;
        controls.style.setProperty('--pgg-restart-avoid-bottom', position);
      }
      function schedulePlace(){if(!frame)frame=requestAnimationFrame(place);}
      window.addEventListener('resize',schedulePlace,{passive:true});
      var obstacleObserver = new MutationObserver(schedulePlace);
      var resizeObserver = window.ResizeObserver ? new ResizeObserver(schedulePlace) : null;
      if (resizeObserver) resizeObserver.observe(controls);
      obstacles.forEach(function (obstacle) {
        obstacleObserver.observe(obstacle, {attributes:true, attributeFilter:['class','style','data-collapsed','hidden']});
        obstacle.addEventListener('transitionend',schedulePlace);
        if (resizeObserver) resizeObserver.observe(obstacle);
      });
      place();
    }

    // A compact, keyboard-friendly confirmation instead of a generic browser dialog.
    // The fallback remains a native confirm if <dialog> is unavailable.
    function confirmReset() {
      if (!window.HTMLDialogElement || !window.HTMLDialogElement.prototype.showModal) {
        return Promise.resolve(window.confirm('همه کالاهای سبد خرید حذف می‌شوند و به صفحه اصلی برمی‌گردید. ادامه می‌دهید؟'));
      }
      return new Promise(function (resolve) {
        var dialog = document.createElement('dialog');
        dialog.className = 'pgg-reset-confirm';
        dialog.setAttribute('aria-labelledby', 'pgg-reset-confirm-title');
        dialog.innerHTML = '<div class="pgg-reset-confirm__mark" aria-hidden="true">🐾</div>' +
          '<h3 id="pgg-reset-confirm-title">شروع دوباره خرید؟</h3>' +
          '<p>تمام کالاهای موجود در سبد خرید حذف می‌شوند و به صفحه اصلی پت گوگولی برمی‌گردید. این کار قابل بازگشت نیست.</p>' +
          '<div class="pgg-reset-confirm__buttons">' +
          '<button type="button" class="pgg-reset-confirm__cancel">انصراف، حفظ سبد</button>' +
          '<button type="button" class="pgg-reset-confirm__ok">خالی‌کردن سبد</button></div>';
        document.body.appendChild(dialog);
        var approved = false;
        var closed = false;
        dialog.querySelector('.pgg-reset-confirm__ok').addEventListener('click', function () {approved = true; dialog.close();});
        dialog.querySelector('.pgg-reset-confirm__cancel').addEventListener('click', function () {dialog.close();});
        dialog.addEventListener('click', function (event) { if (event.target === dialog) dialog.close(); });
        dialog.addEventListener('close', function () {
          if (closed) return; closed = true; dialog.remove(); button.focus({preventScroll:true}); resolve(approved);
        }, {once:true});
        try {dialog.showModal(); dialog.querySelector('.pgg-reset-confirm__cancel').focus();}
        catch (error) {dialog.remove(); resolve(window.confirm('سبد خرید خالی شود و به صفحه اصلی برگردید؟'));}
      });
    }

    function setBusy(value, message) {
      busy = value;
      if(closeButton)closeButton.disabled=value;
      button.disabled = value;
      button.setAttribute('aria-busy', value ? 'true' : 'false');
      if (label) label.textContent = message || originalLabel;
    }
    button.addEventListener('click', async function (event) {
      event.preventDefault();
      if (busy || confirming) return;
      if (button.classList.contains('pgg-restart--docked')) { expand(); return; }
      clearTimeout(dockTimer);
      confirming = true;
      var confirmed;
      try { confirmed = await confirmReset(); }
      finally { confirming = false; }
      if (!confirmed) { scheduleDock(); return; }
      setBusy(true, 'در حال خالی‌کردن سبد…');
      try {
        // This endpoint returns a short-lived single-use token. Never use a
        // token embedded in cached HTML (guest carts may be different).
        var tokenUrl = button.getAttribute('data-pgg-reset-token-url');
        var ajaxUrl = button.getAttribute('data-pgg-reset-ajax-url');
        var homeUrl = button.getAttribute('data-pgg-reset-home-url');
        if (!tokenUrl || !ajaxUrl || !homeUrl) throw new Error('آدرس سرویس شروع دوباره در دسترس نیست.');
        var tokenResponse = await fetch(tokenUrl, {
          method: 'GET', credentials: 'same-origin', cache: 'no-store',
          headers: { 'Accept': 'application/json' }
        });
        var tokenData = await tokenResponse.json();
        if (!tokenResponse.ok || !tokenData || !/^[A-Za-z0-9]{48}$/.test(tokenData.nonce || '')) {
          throw new Error((tokenData && tokenData.message) || 'مجوز شروع دوباره دریافت نشد.');
        }
        var payload = 'action=pgg_home_discovery_clear_cart&nonce=' + encodeURIComponent(tokenData.nonce);
        var response = await fetch(ajaxUrl, {
          method: 'POST', credentials: 'same-origin', cache: 'no-store',
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: payload
        });
        var result = await response.json();
        if (!response.ok || !result || result.success !== true) {
          throw new Error((result && result.data && result.data.message) || 'سبد خرید خالی نشد. لطفاً دوباره تلاش کنید.');
        }
        // Only a confirmed server-side WooCommerce reset may navigate home.
        window.location.replace(homeUrl);
      } catch (error) {
        setBusy(false);
        window.alert(error && error.message ? error.message : 'خطا در شروع دوباره. سبد خرید را بررسی کنید.');
      }
    });
    button.disabled = false;
    button.removeAttribute('aria-busy');
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, {once: true});
  else ready();
})();
