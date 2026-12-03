/* Auto-peek one visible card; no layout shifts; the first user interaction cancels it. */
(function(){'use strict';var o=window.PGGCardOptions||{},used=false,timer=0,card=null,seen=new WeakSet();
var reduced=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
function cancel(){if(timer){clearTimeout(timer);timer=0;}if(card){card.classList.remove('pgg-card--peek');card=null;}}
function stop(){used=true;cancel();}
['pointerdown','touchstart','keydown'].forEach(function(name){document.addEventListener(name,stop,{capture:true,passive:true});});
if(!o.autoPreview||reduced||!('IntersectionObserver' in window))return;
var io=new IntersectionObserver(function(entries){if(used||card||timer)return;for(var i=0;i<entries.length;i++){if(!entries[i].isIntersecting||entries[i].intersectionRatio<.65)continue;card=entries[i].target;timer=setTimeout(function(){timer=0;if(!used&&card&&card.isConnected)card.classList.add('pgg-card--peek');},Math.max(2000,Math.min(10000,Number(o.delay)||4000)));break;}},{threshold:[0,.65,1]});
function watch(){if(used)return;document.querySelectorAll('.pgg-home__product--advanced[data-pgg-card]').forEach(function(c){if(seen.has(c)||!c.querySelector('[data-pgg-peek]'))return;seen.add(c);io.observe(c);});}
watch();document.querySelectorAll('[data-pgg-product-results]').forEach(function(el){if('MutationObserver' in window)new MutationObserver(function(){if(card&&!card.isConnected)cancel();watch();}).observe(el,{subtree:true,childList:true});});
})();

/* v2.7.39 — global product gallery: supports campaign-landing thumbnail-only cards,
   Amazing swipe cards, and AJAX-replaced products with one delegated listener. */
(function(){'use strict';
 var reduce=!!(window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches);
 function galleryOf(el){
   if(!el||!el.closest)return null;
   // Some cached 2.7.37 HTML combines attributes as data-pgg-gallerydata-pgg-amazing-card.
   // The PHP template is fixed in 2.7.38; this fallback makes old cached HTML usable too.
   var found=el.closest('[data-pgg-gallery]');
   if(found)return found;
   var card=el.closest('.pgg-home__product--advanced');
   return card&&card.querySelector('[data-pgg-gallery-slides],[data-pgg-gallery-thumb]')?card:null;
 }
 function thumbnails(g){return Array.prototype.slice.call(g.querySelectorAll('[data-pgg-gallery-thumb]'));}
 function images(g){return Array.prototype.slice.call(g.querySelectorAll('[data-pgg-gallery-slide]'));}
 function activateImage(img){
   if(!img)return;
   var src=img.getAttribute('data-src');
   if(src){
     img.removeAttribute('data-src');
     var set=img.getAttribute('data-srcset');
     var sizes=img.getAttribute('data-sizes');
     img.removeAttribute('data-srcset');img.removeAttribute('data-sizes');
     if(set)img.setAttribute('srcset',set);
     if(sizes)img.setAttribute('sizes',sizes);
     img.src=src;
     img.classList.remove('perfmatters-lazy');
   }
 }
 function visibleIndex(track,slides){
   if(!slides.length)return 0;
   var edge=track.getBoundingClientRect().right;
   var best=0,dist=Infinity;
   slides.forEach(function(slide,i){var gap=Math.abs(slide.getBoundingClientRect().right-edge);if(gap<dist){dist=gap;best=i;}});
   return best;
 }
 function sync(g,index,n){
   g.dataset.pggGalleryIndex=String(index);
   thumbnails(g).forEach(function(button,i){
     var active=i===index;
     button.classList.toggle('is-active',active);
     button.setAttribute('aria-pressed',active?'true':'false');
   });
   var count=g.querySelector('[data-pgg-gallery-counter]');
   if(count)count.textContent=(index+1).toLocaleString('fa-IR')+' / '+n.toLocaleString('fa-IR');
 }
 function jumpTo(track,slide,animate){
   if(!slide)return;
   // Geometry-based delta works with negative RTL scrollLeft (Chrome/Firefox)
   // and avoids scrollIntoView scrolling an ancestor carousel or the whole page.
   var delta=slide.getBoundingClientRect().right-track.getBoundingClientRect().right;
   if(Math.abs(delta)<.8)return;
   if(!animate){
     var previous=track.style.scrollSnapType;
     track.style.scrollSnapType='none';
     track.scrollBy({left:delta,behavior:'instant'});
     void track.offsetWidth;
     track.style.scrollSnapType=previous;
   }else{
     track.scrollBy({left:delta,behavior:reduce?'instant':'smooth'});
   }
 }
 function setIndex(g,index,forward){
   var buttons=thumbnails(g),track=g.querySelector('[data-pgg-gallery-slides]'),slides=images(g);
   var n=track?slides.length:buttons.length;
   if(n<1)return;
   var before=Number(g.dataset.pggGalleryIndex);
   if(!Number.isFinite(before))before=0;
   var target=(index%n+n)%n;
   sync(g,target,n);
   if(track&&slides[target]){
     activateImage(slides[target].querySelector('img'));
     // Edge wraps should not animate *back across all photos* in reverse.
     var wrap=(forward>0&&before===n-1&&target===0)||(forward<0&&before===0&&target===n-1);
     jumpTo(track,slides[target],!wrap);
   }else if(buttons[target]){
     // Non-swiper cards (campaign-landing/shop): replace the single picture directly.
     // Perfmatters may inject srcset/data-src later; clear stale responsive attrs first.
     var img=g.querySelector('.pgg-home__card-media .pgg-home__product-img img');
     var src=buttons[target].getAttribute('data-gallery-url');
     if(img&&src){
       img.removeAttribute('data-src');img.removeAttribute('data-srcset');img.removeAttribute('data-sizes');
       img.removeAttribute('srcset');img.removeAttribute('sizes');
       img.removeAttribute('loading');
       img.classList.remove('perfmatters-lazy');
       img.src=src;
       img.alt=buttons[target].getAttribute('data-gallery-alt')||img.alt;
     }
   }
 }
 document.addEventListener('click',function(event){
   var control=event.target&&event.target.closest&&event.target.closest('[data-pgg-gallery-thumb],[data-pgg-gallery-move]');
   if(!control)return;
   var g=galleryOf(control);if(!g)return;
   event.preventDefault();event.stopPropagation();
   var current=Number(g.dataset.pggGalleryIndex)||0, direction=0;
   if(control.hasAttribute('data-pgg-gallery-thumb'))current=Number(control.getAttribute('data-pgg-gallery-thumb'))||0;
   else{direction=Number(control.getAttribute('data-pgg-gallery-move'))||0;current+=direction;}
   setIndex(g,current,direction);
 },true);
 // Keep the photo count in sync when customers swipe instead of pressing arrows.
 var pending=new WeakSet();
 document.addEventListener('scroll',function(event){
   var track=event.target;
   if(!track||!track.matches||!track.matches('[data-pgg-gallery-slides]')||pending.has(track))return;
   pending.add(track);
   requestAnimationFrame(function(){
     pending.delete(track);
     var g=galleryOf(track);if(!g)return;
     var slides=images(g);if(!slides.length)return;
     var index=visibleIndex(track,slides);
     sync(g,index,slides.length);
     activateImage(slides[index].querySelector('img'));
   });
 },true);
})();
