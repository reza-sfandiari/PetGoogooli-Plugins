(function () {
  'use strict';
  var root = document.querySelector('[data-pgg-festival-rows]');
  var addFestival = document.querySelector('[data-pgg-add-festival]');
  var addFestivalTemplate = document.getElementById('pgg-festival-new-template');
  var addOfferTemplate = document.getElementById('pgg-festival-new-offer-template');
  var preset = document.querySelector('[data-pgg-preset]');
  var search = document.querySelector('[data-pgg-admin-search]');
  var state = document.querySelector('[data-pgg-admin-state]');
  var counter = document.querySelector('[data-pgg-admin-count]');
  if (!root || !addFestival || !addFestivalTemplate || !addOfferTemplate) return;

  var blueprints = {
    'general': {title: 'جشنواره ویژه پت گوگولی', icon: '🎁', tone: 'amber', description: 'پیشنهادهای ویژه برای دوستان پت گوگولی'},
    'black-friday': {title: 'بلک‌فرایدی پت گوگولی', icon: '🖤', tone: 'violet', description: 'پیشنهادهای محدود جمعه سیاه برای دوست‌های دوست‌داشتنی‌مان'},
    'yalda': {title: 'جشنواره شب یلدا', icon: '🍉', tone: 'rose', description: 'پیشنهادهای یلدایی برای پت‌های دوست‌داشتنی'},
    'christmas': {title: 'جشنواره کریسمس', icon: '🎄', tone: 'green', description: 'پیشنهادهای ویژه کریسمس پت گوگولی'},
    'nowruz': {title: 'جشنواره نوروز و شب عید', icon: '🌸', tone: 'green', description: 'خرید عید برای پت‌ها با پیشنهادهای ویژه'},
    'eid': {title: 'جشنواره عید پت گوگولی', icon: '🌙', tone: 'amber', description: 'پیشنهادهای مناسبتی پت گوگولی'},
  };

  function festivalIndex(row) {
    var el = row.querySelector('input[name^="pgg_festivals["], select[name^="pgg_festivals["]');
    var match = el && el.name.match(/^pgg_festivals\[([^\]]+)\]/);
    return match ? match[1] : '';
  }
  var festivalCounter = 0;
  root.querySelectorAll('.pgg-festival-admin-row').forEach(function(row) {
    var index = parseInt(festivalIndex(row), 10);
    if (Number.isFinite(index)) festivalCounter = Math.max(festivalCounter, index + 1);
  });
  function setField(row, selector, val) {
    var el = row.querySelector(selector);
    if (el) el.value = val;
  }
  function updateFestivalNumbers() {
    root.querySelectorAll('[data-pgg-festival-number]').forEach(function(el, index) { el.textContent = String(index + 1); });
    refreshAdminFilter();
  }
  function refreshAdminFilter() {
    var q = search ? search.value.trim().toLocaleLowerCase() : '';
    var status = state ? state.value : 'all';
    var visible = 0, offers = 0;
    root.querySelectorAll('.pgg-festival-admin-row').forEach(function(row) {
      var enabled = row.querySelector('.pgg-festival-admin-fields [name$="[enabled]"]');
      var active = !!(enabled && enabled.checked);
      var title = row.querySelector('[data-pgg-festival-title]');
      var occasion = row.querySelector('[data-pgg-festival-occasion]');
      var text = ((title ? title.value : '') + ' ' + (occasion ? occasion.selectedOptions[0].text : '')).toLocaleLowerCase();
      var match = (!q || text.indexOf(q) !== -1) && (status === 'all' || (status === 'enabled' ? active : !active));
      row.hidden = !match;
      if (match) { visible++; offers += row.querySelectorAll('.pgg-festival-offer-row').length; }
    });
    if (counter) counter.textContent = visible + ' جشنواره، ' + offers + ' پیشنهاد در نتایج';
  }
  if (search) search.addEventListener('input', refreshAdminFilter);
  if (state) state.addEventListener('change', refreshAdminFilter);
  root.addEventListener('input', refreshAdminFilter);
  root.addEventListener('change', refreshAdminFilter);
  refreshAdminFilter();
  // Preserve the current values (including select/textarea/checked state) when duplicating.
  function duplicateFields(source, duplicate) {
    var a = source.querySelectorAll('input, select, textarea');
    var b = duplicate.querySelectorAll('input, select, textarea');
    a.forEach(function(el, i) {
      if (!b[i]) return;
      if (el.type === 'checkbox' || el.type === 'radio') b[i].checked = el.checked;
      else b[i].value = el.value;
    });
  }
  function nextOfferIndex(container) {
    var next = 0;
    container.querySelectorAll('.pgg-festival-offer-row').forEach(function(offerRow) {
      var el = offerRow.querySelector('[name*="[offers]["]');
      var match = el && el.name.match(/\[offers\]\[(\d+)\]/);
      if (match) next = Math.max(next, parseInt(match[1], 10) + 1);
    });
    return next;
  }
  function updateOfferNumbers(row) {
    row.querySelectorAll('[data-pgg-offer-number]').forEach(function(el, index) { el.textContent = String(index + 1); });
  }
  addFestival.addEventListener('click', function () {
    if (root.children.length >= 32) { alert('حداکثر ۳۲ جشنواره می‌توان ثبت کرد.'); return; }
    var type = preset ? preset.value : 'general';
    var bp = blueprints[type] || blueprints.general;
    var newFestivalIndex = String(festivalCounter++);
    var html = addFestivalTemplate.innerHTML.replace(/__INDEX__/g, newFestivalIndex);
    root.insertAdjacentHTML('beforeend', html);
    var row = root.lastElementChild;
    if (!row) return;
    setField(row, '[data-pgg-festival-title]', bp.title);
    setField(row, '[data-pgg-festival-occasion]', bp.occasion || type);
    setField(row, '[data-pgg-festival-icon]', bp.icon);
    setField(row, '[name$="[tone]"]', bp.tone);
    setField(row, '[name$="[description]"]', bp.description);
    if (bp.url) setField(row, '.pgg-festival-admin-fields [name$="[url]"]', bp.url);
    // Never enable a seasonal campaign until the admin enters actual dates and offers.
    var enabled = row.querySelector('[name$="[enabled]"]');
    if (enabled) enabled.checked = false;
    if (state) state.value = 'all';
    if (search) search.value = '';
    updateFestivalNumbers();
    row.scrollIntoView({behavior: 'smooth', block: 'start'});
  });
  root.addEventListener('click', function (event) {
    var copyFestival = event.target.closest('[data-pgg-duplicate-festival]');
    if (copyFestival) {
      if (root.children.length >= 32) { alert('حداکثر ۳۲ جشنواره مجاز است.'); return; }
      var source = copyFestival.closest('.pgg-festival-admin-row');
      if (!source) return;
      var copy = source.cloneNode(true);
      duplicateFields(source, copy);
      var index = String(festivalCounter++);
      copy.querySelectorAll('[name]').forEach(function(input) {
        input.name = input.name.replace(/^pgg_festivals\[[^\]]+\]/, 'pgg_festivals[' + index + ']');
        if (/\[uid\]$/.test(input.name)) input.value = '';
      });
      var title = copy.querySelector('[data-pgg-festival-title]');
      if (title) title.value += ' (کپی)';
      var enabled = copy.querySelector('.pgg-festival-admin-fields [name$="[enabled]"]');
      if (enabled) enabled.checked = false;
      // UTM public approval belongs to the original festival, never its clone.
      var utmApproval = copy.querySelector('.pgg-festival-admin-fields [name$="[utm_approved]"]');
      if (utmApproval) utmApproval.checked = false;
      source.insertAdjacentElement('afterend', copy);
      updateFestivalNumbers();
      copy.scrollIntoView({behavior: 'smooth', block: 'start'});
      return;
    }
    var scheduleToday = event.target.closest('[data-pgg-schedule-today]');
    if (scheduleToday) {
      var offerToday = scheduleToday.closest('.pgg-festival-offer-row');
      var today = root.getAttribute('data-pgg-server-date') || '';
      if (!offerToday || !/^\d{4}-\d{2}-\d{2}$/.test(today)) return;
      var dateFields = offerToday.querySelectorAll('input[type="date"]');
      var timeFields = offerToday.querySelectorAll('input[type="time"]');
      if (dateFields.length === 2) {dateFields[0].value = today;dateFields[1].value = today;}
      if (timeFields.length === 2) {timeFields[0].value = '00:00';timeFields[1].value = '23:59';}
      // Never automatically enable the offer; the owner must verify the code first.
      refreshAdminFilter();
      return;
    }
    var copyDates = event.target.closest('[data-pgg-copy-parent-dates]');
    if (copyDates) {
      var festival = copyDates.closest('.pgg-festival-admin-row');
      var offer = copyDates.closest('.pgg-festival-offer-row');
      if (!festival || !offer) return;
      var dates = festival.querySelectorAll('.pgg-festival-admin-fields input[type="date"]');
      var targetDates = offer.querySelectorAll('input[type="date"]');
      if (dates.length === 2 && targetDates.length === 2) {
        targetDates[0].value = dates[0].value;
        targetDates[1].value = dates[1].value;
      }
      refreshAdminFilter();
      return;
    }
    var copyOffer = event.target.closest('[data-pgg-duplicate-offer]');
    if (copyOffer) {
      var old = copyOffer.closest('.pgg-festival-offer-row');
      var festival = copyOffer.closest('.pgg-festival-admin-row');
      var container = festival && festival.querySelector('[data-pgg-offer-rows]');
      if (!old || !festival || !container) return;
      if (container.children.length >= 40) { alert('حداکثر ۴۰ پیشنهاد برای هر جشنواره مجاز است.'); return; }
      var next = nextOfferIndex(container);
      var duplicate = old.cloneNode(true);
      duplicateFields(old, duplicate);
      duplicate.querySelectorAll('[name]').forEach(function(input) {
        input.name = input.name.replace(/\[offers\]\[\d+\]/, '[offers][' + next + ']');
      });
      old.insertAdjacentElement('afterend', duplicate);
      updateOfferNumbers(festival);
      refreshAdminFilter();
      return;
    }
    var removeFestival = event.target.closest('[data-pgg-remove-festival]');
    if (removeFestival) {
      var toRemove = removeFestival.closest('.pgg-festival-admin-row');
      if (toRemove && confirm('این جشنواره و تخفیف‌های تعریف‌شده برای آن از فهرست حذف شوند؟')) { toRemove.remove(); updateFestivalNumbers(); }
      return;
    }
    var removeOffer = event.target.closest('[data-pgg-remove-offer]');
    if (removeOffer) {
      var offer = removeOffer.closest('.pgg-festival-offer-row');
      var parent = removeOffer.closest('.pgg-festival-admin-row');
      if (offer) offer.remove();
      if (parent) updateOfferNumbers(parent);
      refreshAdminFilter();
      return;
    }
    var addOffer = event.target.closest('[data-pgg-add-offer]');
    if (!addOffer) return;
    var festival = addOffer.closest('.pgg-festival-admin-row');
    if (!festival) return;
    var festivalId = festivalIndex(festival);
    if (!/^\d+$/.test(festivalId)) return;
    var offersRoot = festival.querySelector('[data-pgg-offer-rows]');
    if (!offersRoot || offersRoot.children.length >= 40) { alert('حداکثر ۴۰ پیشنهاد برای هر جشنواره مجاز است.'); return; }
    var next = 0;
    offersRoot.querySelectorAll('.pgg-festival-offer-row').forEach(function(offerRow) {
      var el = offerRow.querySelector('[name*="[offers]["]');
      var match = el && el.name.match(/\[offers\]\[(\d+)\]/);
      if (match) next = Math.max(next, parseInt(match[1], 10) + 1);
    });
    var html = addOfferTemplate.innerHTML.replace(/__INDEX__/g, festivalId).replace(/__OFFER__/g, String(next));
    offersRoot.insertAdjacentHTML('beforeend', html);
    updateOfferNumbers(festival);
    refreshAdminFilter();
    var newlyAdded = offersRoot.lastElementChild;
    if (newlyAdded) newlyAdded.scrollIntoView({behavior: 'smooth', block: 'nearest'});
  });

  var form = root.closest('form');
  if (form) form.addEventListener('submit', function (event) {
    var error = '';
    var target = null;
    root.querySelectorAll('.pgg-festival-admin-row').forEach(function(row) {
      if (error) return;
      var start = row.querySelector('[name$="[start]"]');
      var end = row.querySelector('[name$="[end]"]');
      // Select direct festival fields, not the nested offer fields.
      var dates = Array.prototype.filter.call(row.querySelectorAll('.pgg-festival-admin-fields input[type="date"]'), function(el) { return el.name.includes('[start]') || el.name.includes('[end]'); });
      if (dates.length >= 2 && dates[0].value && dates[1].value && dates[0].value > dates[1].value) {
        error = 'تاریخ پایان جشنواره نمی‌تواند قبل از تاریخ شروع باشد.'; target = dates[1]; return;
      }
      row.querySelectorAll('.pgg-festival-offer-row').forEach(function(offer) {
        if (error) return;
        var title = offer.querySelector('[name$="[title]"]');
        var pair = offer.querySelectorAll('input[type="date"]');
        if (!title || !title.value.trim() || pair.length < 2) {
          error = 'برای هر پیشنهاد عنوان لازم است.'; target = title; return;
        }
        var offerEnabled = offer.querySelector('.pgg-festival-offer-fields [name$="[enabled]"]');
        var hasStart = !!pair[0].value, hasEnd = !!pair[1].value;
        if (hasStart !== hasEnd || ((offerEnabled && offerEnabled.checked) && (!hasStart || !hasEnd))) {
          error = 'پیشنهاد فعال به هر دو تاریخ نیاز دارد؛ پیشنهاد غیرفعال را می‌توان با هر دو تاریخ خالی به‌صورت پیش‌نویس ذخیره کرد.';
          target = hasStart ? pair[1] : pair[0]; return;
        }
        if (hasStart && hasEnd && pair[0].value > pair[1].value) { error = 'پایان پیشنهاد قبل از شروع آن است.'; target = pair[1]; return; }
        var dailyCheck = offer.querySelector('[name$="[daily]"]');
        if (dailyCheck && dailyCheck.checked && hasStart && hasEnd && pair[0].value !== pair[1].value) {
          error = 'کد روزانه باید تاریخ شروع و پایان یکسان داشته باشد.'; target = pair[1]; return;
        }
        var times = offer.querySelectorAll('input[type="time"]');
        if (pair[0].value === pair[1].value && times.length === 2 && times[0].value && times[1].value && times[0].value > times[1].value) {
          error = 'ساعت پایان پیشنهاد قبل از ساعت شروع آن است.'; target = times[1];
        }
      });
    });
    if (error) {
      event.preventDefault();
      alert(error);
      if (target) { target.scrollIntoView({block: 'center'}); target.focus(); }
    }
  });
})();

/* v2.7.115 — delegated festival form folding; input values stay intact. */
(function(){'use strict';
 var root=document.querySelector('.pgg-festival-admin [data-pgg-festival-rows]');if(!root)return;
 root.addEventListener('click',function(e){
  var btn=e.target.closest('[data-pgg-toggle-festival]');if(!btn||!root.contains(btn))return;
  var row=btn.closest('.pgg-festival-admin-row');if(!row)return;
  var title=row.querySelector('[data-pgg-festival-title]');
  if(!row.classList.contains('is-collapsed') && title && !title.value.trim()) {title.focus();return;}
  var folded=row.classList.toggle('is-collapsed');btn.setAttribute('aria-expanded',String(!folded));btn.textContent=folded?'بازکردن فرم':'جمع‌کردن فرم';
 });
 root.addEventListener('input',function(e){
  if(!e.target.matches('[data-pgg-festival-title]'))return;
  var row=e.target.closest('.pgg-festival-admin-row');var summary=row&&row.querySelector('[data-pgg-festival-inline-title]');
  if(summary)summary.textContent=e.target.value;
 });
 var form=root.closest('form');
 if(form)form.addEventListener('invalid',function(ev){
  var row=ev.target && ev.target.closest('.pgg-festival-admin-row.is-collapsed');
  if(row){row.classList.remove('is-collapsed');var btn=row.querySelector('[data-pgg-toggle-festival]');if(btn){btn.setAttribute('aria-expanded','true');btn.textContent='جمع‌کردن فرم';}}
 },true);
 if(form)form.addEventListener('submit',function(){
  root.querySelectorAll('.pgg-festival-admin-row.is-collapsed').forEach(function(row){row.classList.remove('is-collapsed');var btn=row.querySelector('[data-pgg-toggle-festival]');if(btn){btn.setAttribute('aria-expanded','true');btn.textContent='جمع‌کردن فرم';}});
 });
})();
