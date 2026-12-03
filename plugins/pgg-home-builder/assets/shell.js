(function(){'use strict';document.querySelectorAll('.pgg-shell__search').forEach(function(f){f.addEventListener('submit',function(e){var i=f.querySelector('input[name="pgg_shop_q"]');if(i&&!i.value.trim()){e.preventDefault();i.focus();}});});})();
/* v2.3.4: optional header-only light/dark toggle and dropdown dismissal. */
(function(){'use strict';
 var head=document.querySelector('.pgg-shell__desktop--modern');
 if(!head)return;
 var toggle=head.querySelector('.pgg-shell__theme-toggle');
 var key='pgg_home_desktop_header_theme';
 function apply(mode){
  head.setAttribute('data-pgg-header-theme',mode);
  if(toggle)toggle.setAttribute('aria-pressed',mode==='dark'?'true':'false');
 }
 try{if(localStorage.getItem(key)==='dark')apply('dark');}catch(e){}
 if(toggle)toggle.addEventListener('click',function(){
  var mode=head.getAttribute('data-pgg-header-theme')==='dark'?'light':'dark';apply(mode);
  try{localStorage.setItem(key,mode);}catch(e){}
 });
 var details=head.querySelector('.pgg-shell__catalog');
 if(details){
  document.addEventListener('click',function(e){if(details.open&&!details.contains(e.target))details.open=false;});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&details.open){details.open=false;details.querySelector('summary').focus();}});
 }
})();
