(function () {
  'use strict';
  var config = window.PGGFestivalCodes || {};
  var section = document.querySelector('.pgg-festivals');
  if (!section) return;
  var hosts = Array.prototype.slice.call(section.querySelectorAll('[data-pgg-festival-code-host]'));
  var cards = Array.prototype.slice.call(section.querySelectorAll('[data-pgg-festival-card]'));
  var statusFilter = section.querySelector('[data-pgg-festival-state]');
  var channelFilter = section.querySelector('[data-pgg-festival-channel]');
  var searchField = section.querySelector('[data-pgg-festival-search]');
  var countField = section.querySelector('[data-pgg-festival-count]');
  var emptyField = section.querySelector('[data-pgg-festival-empty]');
  function normalizeText(value) {
    return String(value || '').toLocaleLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').trim();
  }
  function applyFilters() {
    var status = statusFilter ? statusFilter.value : 'all';
    var channel = channelFilter ? channelFilter.value : 'all';
    var search = normalizeText(searchField ? searchField.value : '');
    var shown = 0;
    cards.forEach(function(card) {
      var cardStatus = card.getAttribute('data-pgg-festival-state') || '';
      var channels = (card.getAttribute('data-pgg-festival-channels') || '').split(',');
      var text = normalizeText(card.getAttribute('data-pgg-festival-title'));
      var match = (status === 'all' || cardStatus === status) &&
        (channel === 'all' || channels.indexOf(channel) !== -1) &&
        (!search || text.indexOf(search) !== -1);
      card.hidden = !match;
      if (match) shown += 1;
      card.querySelectorAll('[data-pgg-festival-offer-channel]').forEach(function(offer) {
        offer.hidden = match ? (channel !== 'all' && offer.getAttribute('data-pgg-festival-offer-channel') !== channel) : true;
      });
    });
    section.querySelectorAll('[data-pgg-festival-group]').forEach(function(group) {
      var groupShown = group.querySelectorAll('[data-pgg-festival-card]:not([hidden])').length;
      group.hidden = groupShown === 0;
      var count = group.querySelector('.pgg-festivals__group-title>span');
      if (count) count.textContent = String(groupShown) + ' جشنواره';
    });
    if (emptyField) emptyField.hidden = shown !== 0;
    if (countField) countField.textContent = shown + ' جشنواره';
  }
  [statusFilter, channelFilter].forEach(function(node) { if (node) node.addEventListener('change', applyFilters); });
  if (searchField) searchField.addEventListener('input', applyFilters);
  applyFilters();
  if (!config.endpoint || !window.fetch || !hosts.length) return;
  var lastUpdated = new WeakMap();

  function el(tag, className, value) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (typeof value === 'string') node.textContent = value;
    return node;
  }
  function copyCode(button, text) {
    function feedback(ok) {
      button.textContent = ok ? '✓' : '⧉';
      button.setAttribute('aria-label', ok ? 'کد کپی شد' : 'کپی کد تخفیف');
      if (ok) window.setTimeout(function () { button.textContent = '⧉'; button.setAttribute('aria-label', 'کپی کد تخفیف'); }, 1700);
    }
    function fallback() {
      var area = document.createElement('textarea');
      area.value = text;
      area.style.cssText = 'position:fixed;top:-9999px;opacity:0;';
      document.body.appendChild(area); area.select();
      try { feedback(document.execCommand('copy')); } catch (e) { feedback(false); }
      area.remove();
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () { feedback(true); }).catch(fallback);
    } else fallback();
  }
  function render(host, payload) {
    var card = host.closest('.pgg-festivals__card');
    var state = payload && payload.state;
    if (card && /^(active|upcoming|ended|unscheduled)$/.test(state || '')) {
      ['active','upcoming','ended','unscheduled'].forEach(function(key) {card.classList.toggle('pgg-festivals__card--' + key, key === state);});
      var status = card.querySelector('.pgg-festivals__status');
      if (status) status.textContent = ({active: 'در حال اجرا', upcoming: 'به‌زودی', ended: 'پایان‌یافته', unscheduled: 'در انتظار زمان‌بندی'})[state];
      card.setAttribute('data-pgg-festival-state', state);
      applyFilters();
    }
    host.replaceChildren();
    var offers = payload && Array.isArray(payload.codes) ? payload.codes : [];
    if (!offers.length) {
      host.appendChild(el('span', 'pgg-festivals__no-offers', 'برای امروز در این جشنواره پیشنهاد فعال زمان‌بندی‌شده‌ای ثبت نشده است.'));
      return;
    }
    var heading = el('strong', 'pgg-festivals__live-heading', '✅ پیشنهادهای همین امروز');
    host.appendChild(heading);
    offers.forEach(function (item) {
      if (!item || typeof item !== 'object') return;
      var box = el('div', 'pgg-festivals__code-row');
      var info = el('div', 'pgg-festivals__code-info');
      if (item.channel) info.appendChild(el('span', 'pgg-festivals__code-channel', String(item.channel)));
      if (item.label) info.appendChild(el('span', 'pgg-festivals__code-label', String(item.label)));
      if (item.discount) info.appendChild(el('b', 'pgg-festivals__code-discount', String(item.discount)));
      if (item.min_order) info.appendChild(el('small', '', String(item.min_order)));
      if (item.terms && !/کد\s*یک[‌\s-]*روزه\s*تا\s*(?:۱۲|12)\s*شب[؛;,،\s]*فقط\s*در\s*صورت\s*تأیید\s*اعتبار\s*واقعی/u.test(String(item.terms))) info.appendChild(el('small', '', String(item.terms)));
      box.appendChild(info);
      if (item.code && /^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$/.test(item.code)) {
        var codeWrap = el('div', 'pgg-festivals__code-actions');
        var code = el('strong', '', item.code); code.setAttribute('dir', 'ltr');
        var copy = el('button', 'pgg-code-icon-copy', '⧉'); copy.type = 'button';copy.setAttribute('aria-label', 'کپی کد تخفیف');
        copy.addEventListener('click', function () { copyCode(copy, item.code); });
        codeWrap.appendChild(code); codeWrap.appendChild(copy); box.appendChild(codeWrap);
      } else {
        box.appendChild(el('small', 'pgg-festivals__no-code', 'بدون کد عمومی؛ شرایط را در محل پرداخت بررسی کنید.'));
      }
      host.appendChild(box);
    });
  }
  function load(host, force) {
    var id = host.getAttribute('data-pgg-festival-id');
    if (!/^[a-f0-9]{16}$/.test(id || '')) return;
    var now = Date.now();
    if (!force && lastUpdated.get(host) && now - lastUpdated.get(host) < 60000) return;
    if (host.dataset.pggLoading === '1') return;
    host.dataset.pggLoading = '1';
    var params = new URLSearchParams();
    params.set('action', config.action); params.set('festival', id);
    fetch(config.endpoint, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'}, body: params.toString(), cache: 'no-store'})
      .then(function(response) { if (!response.ok) throw Error('network'); return response.json(); })
      .then(function(result) {
        if (!result || !result.success) throw Error('invalid');
        lastUpdated.set(host, Date.now());
        render(host, result.data);
      })
      .catch(function () { host.replaceChildren(el('span', 'pgg-festivals__no-offers', 'دریافت کدهای امروز ممکن نشد؛ برای بررسی دوباره صفحه را تازه‌سازی کنید.')); })
      .finally(function () { host.dataset.pggLoading = '0'; });
  }
  // Lazy request: do not issue many AJAX requests for offscreen festivals.
  if ('IntersectionObserver' in window) {
    var observer = new IntersectionObserver(function(entries) {
      entries.forEach(function(entry) { if (entry.isIntersecting) { load(entry.target, false); } });
    }, {rootMargin: '500px 0px'});
    hosts.forEach(function(host) { observer.observe(host); });
  } else hosts.forEach(function(host) { load(host, false); });
  // Recheck after tab focus so cached pages do not keep showing an expired code indefinitely.
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) hosts.forEach(function(host) {
      var rect = host.getBoundingClientRect();
      if (rect.bottom >= -500 && rect.top <= window.innerHeight + 500) load(host, true);
    });
  });
  window.setInterval(function () {
    if (document.hidden) return;
    hosts.forEach(function(host) {
      var rect = host.getBoundingClientRect();
      if (rect.bottom >= -500 && rect.top <= window.innerHeight + 500) load(host, true);
    });
  }, 60000);
})();
