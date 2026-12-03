/* Floating summary reuses the private WooCommerce cart state. */
(function () {
  'use strict';
  const root = document.querySelector('[data-pgg-floating-cart]');
  if (!root) return;
  const amounts = root.querySelectorAll('[data-pgg-floating-count]');
  const total = root.querySelector('[data-pgg-cart-total]');
  const status = root.querySelector('[data-pgg-floating-status]');
  const error = root.querySelector('[data-pgg-floating-error]');
  const collapse = root.querySelector('[data-pgg-floating-collapse]');
  const expand = root.querySelector('[data-pgg-floating-expand]');
  const summary = root.querySelector('.pgg-floating-cart__inner');
  const cartLink = root.querySelector('[data-pgg-floating-link]');
  let docked = true;
  let dockTimer = 0;
  let scrollFrame = 0;
  let positionFrame = 0;
  let previousBottom = '';
  let expandedAt = scrollPosition();
  const obstacles = document.querySelectorAll('.scrollToTop,.wd-scroll-to-top,[data-scroll-to-top],#pgg-restart-controls');
  const numberFa = v => Number(v || 0).toLocaleString('fa-IR');

  function scrollPosition() {
    return Math.max(0, window.scrollY || document.documentElement.scrollTop || 0);
  }

  function placeAboveControls() {
    positionFrame = 0;
    const bounds = root.getBoundingClientRect();
    if (!bounds.width || !bounds.height) return;
    let bottom = 0;
    obstacles.forEach(button => {
      const box = button.getBoundingClientRect();
      if (!box.width || !box.height || box.top < 0 || box.top >= window.innerHeight ||
          bounds.left >= box.right + 8 || bounds.right <= box.left - 8) return;
      const style = window.getComputedStyle(button);
      if (style.visibility !== 'visible' || Number(style.opacity) === 0 || style.pointerEvents === 'none') return;
      bottom = Math.max(bottom, window.innerHeight - box.top + 10);
    });
    const position = Math.ceil(bottom) + 'px';
    if (position === previousBottom) return;
    previousBottom = position;
    root.style.setProperty('--pgg-floating-avoid-bottom', position);
  }

  function schedulePlacement() {
    if (!positionFrame) positionFrame = window.requestAnimationFrame(placeAboveControls);
  }

  function setDocked(value, moveFocus) {
    clearTimeout(dockTimer);
    docked = value;
    root.dataset.collapsed = docked ? '1' : '0';
    summary.hidden = docked;
    expand.hidden = !docked;
    expand.setAttribute('aria-expanded', String(!docked));
    if (moveFocus) (docked ? expand : cartLink).focus({preventScroll:true});
    schedulePlacement();
  }

  function scheduleDock() {
    clearTimeout(dockTimer);
    if (root.hidden || docked) return;
    dockTimer = setTimeout(() => {
      if (!summary.contains(document.activeElement) && !summary.matches(':hover')) setDocked(true, false);
    }, 5000);
  }

  function draw(data) {
    if (!data) return;
    const wasHidden = root.hidden;
    const count = Math.max(0, Number(data.cart_count) || 0);
    const show = count > 0 || (data.total_pending && Number(data.confirmed_cart_count) > 0);
    root.hidden = !show;
    if (root.hidden) {
      clearTimeout(dockTimer);
      clearTimeout(showError._timer);
      error.hidden = true;
      return;
    }
    if (wasHidden) {
      expandedAt = scrollPosition();
      const firstAddHere = data.total_pending && Number(data.confirmed_cart_count) === 0;
      setDocked(!firstAddHere || expandedAt > 140, false);
      scheduleDock();
    }
    amounts.forEach(el => { el.textContent = numberFa(count); });
    if (data.total_pending) {
      total.textContent = 'در حال محاسبه…';
      total.setAttribute('aria-busy', 'true');
      status.textContent = 'در حال ثبت تغییرات سبد';
    } else {
      total.textContent = data.cart_total_text || '—';
      total.removeAttribute('aria-busy');
      status.textContent = '';
    }
    cartLink.setAttribute('aria-label', 'مشاهده سبد خرید، ' + numberFa(count) + ' کالا');
    expand.setAttribute('aria-label', 'باز کردن خلاصه سبد خرید، ' + numberFa(count) + ' کالا');
    root.classList.toggle('is-pending', !!data.total_pending);
  }
  function showError(e) {
    const msg = e && e.detail && e.detail.message;
    if (!msg) return;
    error.textContent = msg;
    error.hidden = false;
    clearTimeout(showError._timer);
    showError._timer = setTimeout(() => { error.hidden = true; }, 4500);
  }
  collapse.addEventListener('click', () => setDocked(true, true));
  expand.addEventListener('click', event => {
    expandedAt = scrollPosition();
    setDocked(false, event.detail === 0);
    scheduleDock();
  });
  summary.addEventListener('mouseleave', scheduleDock);
  summary.addEventListener('focusout', scheduleDock);
  summary.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    event.preventDefault();
    setDocked(true, true);
  });
  function onScroll() {
    if (root.hidden || docked || scrollFrame) return;
    scrollFrame = window.requestAnimationFrame(() => {
      scrollFrame = 0;
      if (!root.hidden && !docked && Math.abs(scrollPosition() - expandedAt) >= 32 &&
          !summary.contains(document.activeElement)) setDocked(true, false);
    });
  }
  window.addEventListener('scroll', onScroll, {passive: true});
  window.addEventListener('resize', schedulePlacement, {passive: true});
  const obstacleObserver = new MutationObserver(schedulePlacement);
  const obstacleSizes = window.ResizeObserver ? new ResizeObserver(schedulePlacement) : null;
  obstacles.forEach(button => {
    obstacleObserver.observe(button, {attributes:true, attributeFilter:['class','style','hidden']});
    button.addEventListener('transitionend', schedulePlacement);
    if (obstacleSizes) obstacleSizes.observe(button);
  });
  document.addEventListener('pgg_home_cart_updated', ev => draw(ev.detail));
  document.addEventListener('pgg_home_cart_error', showError);
  // The quantity bridge may have completed its initial private request before this script ran.
  if (window.PGGHomeCartState) draw(window.PGGHomeCartState);
  function checkOverlay() {
    const searchOpen = !!document.querySelector('.wd-search-full-screen.wd-opened, .pgg-search__modal:not([hidden])');
    root.classList.toggle('is-search-hidden', searchOpen);
    if (!root.hidden) schedulePlacement();
  }
  checkOverlay();
  const observer = new MutationObserver(checkOverlay);
  document.querySelectorAll('.wd-search-full-screen, .pgg-search__modal').forEach(el => observer.observe(el,{attributes:true,attributeFilter:['class','hidden']}));
  document.addEventListener('focusin', ev => { if (ev.target && ev.target.closest && ev.target.closest('.wd-search-full-screen')) checkOverlay(); });
})();
