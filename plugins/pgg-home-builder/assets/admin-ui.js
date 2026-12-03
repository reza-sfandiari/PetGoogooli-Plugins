/* Home Builder 2.7.75 – progressive, admin-only UX. Never changes option values. */
(function(){
  'use strict';
  function setup(){
    var root=document.querySelector('.pgg-admin-ui');
    if(!root) return;
    var form=root.querySelector('.pgg-admin-form');
    var panels=Array.prototype.slice.call(root.querySelectorAll('.pgg-admin-box[data-pgg-group]'));
    var nav=Array.prototype.slice.call(root.querySelectorAll('[data-pgg-nav]'));
    var overview=root.querySelector('[data-pgg-overview]');
    var index=root.querySelector('#pgg-admin-section-index');
    var search=root.querySelector('#pgg-admin-setting-search');
    var clear=root.querySelector('#pgg-admin-clear-search');
    var searchResult=root.querySelector('#pgg-admin-search-result');
    var saveState=root.querySelector('#pgg-admin-save-state');
    if(!form||!overview||!index||!search||!nav.length||!panels.length) return;
    var group='overview', dirty=false, submitting=false;
    // Avoid converting the settings form or renaming any input. Hidden panels remain in POST.
    function norm(value){return String(value||'').replace(/[ي]/g,'ی').replace(/[ك]/g,'ک').replace(/\s+/g,' ').toLocaleLowerCase('fa').trim();}
    function labelText(panel){
      return norm(panel.textContent || '')+' '+norm(Array.prototype.map.call(panel.querySelectorAll('input[type="text"],input[type="url"],textarea'),function(el){return el.value||'';}).join(' '));
    }
    function updateIndex(list){
      index.textContent='';
      if(list.length<2){index.hidden=true;return;}
      index.hidden=false;
      var label=document.createElement('span');label.textContent='در این بخش:';index.appendChild(label);
      list.forEach(function(panel,i){
        var title=panel.querySelector('h2');
        if(!title) return;
        if(!panel.id) panel.id='pgg-admin-panel-'+i+'-'+panel.dataset.pggGroup;
        var btn=document.createElement('button');btn.type='button';
        btn.textContent=title.textContent.replace(/^\s*[۰-۹0-9]+[.)،.\s]*/,'').trim();
        btn.addEventListener('click',function(){panel.scrollIntoView({behavior:'smooth',block:'start'});});
        index.appendChild(btn);
      });
    }
    function activate(next, scroll){
      group=next;
      var searching=!!norm(search.value);
      nav.forEach(function(button){
        var on=!searching&&button.dataset.pggNav===group;
        button.classList.toggle('is-active',on);
        if(on)button.setAttribute('aria-current','page');else button.removeAttribute('aria-current');
      });
      overview.classList.toggle('pgg-admin-visible',!searching&&group==='overview');
      var shown=[];
      panels.forEach(function(panel){
        var show=searching ? labelText(panel).includes(norm(search.value)) : panel.dataset.pggGroup===group;
        panel.classList.toggle('pgg-admin-visible',show);
        if(show) shown.push(panel);
      });
      clear.hidden=!searching;
      if(searching){
        searchResult.textContent=shown.length+' بخش مرتبط پیدا شد';
        updateIndex([]);
      }else{
        searchResult.textContent='';
        updateIndex(shown);
      }
      if(scroll){
        var spot=root.querySelector('.pgg-admin-toolbar');
        if(spot)spot.scrollIntoView({behavior:'smooth',block:'start'});
      }
    }
    nav.forEach(function(button){button.addEventListener('click',function(){
      search.value='';activate(button.dataset.pggNav,true);
      // Hash keeps the chosen tab visible on refresh without server-side state.
      if(history.replaceState){history.replaceState(null,'','#pgg-admin-'+group);}
    });});
    root.querySelectorAll('[data-pgg-goto]').forEach(function(button){button.addEventListener('click',function(){
      search.value='';activate(button.dataset.pggGoto,true);
      if(history.replaceState)history.replaceState(null,'','#pgg-admin-'+group);
    });});
    search.addEventListener('input',function(){activate(group,false);});
    clear.addEventListener('click',function(){search.value='';activate(group,false);search.focus();});
    // Dirty flag is informational only; it cannot suppress any checkout/cart or site action.
    function markDirty(){if(dirty)return;dirty=true;saveState.textContent='تغییرات ذخیره‌نشده داری';saveState.classList.add('is-dirty');}
    form.addEventListener('input',markDirty);
    form.addEventListener('change',markDirty);
    form.addEventListener('submit',function(){submitting=true;saveState.textContent='در حال ارسال تنظیمات…';saveState.classList.add('is-saving');});
    window.addEventListener('beforeunload',function(event){
      if(!dirty||submitting)return;
      event.preventDefault();event.returnValue='';
    });
    // Copy already published shortcodes; no new endpoints or options.
    root.querySelectorAll('[data-pgg-copy]').forEach(function(btn){btn.addEventListener('click',function(){
      var value=btn.dataset.pggCopy;
      var feedback=root.querySelector('#pgg-admin-copy-status');
      function done(ok){if(feedback)feedback.textContent=ok?'شورت‌کد کپی شد: '+value:'کپی خودکار در دسترس نیست؛ شورت‌کد را انتخاب و دستی کپی کن.';}
      if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(value).then(function(){done(true);},function(){done(false);});}
      else{var area=document.createElement('textarea');area.value=value;area.style.position='fixed';area.style.opacity='0';document.body.appendChild(area);area.select();var ok=false;try{ok=document.execCommand('copy');}catch(e){}area.remove();done(ok);}
    });});
    // Warn rather than block sensitive options; no automatic activation or changes.
    [
      {name:'pgg[woodmart_elementor_cards_sitewide]',message:'هشدار: اعمال سراسری کارت‌های Elementor ممکن است تمام صفحات فروشگاه را تغییر دهد. ابتدا با کلاس pgg-wdb-enable روی یک ویجت تست کن.'},
      {name:'pgg[shop_archive_enabled]',message:'هشدار: این گزینه ظاهر آرشیو اصلی /shop/ را تغییر می‌دهد. ابتدا روی صفحه آزمایشی بررسی کن.'},
      {name:'pgg[shell_enabled]',message:'پیش از فعال‌کردن هدر جدید، نمایش موبایل، سایدبار و مرحله پرداخت را بررسی کن.'}
    ].forEach(function(item){
      var input=Array.prototype.find.call(form.querySelectorAll('input[type="checkbox"]'),function(el){return el.name===item.name;});
      if(!input)return;
      var parent=input.closest('label');if(!parent)return;
      var warning=document.createElement('p');warning.className='pgg-admin-risk';warning.textContent=item.message;
      parent.insertAdjacentElement('afterend',warning);
      function sync(){warning.hidden=!input.checked;}
      input.addEventListener('change',sync);sync();
    });
    // Small inline preview for chosen image, no duplicate WP media picker and no external font.
    root.querySelectorAll('.pgg-media-field').forEach(function(field){
      var input=field.querySelector('.pgg-media-url');if(!input)return;
      var preview=document.createElement('img');preview.className='pgg-media-preview';preview.alt='پیش‌نمایش تصویر انتخاب‌شده';preview.loading='lazy';
      field.appendChild(preview);
      function sync(){
        var u=(input.value||'').trim();
        if(!u||!(/^(https?:\/\/|\/)/i).test(u)){preview.hidden=true;preview.removeAttribute('src');return;}
        // Preview uses the exact user-configured media URL; no fetching in JS.
        preview.hidden=false;preview.src=u;
      }
      preview.addEventListener('error',function(){preview.hidden=true;});
      input.addEventListener('input',sync);sync();
    });
    var start=String(location.hash||'').replace(/^#pgg-admin-/,'');
    if(!nav.some(function(b){return b.dataset.pggNav===start;}))start='overview';
    root.classList.add('pgg-admin-ready');
    activate(start,false);
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',setup,{once:true});else setup();
})();
