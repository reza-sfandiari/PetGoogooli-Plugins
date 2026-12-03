/* Petgoogooli Home Builder — accessible, bidirectional, infinite native slider. */
(function(){
  'use strict';
  var persianDigits='۰۱۲۳۴۵۶۷۸۹';
  function faNumber(value){return String(value).replace(/[0-9]/g,function(d){return persianDigits[Number(d)];});}
  var reduce=!!(window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  document.querySelectorAll('[data-pgg-slider]').forEach(function(slider){
    var track=slider.querySelector('[data-pgg-track]');
    if(!track)return;
    var originals=Array.prototype.slice.call(track.querySelectorAll('[data-pgg-slide]'));
    var count=originals.length;
    if(!count)return;
    var current=slider.querySelector('[data-pgg-current]');
    var total=slider.querySelector('[data-pgg-total]');
    if(total)total.textContent=faNumber(count);
    var active=0;
    var physical=count>1?1:0;
    var scrollFrame=0;
    var settleTimer=null;
    var transitionTimer=null;
    var normalizing=false;
    function width(){return Math.max(1,track.clientWidth);}
    function clamp(n,min,max){return Math.max(min,Math.min(max,n));}
    function report(){if(current)current.textContent=faNumber(active+1);}
    function absoluteJump(position){
      normalizing=true;
      var snap=track.style.scrollSnapType;
      track.style.scrollSnapType='none';
      track.scrollTo({left:position*width(),behavior:'instant'});
      // Restore snap after layout to avoid a visible reverse animation.
      void track.offsetWidth;
      track.style.scrollSnapType=snap;
      requestAnimationFrame(function(){normalizing=false;});
    }
    if(count>1){
      // Sentinel clones allow the user to swipe across either edge naturally.
      var before=originals[count-1].cloneNode(true);
      var after=originals[0].cloneNode(true);
      [before,after].forEach(function(clone){
        clone.setAttribute('aria-hidden','true');
        clone.querySelectorAll('a,button,input,[tabindex]').forEach(function(item){item.setAttribute('tabindex','-1');});
        // Never eagerly fetch a duplicate hero image.
        clone.querySelectorAll('img').forEach(function(img){img.removeAttribute('fetchpriority');img.setAttribute('loading','lazy');});
      });
      track.insertBefore(before,originals[0]);
      track.appendChild(after);
      absoluteJump(1);
    }
    function indexFromPosition(){return clamp(Math.round(track.scrollLeft/width()),0,count+1);}
    function normalize(){
      if(count<2)return;
      physical=indexFromPosition();
      if(physical===0){physical=count;absoluteJump(physical);}
      else if(physical===count+1){physical=1;absoluteJump(physical);}
      active=physical-1;
      report();
    }
    function onScroll(){
      if(normalizing)return;
      if(scrollFrame)cancelAnimationFrame(scrollFrame);
      scrollFrame=requestAnimationFrame(function(){
        scrollFrame=0;
        var index=indexFromPosition();
        active=(index===0?count-1:index===count+1?0:index-1);
        report();
      });
      clearTimeout(settleTimer);
      settleTimer=setTimeout(normalize,130);
    }
    function move(direction){
      if(count<2)return;
      clearTimeout(settleTimer);
      clearTimeout(transitionTimer);
      // If a prior transition has reached a sentinel, normalize first.
      var sensed=indexFromPosition();
      if(sensed===0||sensed===count+1){
        physical=sensed===0?count:1;
        absoluteJump(physical);
      }else{
        physical=clamp(sensed,1,count);
      }
      physical+=direction;
      active=(physical===0?count-1:physical===count+1?0:physical-1);
      report();
      track.scrollTo({left:physical*width(),behavior:reduce?'auto':'smooth'});
      // Cover browsers without scrollend and reduced-motion instant movement.
      transitionTimer=setTimeout(normalize,reduce?30:420);
    }
    report();
    var prev=slider.querySelector('[data-pgg-prev]');
    var next=slider.querySelector('[data-pgg-next]');
    if(prev)prev.addEventListener('click',function(){move(-1);});
    if(next)next.addEventListener('click',function(){move(1);});
    if(count>1){
      track.addEventListener('scroll',onScroll,{passive:true});
      if('onscrollend' in track)track.addEventListener('scrollend',function(){clearTimeout(settleTimer);normalize();});
      if('ResizeObserver' in window){
        var lastWidth=width();
        new ResizeObserver(function(){
          var newWidth=width();
          if(Math.abs(newWidth-lastWidth)<1)return;
          lastWidth=newWidth;
          clearTimeout(settleTimer);
          clearTimeout(transitionTimer);
          physical=active+1;
          absoluteJump(physical);
        }).observe(track);
      }else{
        window.addEventListener('resize',function(){physical=active+1;absoluteJump(physical);},{passive:true});
      }
    }
  });
  document.querySelectorAll('.pgg-home__sort select[data-pgg-sort]').forEach(function(select){
    select.addEventListener('change',function(){
      if(this.form){
        if(typeof this.form.requestSubmit==='function')this.form.requestSubmit();
        else this.form.submit();
      }
    });
  });
})();

/* 2.7.35 — Accessible Amazing carousel. Use scrollIntoView to handle RTL scrollLeft models. */
(function(){
  'use strict';
  var reduce=!!(window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  document.querySelectorAll('#pgg-section-amazing').forEach(function(section){
    var stage=section.querySelector('[data-pgg-amazing-stage]');
    if(!stage)return;
    function navigate(delta){
      // Resolve the track on every click: the product-sort AJAX may replace it.
      var track=section.querySelector('[data-pgg-amazing-track]');
      if(!track)return;
      var items=Array.prototype.slice.call(track.children).filter(function(el){return el.classList.contains('pgg-home__product');});
      if(items.length<2)return;
      var edge=track.getBoundingClientRect().right;
      var nearest=0,distance=Infinity;
      items.forEach(function(el,i){
        var dx=Math.abs(el.getBoundingClientRect().right-edge);
        if(dx<distance){distance=dx;nearest=i;}
      });
      var endDistance=Math.max(0,track.scrollWidth-track.clientWidth);
      var atStart=Math.abs(track.scrollLeft)<3;
      var atEnd=Math.abs(track.scrollLeft)>=endDistance-3;
      var wrap=(delta>0&&atEnd)||(delta<0&&atStart);
      var target=wrap?(delta>0?0:items.length-1):(nearest+delta+items.length)%items.length;
      // Move this exact horizontal track. Avoid scrollIntoView, which can scroll
      // the entire page or a nested Elementor container too.
      var dx=items[target].getBoundingClientRect().right-track.getBoundingClientRect().right;
      if(typeof track.scrollBy==='function')track.scrollBy({left:dx,behavior:(wrap||nearest+delta<0||nearest+delta>=items.length||reduce)?'instant':'smooth'});
      else track.scrollLeft+=dx;
    }
    var back=stage.querySelector('[data-pgg-amazing-back]');
    var next=stage.querySelector('[data-pgg-amazing-next]');
    if(back)back.addEventListener('click',function(){navigate(-1);});
    if(next)next.addEventListener('click',function(){navigate(1);});
  });
})();
