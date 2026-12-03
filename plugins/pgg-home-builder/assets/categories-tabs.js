/* Home Builder v2.7.53 — one category panel at a time, compact by default. */
(function () {
  'use strict';
  function setup(root) {
    if (!root || root.dataset.pggCategoryReady === '1') return;
    root.dataset.pggCategoryReady = '1';
    var filters = Array.prototype.slice.call(root.querySelectorAll('[data-pgg-cat-filter]'));
    var groups = Array.prototype.slice.call(root.querySelectorAll('[data-pgg-cat-group]'));
    if (!groups.length) return;
    function choose(choice) {
      var exists = groups.some(function (group) { return group.getAttribute('data-pgg-cat-group') === choice; });
      if (!exists) choice = groups[0].getAttribute('data-pgg-cat-group');
      filters.forEach(function (filter) {
        var selected = filter.getAttribute('data-pgg-cat-filter') === choice;
        filter.classList.toggle('is-active', selected);
        filter.setAttribute('aria-pressed', selected ? 'true' : 'false');
      });
      groups.forEach(function (group) {
        group.hidden = group.getAttribute('data-pgg-cat-group') !== choice;
      });
    }
    root.addEventListener('click', function (event) {
      var button = event.target.closest('[data-pgg-cat-filter]');
      if (button && root.contains(button)) { choose(button.getAttribute('data-pgg-cat-filter')); return; }
      var more = event.target.closest('[data-pgg-cat-more]');
      if (!more || !root.contains(more)) return;
      var panel = more.closest('[data-pgg-cat-group]');
      if (!panel) return;
      var expand = more.getAttribute('aria-expanded') !== 'true';
      panel.querySelectorAll('[data-pgg-cat-extra]').forEach(function (card) { card.hidden = !expand; });
      more.setAttribute('aria-expanded', expand ? 'true' : 'false');
      more.firstChild.textContent = (expand ? more.dataset.lessLabel : more.dataset.moreLabel) + ' ';
    });
    // HTML ships with a single visible panel to avoid CLS even when JS is deferred.
    choose(filters.length ? 'all' : groups[0].getAttribute('data-pgg-cat-group'));
  }
  function init() { document.querySelectorAll('[data-pgg-category-groups]').forEach(setup); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
})();
