/* Shared private-cart coordination. Only invalidation tokens cross tabs, never cart data. */
(function(){'use strict';
  if(window.PGGCartSync)return;
  var tail=Promise.resolve(), serial=0, key='pgg-cart-changed-v1';
  function emit(){document.dispatchEvent(new CustomEvent('pgg_home_cart_refresh'));}
  function changed(){
    try{localStorage.setItem(key,Date.now()+':'+(++serial)+':'+Math.random());}catch(_){}
  }
  function run(task){
    function execute(){
      if(navigator.locks && navigator.locks.request){
        var controller=new AbortController();
        var timer=setTimeout(function(){controller.abort();},30000);
        return navigator.locks.request('pgg-cart-mutation-v1',{signal:controller.signal},function(){
          clearTimeout(timer);return task();
        }).finally(function(){clearTimeout(timer);changed();});
      }
      return Promise.resolve().then(task).finally(changed);
    }
    var next=tail.then(execute,execute);tail=next.catch(function(){});return next;
  }
  function json(url,options){
    options=options || {};
    var controller=new AbortController(), timeout=0;
    var settings=Object.assign({},options,{signal:controller.signal,credentials:'same-origin',cache:'no-store'});
    var timer=setTimeout(function(){timeout=1;controller.abort();},options.method==='POST'?25000:12000);
    return fetch(url,settings).then(function(res){return res.json().then(function(body){
      if(!res.ok || !body || !body.success)throw Error(body && body.data && body.data.message || 'ارتباط با سبد خرید برقرار نشد');
      return body.data || {};
    });}).catch(function(err){
      if(timeout)throw Error(options.method==='POST' ? 'پاسخ ثبت تغییر نرسید؛ قبل از تلاش دوباره وضعیت سبد را بررسی کنید.' : 'دریافت سبد طول کشید؛ اتصال را بررسی کنید.');
      throw err;
    }).finally(function(){clearTimeout(timer);});
  }
  window.addEventListener('storage',function(e){if(e.key===key)emit();});
  window.addEventListener('pageshow',function(e){if(e.persisted)emit();});
  document.addEventListener('visibilitychange',function(){if(!document.hidden)emit();});
  function nativeEvents(){
    if(window.jQuery)window.jQuery(document.body).on('added_to_cart.pggSync removed_from_cart.pggSync',changed);
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',nativeEvents,{once:true});else nativeEvents();
  window.PGGCartSync={run:run,json:json,changed:changed};
})();
