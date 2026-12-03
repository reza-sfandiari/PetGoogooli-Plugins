/* Petgoogooli Home Builder 2.7.86 — enhance native Woodmart cross-sell cards.
 * Reuses WooCommerce product links and AJAX Add to Cart; never changes amounts,
 * products, variation ids, stock, the cart session, or checkout handlers.
 */
(function () {
  'use strict';
  if (window.PGGCartCrosssellHomeV2786) return;
  window.PGGCartCrosssellHomeV2786 = true;
  var selector = '.pgg-cart-modern .cross-sells, body.woocommerce-cart .cross-sells, .cart-content-wrapper > .cross-sells';
  function faDigits(text) {
    return String(text).replace(/[0-9]/g,function (n) {return '۰۱۲۳۴۵۶۷۸۹'.charAt(Number(n));});
  }
  function enhanceCard(card) {
    if (!card || card.dataset.pggSellReady === '1') return;
    var media = card.querySelector('.product-element-top');
    var details = card.querySelector('.product-element-bottom');
    if (!media || !details) return;
    card.dataset.pggSellReady = '1';
    var sale = media.querySelector('.product-labels .onsale');
    if (sale) {
      var original = (sale.textContent || '').trim();
      var match = original.replace(/[۰-۹]/g, function (n) {return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(n));})
        .match(/-?\s*(\d+)\s*[%٪]/);
      if (match) sale.textContent = match[1] + '%';
    }
    if (card.classList.contains('instock') && !details.querySelector('.pgg-cart-sell-stock')) {
      var stock = document.createElement('span');
      stock.className = 'pgg-cart-sell-stock'; stock.textContent = 'موجود در انبار';
      details.insertBefore(stock, details.firstChild);
    }
    // Show the badge below price, not over the image or inside its product link.
    var badge = media.querySelector('.product-image-link > .pgg-badge');
    if (badge) details.appendChild(badge);
    // Move the ORIGINAL action nodes (no clones) to retain Woodmart/WC handlers.
    var actions = media.querySelector(':scope > .wd-buttons');
    if (actions) {
      var quick = actions.querySelector('.quick-view');
      var productLink = media.querySelector('.product-image-link[href]');
      if (quick && productLink) {
        quick.classList.remove('quick-view', 'wd-quick-view-icon');
        quick.classList.add('pgg-cart-card-detail');
        var a = quick.querySelector('a');
        if (a) {
          a.classList.remove('open-quick-view', 'quick-view-button');
          a.href = productLink.href;
          a.textContent = 'جزئیات محصول';
          a.setAttribute('aria-label', 'مشاهده جزئیات محصول');
          a.setAttribute('title', 'جزئیات محصول');
          a.removeAttribute('rel');
        }
      }
      var compare = actions.querySelector('.wd-compare-btn a');
      if (compare) {
        compare.setAttribute('aria-label', 'مقایسه محصول');
        compare.setAttribute('title', 'مقایسه محصول');
      }
      var wish = actions.querySelector('.wd-wishlist-btn a');
      if (wish) {
        wish.setAttribute('aria-label', 'علاقه‌مندی');
        wish.setAttribute('title', 'علاقه‌مندی');
      }
      details.appendChild(actions);
    }
    card.classList.add('pgg-cart-sell-ready');
  }
  function enhanceAll() {
    document.querySelectorAll(selector).forEach(function (wrap) {
      wrap.querySelectorAll('.wd-product').forEach(enhanceCard);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhanceAll, {once:true});
  else enhanceAll();
  if (window.jQuery) {
    window.jQuery(function ($) {
      $(document.body).on('updated_wc_div wc_fragments_refreshed', enhanceAll);
    });
  }
})();
