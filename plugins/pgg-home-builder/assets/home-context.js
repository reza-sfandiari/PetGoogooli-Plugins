/* Home Builder 2.7.42 — same-page animal contexts; no cross-domain redirects. */
(function () {
  'use strict';
  function validPet(v) { return v === 'dogs' || v === 'cat' ? v : ''; }
  function init() {
    var home = document.getElementById('pgg-home');
    if (!home) return; // Header links use their safe current-site href on inner pages.
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var names = {
      dogs: ['خانه سگ‌های گوگولی 🐶', 'غذا، تشویقی و لوازم مناسب سگ‌ها؛ فقط از دسته‌بندی واقعی سگ در ووکامرس'],
      cat: ['خانه گربه‌های گوگولی 🐱', 'غذا، تشویقی و لوازم مخصوص گربه‌ها؛ فقط از دسته‌بندی واقعی گربه در ووکامرس'],
      all: ['دوست کوچولوت کیه؟ 🐾', 'یک حیوان رو انتخاب کن تا محصولات مرتبط در همین صفحه نمایش داده بشن.']
    };
    function fromUrl() {
      try { return validPet(new URL(window.location.href).searchParams.get('pgg_home_pet')); }
      catch (_) { return ''; }
    }
    function apply(pet, shouldLoad, shouldNavigate) {
      pet = validPet(pet);
      var old = validPet(home.getAttribute('data-pgg-home-context'));
      home.setAttribute('data-pgg-home-context', pet || 'all');
      var state = names[pet || 'all'];
      var title = home.querySelector('[data-pgg-home-pet-title]');
      var desc = home.querySelector('[data-pgg-home-pet-desc]');
      if (title) title.textContent = state[0];
      if (desc) desc.textContent = state[1];
      document.querySelectorAll('a[data-pgg-home-pet]').forEach(function (a) {
        if (validPet(a.getAttribute('data-pgg-home-pet')) === pet) a.setAttribute('aria-current', 'page');
        else a.removeAttribute('aria-current');
      });
      // Update actual category groups, not artificial links, keeping all panels in the DOM.
      home.querySelectorAll('[data-pgg-category-groups]').forEach(function (group) {
        var target = group.querySelector('[data-pgg-cat-filter="' + (pet === 'dogs' ? 'dog' : (pet || 'all')) + '"]');
        if (!target) target = group.querySelector('[data-pgg-cat-filter="all"]');
        if (target) target.click();
      });
      if (shouldLoad && old !== pet) {
        home.querySelectorAll('.pgg-home__products').forEach(function (section) {
          section.hidden = false;
          section.dispatchEvent(new CustomEvent('pgg:home-context-change', {detail: {pet: pet}}));
        });
      }
      if (shouldNavigate) {
        // In the mobile Woodmart drawer, dismiss the menu after choosing an animal.
        document.querySelectorAll('.pgg-hdr details[open]').forEach(function (detail) { detail.open = false; });
        try {
          var url = new URL(window.location.href);
          url.searchParams.delete('pgg_pet_latest');
          url.searchParams.delete('pgg_pet_bulk');
          url.searchParams.delete('pgg_pet_economic');
          url.searchParams.delete('pgg_pet_accessories');
          if (pet) url.searchParams.set('pgg_home_pet', pet);
          else url.searchParams.delete('pgg_home_pet');
          url.hash = 'pgg-home';
          history.pushState({pggHomePet: pet}, '', url.pathname + url.search + url.hash);
        } catch (_) {}
        home.scrollIntoView({behavior: reduce ? 'auto' : 'smooth', block: 'start'});
      }
      try { if (pet) localStorage.setItem('pgg_home_pet', pet); else localStorage.removeItem('pgg_home_pet'); } catch (_) {}
    }
    document.addEventListener('click', function (event) {
      var a = event.target.closest && event.target.closest('a[data-pgg-home-pet]');
      if (!a || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      try { if (new URL(a.href, location.href).origin !== location.origin) return; } catch (_) { return; }
      event.preventDefault();
      apply(a.getAttribute('data-pgg-home-pet'), true, true);
    });
    window.addEventListener('popstate', function () { apply(fromUrl(), true, false); });
    var initial = fromUrl();
    // If full-page caching served an unfiltered homepage, correct it immediately with REST.
    apply(initial, validPet(home.getAttribute('data-pgg-home-context')) !== initial, false);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
  else init();
})();
