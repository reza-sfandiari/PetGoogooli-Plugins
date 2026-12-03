/* Delegated copy controls for Elementor rerenders and all festival cards. */
(function(){
  'use strict';
  function copy(value){
    if(navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext){
      return navigator.clipboard.writeText(value);
    }
    return new Promise(function(resolve,reject){
      var field=document.createElement('textarea');
      field.value=value;field.readOnly=true;
      field.style.cssText='position:fixed;left:-9999px;opacity:0;';
      document.body.appendChild(field);field.select();
      try { if(document.execCommand('copy')) resolve(); else reject(new Error('copy')); }
      catch(error){ reject(error); }
      field.remove();
    });
  }
  document.addEventListener('click',function(event){
    var button=event.target.closest('[data-pgg-copy-code]');
    if(!button) return;
    var value=button.getAttribute('data-pgg-copy-code')||'';
    if(!/^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$/.test(value)) return;
    var original=button.dataset.pggCopyLabel || button.textContent;
    button.dataset.pggCopyLabel=original;
    copy(value).then(function(){button.textContent='✓ کپی شد';}).catch(function(){
      button.textContent='کد را انتخاب و کپی کنید';
    }).finally(function(){
      window.setTimeout(function(){if(button.isConnected)button.textContent=original;},2100);
    });
  });
})();
