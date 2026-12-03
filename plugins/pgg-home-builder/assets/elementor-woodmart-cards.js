/* Petgoogooli 2.7.78 — opt-in Elementor/Woodmart product-card presentation bridge.
 * Keep Woodmart's product wrapper, media slider and WooCommerce link semantics intact.
 * Quantities use the existing PGGHomeQuantity controller; never add to cart here.
 */
(function () {
  'use strict';
  if (!window.PGGWoodmartElementorCardsEnabled || !document.documentElement) return;
  // Production safeguard: never mutate the Elementor editor/preview or modal cards.
  if (document.documentElement.classList.contains('elementor-html') ||
      document.body && document.body.classList.contains('elementor-editor-active')) return;
  var sitewide = !!window.PGGWoodmartElementorCardsSitewide;
  var controllerReady = !!window.PGGHomeQuantityControllerReady;
  function isOptedIn(root) {
    return sitewide || !!root.closest('.pgg-wdb-enable');
  }
  var selector = '.elementor .wd-product.product:not(.pgg-wdb-card):not(.pgg-home__product)';
  function one(root, s) { return root.querySelector(s); }
  function element(tag, css, text) {
    var el = document.createElement(tag);
    if (css) el.className = css;
    if (typeof text === 'string') el.textContent = text;
    return el;
  }
  function appendSpecs(details, meta, after) {
    if (!meta || !Array.isArray(meta.specs) || !meta.specs.length) return;
    var node = element('div', 'pgg-home__card-specs pgg-wdb-specs');
    meta.specs.slice(0, 2).forEach(function (pair) {
      if (!Array.isArray(pair) || !pair[0] || !pair[1]) return;
      var item = element('span', '', String(pair[0]) + ': ');
      item.appendChild(element('b', '', String(pair[1])));
      node.appendChild(item);
    });
    if (node.children.length) after.insertAdjacentElement('afterend', node);
  }
  function replaceQuickView(actions, url, name, unavailable) {
    // Remove Woodmart quick view ONLY from the opted-in enhanced card.
    // This avoids its AJAX popup/skeleton, but leaves compare/wishlist native.
    var former = one(actions, ':scope > .quick-view');
    if (!former) {
      actions.classList.add('pgg-wdb-actions--two');
      return;
    }
    if (unavailable) {
      // Native main link already reads "مشاهده محصول". Avoid duplicates.
      former.remove();
      actions.classList.add('pgg-wdb-actions--two');
      return;
    }
    if (!url || !/^https?:\/\//i.test(url)) return;
    var holder = element('div', 'pgg-wdb-details-btn');
    var anchor = element('a', 'pgg-wdb-details-link', 'جزئیات محصول');
    anchor.href = url;
    anchor.setAttribute('aria-label', 'مشاهده صفحه محصول: ' + name);
    holder.appendChild(anchor);
    former.replaceWith(holder);
  }
  function enhance(root) {
    if (!root || root.classList.contains('pgg-wdb-card') || !isOptedIn(root) ||
        root.closest('.pgg-cart-modern, .pgg-pdp, .wd-quick-view, .cart-widget-side, [data-elementor-type="popup"]')) return false;
    var wrapper = one(root, ':scope > .product-wrapper');
    if (!wrapper) return false;
    var media = one(wrapper, ':scope > .product-element-top');
    var details = one(wrapper, ':scope > .product-element-bottom');
    if (!media || !details) return false;
    var pictureLink = one(media, 'a.product-image-link');
    var titleLink = one(details, '.wd-entities-title a');
    var price = one(details, '.price');
    if (!pictureLink || !titleLink || !price) return false;
    var originalAdd = one(media, '.wd-add-btn a[data-product_id]');
    var data = null;
    if (originalAdd) {
      try { data = JSON.parse(originalAdd.getAttribute('data-pgg-wdb-meta') || 'null'); }
      catch (e) { data = null; }
    }
    var productId = Number(root.getAttribute('data-id') || (originalAdd && originalAdd.getAttribute('data-product_id'))) || 0;
    // Woodmart layouts sometimes omit data-id while retaining `post-NNN`.
    if (!productId) {
      var idMatch = (root.className || '').match(/(?:^|\s)post-(\d+)(?:\s|$)/);
      if (idMatch) productId = Number(idMatch[1]) || 0;
    }
    if (!productId) return false;
    // Trust WooCommerce's native state/label as well as the server product object.
    // The label is important on cached Woodmart widgets where .outofstock may be absent.
    var unavailable = root.classList.contains('outofstock') ||
      !!one(media, '.product-labels .out-of-stock') ||
      !!(data && data.in_stock === false);

    if (unavailable) {
      root.hidden = true;
      root.setAttribute('aria-hidden', 'true');
      root.classList.add('pgg-wdb-card', 'pgg-wdb-unavailable');
      return true;
    }

    // Use existing native DOM nodes: Perfmatters lazy images and Woodmart gallery
    // retain their listeners, layout data and original hrefs.
    // Do not masquerade as a native Home Builder article: other Home scripts use those classes.
    root.classList.add('pgg-wdb-card');
    if (unavailable) root.classList.add('pgg-wdb-unavailable');
    root.setAttribute('data-product-id', String(productId));
    media.classList.add('pgg-home__card-media');
    details.classList.add('pgg-home__product-details');
    pictureLink.classList.add('pgg-home__product-img');
    pictureLink.removeAttribute('title');
    pictureLink.querySelectorAll('img').forEach(function(img){img.removeAttribute('title');});
    titleLink.classList.add('pgg-home__product-title');
    price.classList.add('pgg-home__product-price');

    // Replace only the appearance of the original percentage label.
    var originalSale = one(media, '.product-labels .onsale');
    if (!unavailable && originalSale) {
      var match = (originalSale.textContent || '').match(/[\d۰-۹٠-٩]+/);
      if (match) {
        var digits = match[0].replace(/[۰-۹٠-٩]/g, function (c) {
          var d = '۰۱۲۳۴۵۶۷۸۹'.indexOf(c);
          return d >= 0 ? String(d) : String('٠١٢٣٤٥٦٧٨٩'.indexOf(c));
        });
        media.appendChild(element('span', 'pgg-home__sale pgg-wdb-sale', String(Number(digits)) + '%'));
        originalSale.classList.add('pgg-wdb-original-sale');
      }
    }

    // Stock/brand information already appears on the existing Woodmart card.
    var mini = element('div', 'pgg-home__card-mini pgg-wdb-mini');
    if (!unavailable) {
      if (root.classList.contains('instock')) {
        mini.appendChild(element('span', 'pgg-home__in-stock pgg-wdb-stock', 'موجود در انبار'));
      } else if (root.classList.contains('onbackorder')) {
        mini.appendChild(element('span', 'pgg-wdb-stock pgg-stock-backorder', 'قابل سفارش با تأخیر'));
      }
    } else if (!one(media, '.product-labels .out-of-stock')) {
      // Only ONE visible unavailable indicator, even with unusual Woodmart markup.
      media.appendChild(element('span', 'pgg-wdb-unavailable-label', 'ناموجود'));
    }
    var brand = one(details, '.wd-product-brands-links');
    if (brand) {
      brand.classList.add('pgg-wdb-brand');
      brand.querySelectorAll('a').forEach(function (a) { a.classList.add('pgg-home__card-brand'); });
      mini.appendChild(brand);
    }
    details.insertBefore(mini, details.firstChild);
    var heading = titleLink.closest('.wd-entities-title');
    if (heading) heading.classList.add('pgg-wdb-title');
    appendSpecs(details, data, heading || mini);
    // Native details/summary is keyboard-accessible and requires no extra AJAX.
    var extra = element('details', 'pgg-wdb-card-extra');
    var hasMoreInfo = !!(data && ((typeof data.preview === 'string' && data.preview.trim()) || (Array.isArray(data.specs) && data.specs.length)));
    var summary = element('summary', '', hasMoreInfo ? 'توضیحات بیشتر' : 'مشاهده مشخصات');
    summary.appendChild(element('span', 'pgg-wdb-card-extra-sign', '+'));
    extra.appendChild(summary);
    var extraBody = element('div', 'pgg-wdb-extra-body');
    if (data && typeof data.preview === 'string' && data.preview.trim()) {
      extraBody.appendChild(element('p', '', data.preview.trim().slice(0, 220)));
    }
    var visibleSpecs = one(details, '.pgg-wdb-specs');
    if (visibleSpecs) extraBody.appendChild(visibleSpecs);
    var full = element('a', '', 'مشاهده مشخصات کامل محصول ←');
    full.href = titleLink.href || pictureLink.href;
    extraBody.appendChild(full);
    extra.appendChild(extraBody);
    // Do not insert the disclosure BEFORE the price: this made the CTA/price
    // jump around in Woodmart's flex/grid cards. Append it after purchase tools.

    // Keep real provider markup (never invent amounts). Relocate a badge from
    // the image anchor OR from the original content, always directly after price.
    var originalBadge = one(pictureLink, '.digipay-badge-list-container, .pgg-bnpl-badge') ||
      one(details, '.pgg-bnpl-badge, .digipay-badge-list-container');
    if (originalBadge) {
      originalBadge.classList.add('pgg-wdb-payment-badge');
      price.insertAdjacentElement('afterend', originalBadge);
    }

    var actions = one(media, '.wd-buttons');
    var simple = !!(!unavailable && data && data.id === productId && data.simple && root.classList.contains('instock') && root.classList.contains('product-type-simple'));
    if (simple && controllerReady && window.PGGHomeQuantity && window.PGGHomeQuantity.stateUrl && window.PGGHomeQuantity.updateUrl) {
      var control = element('div', 'pgg-home__quantity pgg-wdb-quantity');
      control.setAttribute('data-pgg-qty-product', String(productId));
      control.setAttribute('data-pgg-qty-single', data.single ? '1' : '0');
      control.setAttribute('data-pgg-qty-max', String(Math.max(0, Number(data.max) || 0)));
      control.setAttribute('data-quantity', '0');
      control.setAttribute('data-pgg-qty-pending', '0');
      control.setAttribute('aria-busy', 'false');
      control.setAttribute('role', 'group');
      control.setAttribute('aria-label', 'تعداد خرید ' + titleLink.textContent.trim());
      var minus = element('button', 'pgg-home__qty-btn pgg-home__qty-minus', '−');
      minus.type = 'button'; minus.disabled = true; minus.setAttribute('data-pgg-qty-change', 'minus');
      minus.setAttribute('aria-label', 'کم‌کردن ' + titleLink.textContent.trim());
      var value = element('output', 'pgg-home__qty-value', '۰');
      value.setAttribute('data-pgg-qty-value', '');
      value.setAttribute('aria-live', 'polite');
      value.setAttribute('aria-label', '۰ عدد در سبد');
      var plus = element('button', 'pgg-home__qty-btn pgg-home__qty-plus');
      plus.appendChild(element('span', 'pgg-home__qty-symbol', '+'));
      plus.appendChild(element('span', 'pgg-home__qty-add-label', 'افزودن به سبد خرید'));
      plus.type = 'button'; plus.setAttribute('data-pgg-qty-change', 'plus');
      plus.setAttribute('aria-label', 'افزودن یک عدد ' + titleLink.textContent.trim());
      var error = element('span', 'pgg-home__qty-error');
      error.setAttribute('data-pgg-qty-error', '');
      error.setAttribute('role', 'status'); error.setAttribute('aria-live', 'polite');
      control.append(minus, value, plus, error);
      details.appendChild(control); // Normal full-width flex row below price/badge, never floating.
      root.classList.add('pgg-wdb-has-quantity');
      // The original Woo link stays intact as a fallback if JS/metadata fails.
      // Once the active control exists, visually suppress only its duplicate button.
    }
    // Keep the ORIGINAL compare + wishlist handlers. Replace ONLY quick view
    // with a direct product link to avoid Woodmart's heavy popup/skeleton.
    if (actions) {
      actions.classList.add('pgg-wdb-actions');
      details.appendChild(actions);
      replaceQuickView(actions, titleLink.href || pictureLink.href, titleLink.textContent.trim(), unavailable);
      if (unavailable && originalAdd && !originalAdd.classList.contains('add_to_cart_button')) {
        // This already points to the WooCommerce product page, not an add-to-cart endpoint.
        var caption = originalAdd.querySelector('span');
        if (caption) caption.textContent = 'مشاهده محصول';
        else originalAdd.textContent = 'مشاهده محصول';
        originalAdd.setAttribute('aria-label', 'مشاهده محصول: ' + titleLink.textContent.trim());
        originalAdd.classList.add('pgg-wdb-view-product');
      }
    }
    // Expandable details last, after the purchasing controls and the native
    // compare/wishlist bar, so the closed card stays short and predictable.
    details.appendChild(extra);
    return true;
  }

  var scheduled = false;
  function scan() {
    scheduled = false;
    var changed = false;
    document.querySelectorAll(selector).forEach(function (node) { if (enhance(node)) changed = true; });
    if (changed) document.dispatchEvent(new Event('pgg:cards-inserted'));
  }
  function schedule() {
    if (scheduled) return;
    scheduled = true;
    window.requestAnimationFrame(scan);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', schedule, {once:true});
  else schedule();
  // Elementor/Woodmart Ajax grids replace entire product nodes. Observe added
  // product nodes only; mutations inside already-enhanced cards do not rescan.
  if (window.MutationObserver && document.body) {
    new MutationObserver(function (changes) {
      for (var i = 0; i < changes.length; i++) {
        var nodes = changes[i].addedNodes;
        for (var j = 0; j < nodes.length; j++) {
          var n = nodes[j];
          if (n.nodeType !== 1 || (n.closest && n.closest('.pgg-wdb-card'))) continue;
          if ((n.matches && n.matches(selector)) || (n.querySelector && n.querySelector(selector))) { schedule(); return; }
        }
      }
    }).observe(document.body, {childList:true, subtree:true});
  }
})();
