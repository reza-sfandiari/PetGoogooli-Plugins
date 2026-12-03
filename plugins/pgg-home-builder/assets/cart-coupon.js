/* PGG Home Builder v2.7.70. Light validation only; WooCommerce owns actual coupon application. */
(function(){
  'use strict';
  if(window.PGGHomeCartCouponV2768){return;}
  window.PGGHomeCartCouponV2768 = true;
  function hideFeedback(coupon){
    var el=coupon && coupon.parentNode && coupon.parentNode.querySelector('.pgg-cart-coupon-feedback');
    if(el){el.hidden=true;el.textContent='';}
  }
  function notify(coupon,text){
    if(!coupon || !coupon.parentNode){return;}
    var el=coupon.parentNode.querySelector('.pgg-cart-coupon-feedback');
    if(!el){
      el=document.createElement('p');el.className='pgg-cart-coupon-feedback';
      el.setAttribute('role','alert');el.setAttribute('aria-live','polite');
      coupon.insertAdjacentElement('afterend',el);
    }
    el.textContent=text;el.hidden=false;
  }
  function check(button, event){
    var coupon=button.closest('.pgg-cart-modern .woocommerce-cart-form .coupon');
    if(!coupon){return;}
    var input=coupon.querySelector('input[name="coupon_code"]');
    if(!input){return;}
    var trimmed=input.value.trim();
    if(!trimmed){
      event.preventDefault();
      event.stopImmediatePropagation();
      input.setAttribute('aria-invalid','true');
      notify(coupon,'لطفاً ابتدا کد تخفیف را وارد کنید.');
      input.focus();
      return false;
    }
    input.value=trimmed;
    input.removeAttribute('aria-invalid');
    hideFeedback(coupon);
    // Do NOT prevent a valid submission. WooCommerce handles its own AJAX/POST.
    return true;
  }
  document.addEventListener('click',function(e){
    if(!e.target || !e.target.closest){return;}
    var btn=e.target.closest('.pgg-cart-modern .woocommerce-cart-form button[name="apply_coupon"]');
    if(btn){check(btn,e);}
  },true);
  document.addEventListener('submit',function(e){
    if(!e.target || !e.target.matches || !e.target.matches('.pgg-cart-modern .woocommerce-cart-form')){return;}
    var submitter=e.submitter;
    if(submitter && submitter.name==='apply_coupon'){check(submitter,e);}
  },true);
  document.addEventListener('input',function(e){
    if(!e.target || !e.target.matches || !e.target.matches('.pgg-cart-modern .woocommerce-cart-form input[name="coupon_code"]')){return;}
    e.target.removeAttribute('aria-invalid');
    hideFeedback(e.target.closest('.coupon'));
  },true);
  // Use the site's EXISTING computed font; never inject a font asset.
  function syncNativeFont(){
    if(!window.getComputedStyle){return;}
    var source=document.querySelector('.pgg-home') || document.body;
    if(!source){return;}
    var family=window.getComputedStyle(source).fontFamily;
    if(!family){return;}
    var carts=document.querySelectorAll('.pgg-cart-modern');
    for(var i=0;i<carts.length;i++){
      carts[i].style.setProperty('--pgg-cart-native-font',family);
    }
  }
  if(document.readyState==='loading'){
    document.addEventListener('DOMContentLoaded',syncNativeFont,{once:true});
  }else{syncNativeFont();}
})();

/* v2.7.81: Disable sticky for tall checkout summaries; no inner scrollbar. */
(function(){'use strict';
 function init(){
  var root=document.querySelector('.pgg-cart-modern');if(!root)return;
  function update(){
   var totals=root.querySelector('.cart-content-wrapper > .cart_totals');if(!totals)return;
   var limit=Math.max(310,window.innerHeight-130);
   totals.classList.toggle('pgg-cart-totals--tall',totals.scrollHeight>limit);
  }
  update();window.addEventListener('resize',update,{passive:true});
  if('ResizeObserver' in window){var observer=new ResizeObserver(update);var sums=root.querySelectorAll('.cart-totals-inner');sums.forEach(function(el){observer.observe(el);});}
  if(window.jQuery){window.jQuery(document.body).on('updated_cart_totals updated_wc_div updated_shipping_method',update);}
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
