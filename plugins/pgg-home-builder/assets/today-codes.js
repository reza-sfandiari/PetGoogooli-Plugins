/* Petgoogooli daily coupons: never embed future coupon codes in cached HTML. */
(function () {
  'use strict';
  var sections = Array.prototype.slice.call(document.querySelectorAll('[data-pgg-today-coupons]'));
  var config = window.PGGTodayCodesConfig || {};
  if (!sections.length || !config.endpoint || !config.action || !window.fetch) return;
  var loading = false;
  var lastLoad = 0;
  var activeItems = [];
  function node(tag, cls, text) {
    var el = document.createElement(tag);
    if (cls) el.className = cls;
    if (text != null) el.textContent = String(text);
    return el;
  }
  function copy(text, button) {
    var original = button.textContent;
    function feedback(ok) {
      button.textContent = ok ? '✓' : '⧉';
      button.setAttribute('aria-label', ok ? 'کد کپی شد' : 'کپی کد تخفیف');
      window.setTimeout(function () { if (button.isConnected) button.textContent = original; }, 2000);
    }
    function fallback() {
      var field = node('textarea');
      field.value = text;
      field.style.cssText = 'position:fixed;left:-9999px;top:-9999px;opacity:0;';
      document.body.appendChild(field);
      field.focus();field.select();
      var success = false;
      try { success = document.execCommand('copy'); } catch (ignore) { success = false; }
      field.remove();feedback(success);
    }
    if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { feedback(true); }).catch(fallback);
    } else fallback();
  }
  function render(items) {
    var now = Date.now();
    var safeItems = (Array.isArray(items) ? items : []).filter(function (item) {
      if (!item || typeof item !== 'object' || !/^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$/.test(item.code || '')) return false;
      var expires = Date.parse(String(item.expires_at || ''));
      return !Number.isFinite(expires) || expires > now;
    });
    sections.forEach(function (section) {
      var host = section.querySelector('[data-pgg-today-host]');
      var status = section.querySelector('[data-pgg-today-status]');
      if (!host || !status) return;
      host.replaceChildren();
      if (!safeItems.length) {
        if (section.dataset.pggHideEmpty === '1') {section.hidden = true;}
        else {section.hidden = false;status.textContent = 'در حال حاضر کد تخفیف فعال روزانه‌ای ثبت نشده است.';}
        return;
      }
      section.hidden = false;
      status.textContent = safeItems.length + ' کد فعال برای امروز';
      safeItems.forEach(function (item) {
        var card = node('article', 'pgg-today-coupons__card');
        var header = node('div', 'pgg-today-coupons__card-head');
        header.appendChild(node('span', 'pgg-today-coupons__channel', item.channel || 'پیشنهاد روز'));
        header.appendChild(node('span', 'pgg-today-coupons__expiry', item.until || 'مدت محدود'));
        card.appendChild(header);
        card.appendChild(node('h3', 'pgg-today-coupons__amount', item.discount || item.label || 'تخفیف ویژه'));
        if (item.min_order) card.appendChild(node('p', 'pgg-today-coupons__minimum', item.min_order));
        if (item.label && item.discount) card.appendChild(node('p', 'pgg-today-coupons__label', item.label));
        var codeRow = node('div', 'pgg-today-coupons__code-row');
        var code = node('strong', 'pgg-today-coupons__code', item.code);code.dir = 'ltr';
        var button = node('button', 'pgg-today-coupons__copy pgg-code-icon-copy', '⧉');button.type = 'button';button.setAttribute('aria-label', 'کپی کد تخفیف');
        button.addEventListener('click', function () { copy(item.code, button); });
        codeRow.appendChild(code);codeRow.appendChild(button);card.appendChild(codeRow);
        // The expiry badge already says "until midnight". Avoid a second, redundant line.
        var noteText = String(item.terms || '').trim();
        var adminNote = /کد\s*یک[‌\s-]*روزه\s*تا\s*(?:۱۲|12)\s*شب[؛;,،\s]*فقط\s*در\s*صورت\s*تأیید\s*اعتبار\s*واقعی/u.test(noteText);
        var midnightNote = /^(?:فقط\s*)?تا\s*(?:ساعت\s*)?(?:۱۲|12)\s*(?:امشب|شب)$/u.test(noteText) || /^(?:فقط\s*)?تا\s*پایان\s*امشب$/u.test(noteText);
        if (noteText && !adminNote && !(midnightNote && /امشب/.test(String(item.until || '')))) {
          card.appendChild(node('p', 'pgg-today-coupons__terms', noteText));
        }
        // Explain redemption only for a known gateway route. Never guess where an
        // arbitrary legacy coupon is accepted, and never claim that a code is active
        // unless it was returned by the server's time-limited public endpoint.
        var gateway = String(item.channel_key || '');
        var isDigikala = gateway === 'digikala';
        var isDigipay = gateway === 'digipay';
        if (isDigikala || isDigipay) {
          var where = isDigikala ? 'صفحه پرداخت «خرید با دیجی‌کالا»' : 'صفحه پرداخت دیجی‌پی';
          var choice = isDigikala ? '«خرید با دیجی‌کالا»' : 'درگاه دیجی‌پی';
          var hint = node('p', 'pgg-today-coupons__redeem-hint');
          hint.appendChild(node('span', '', '📍 محل وارد کردن کد: '));
          hint.appendChild(node('strong', '', where));
          card.appendChild(hint);
          var guide = node('details', 'pgg-today-coupons__redeem-guide');
          var title = node('summary', '', 'راهنمای استفاده از کد');
          guide.appendChild(title);
          var steps = node('ol');
          steps.appendChild(node('li', '', 'محصولات را به سبد اضافه کنید و به صفحه تسویه‌حساب بروید.'));
          steps.appendChild(node('li', '', 'روش پرداخت ' + choice + ' را انتخاب کنید.'));
          steps.appendChild(node('li', '', 'در ' + where + ' کد را وارد کنید؛ پس از اعمال تخفیف، مبلغ نهایی را بررسی کنید.'));
          guide.appendChild(steps);
          guide.appendChild(node('small', '', 'کد را در کادر تخفیف سبد ووکامرس وارد نکنید. پذیرش نهایی تابع شرایط سرویس پرداخت است.'));
          card.appendChild(guide);
        }
        if (item.url && /^https?:\/\//i.test(item.url)) {
          var link = node('a', 'pgg-today-coupons__shop', 'مشاهده محصولات و شروع خرید ←');
          link.href = item.url;card.appendChild(link);
        }
        host.appendChild(card);
      });
    });
  }
  function fail() {
    sections.forEach(function (section) {
      var status = section.querySelector('[data-pgg-today-status]');
      if (section.dataset.pggHideEmpty === '1') section.hidden = true;
      else if (status) status.textContent = 'بررسی کدها ممکن نشد. صفحه را تازه‌سازی کنید.';
    });
  }
  function refresh(force) {
    var now = Date.now();
    if (loading || (!force && now - lastLoad < 45000)) return;
    loading = true;
    var params = new URLSearchParams();
    params.set('action', config.action);
    fetch(config.endpoint, {method:'POST', credentials:'same-origin', cache:'no-store', headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'}, body:params.toString()})
      .then(function (response) { if (!response.ok) throw Error('network'); return response.json(); })
      .then(function (result) {
        if (!result || !result.success || !result.data || !Array.isArray(result.data.codes)) throw Error('invalid');
        activeItems = result.data.codes;
        lastLoad = Date.now();
        render(activeItems);
      }).catch(fail).finally(function () { loading = false; });
  }
  render([]);
  refresh(true);
  document.addEventListener('visibilitychange', function () {if (!document.hidden) refresh(true);});
  window.addEventListener('pageshow', function (e) {if (e.persisted) refresh(true);});
  window.setInterval(function () {
    if (document.hidden) return;
    // Remove expired offers immediately according to their expiry and also refresh from the server.
    render(activeItems);
    refresh(true);
  }, 45000);
})();
