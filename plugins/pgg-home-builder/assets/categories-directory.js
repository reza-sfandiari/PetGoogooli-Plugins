(function(){'use strict';
const norm=s=>String(s||'').replace(/[يى]/g,'ی').replace(/ك/g,'ک').replace(/\u200c/g,' ').replace(/\s+/g,' ').trim().toLocaleLowerCase('fa');
function init(root){if(root.dataset.pggCarouselReady)return;
 const tree=root.querySelector('[data-pgg-cat-roots]'),view=root.querySelector('[data-pgg-carousel]'),stage=root.querySelector('[data-pgg-stage]');if(!tree||!view||!stage)return;
 const input=root.querySelector('[data-pgg-category-search]'),clear=root.querySelector('[data-pgg-category-clear]'),empty=root.querySelector('[data-pgg-category-empty]');
 const prev=view.querySelector('[data-pgg-prev]'),next=view.querySelector('[data-pgg-next]'),counter=view.querySelector('[data-pgg-counter]'),crumb=view.querySelector('[data-pgg-crumb]');
 function childEls(el){const wrap=el.querySelector(':scope > .pgg-cat-tree__children');return wrap?Array.from(wrap.children).filter(x=>x.matches('[data-pgg-cat-node]')):[];}
 function parse(el,parent){const a=el.querySelector(':scope > .pgg-cat-tree__item .pgg-cat-tree__link');if(!a)return null;const im=a.querySelector('.pgg-cat-tree__image');const node={name:el.dataset.pggCategoryName||'',url:a.href,image:im?im.innerHTML:'🐾',id:el.dataset.pggCatId||'',parent,children:[],attrs:[]};for(const att of a.attributes){if(att.name.startsWith('data-'))node.attrs.push([att.name,att.value]);}node.children=childEls(el).map(x=>parse(x,node)).filter(Boolean);return node;}
 const roots=Array.from(tree.children).filter(x=>x.matches('[data-pgg-cat-node]')).map(x=>parse(x,null)).filter(Boolean);if(!roots.length)return;
 const rank=node=>{const name=norm(node.name+' '+node.url);if(/سگ|dog/.test(name))return 0;if(/گربه|cat/.test(name))return 1;if(/پرنده|طوطی|مینا|bird|brid/.test(name))return 2;if(/جوند|همستر|خرگوش|rodent/.test(name))return 3;return 4;};roots.sort((a,b)=>rank(a)-rank(b));
 let path=[],idx=0,searching=false,gestureStart=null;
 const items=()=>path.length?path[path.length-1].children:roots;
 function trailButton(name,fn,current){const btn=document.createElement('button');btn.type='button';btn.textContent=name;if(current)btn.className='is-current';btn.addEventListener('click',fn);return btn;}
 function resetSearch(){searching=false;if(input){input.value='';}if(clear)clear.hidden=true;}
 function openNode(node){if(node.children.length){path.push(node);idx=0;resetSearch();render();}else{window.location.assign(node.url);}}
 function makeImage(html){const wrap=document.createElement('div');wrap.className='pgg-cat-carousel__media';wrap.innerHTML=html;wrap.querySelectorAll('img').forEach(img=>{const src=img.getAttribute('data-src');const set=img.getAttribute('data-srcset');if(src)img.setAttribute('src',src);if(set)img.setAttribute('srcset',set);img.removeAttribute('data-src');img.removeAttribute('data-srcset');img.removeAttribute('data-sizes');img.classList.remove('perfmatters-lazy');img.classList.remove('entered');img.loading='lazy';img.decoding='async';img.setAttribute('sizes','(max-width: 600px) 130px, 180px');});return wrap;}
 function card(node,delta,i){const article=document.createElement('article');article.className='pgg-cat-carousel__card'+(delta===0?' is-active':'');article.style.setProperty('--offset',delta);article.dataset.offset=delta;article.setAttribute('aria-label',node.name);article.setAttribute('aria-hidden',delta===0?'false':'true');
  const drill=document.createElement('button');drill.type='button';drill.className='pgg-cat-carousel__drill';drill.tabIndex=delta===0?0:-1;drill.setAttribute('aria-label',node.children.length?'ورود به زیر‌دسته‌های '+node.name:'مشاهده محصولات '+node.name);
  const media=makeImage(node.image),title=document.createElement('strong'),hint=document.createElement('span'),action=document.createElement('span');title.className='pgg-cat-carousel__title';title.textContent=node.name;hint.className='pgg-cat-carousel__hint';hint.textContent=node.children.length?`${node.children.length} زیر‌دسته`:'محصولات موجود';action.className='pgg-cat-carousel__action';action.textContent=node.children.length?'دیدن زیر‌دسته‌ها ←':'دیدن محصولات ←';drill.append(media,title,hint,action);drill.addEventListener('click',()=>{if(delta!==0){idx=i;render();return;}openNode(node);});article.append(drill);
  if(delta===0){const link=document.createElement('a');link.className='pgg-cat-carousel__visit';link.href=node.url;link.textContent='مشاهده محصولات '+node.name+' ←';node.attrs.forEach(([k,v])=>link.setAttribute(k,v));article.append(link);}
  return article;}
 function render(){const current=items();if(!current.length)return;if(idx>=current.length)idx=0;if(idx<0)idx=current.length-1;
  crumb.replaceChildren();crumb.append(trailButton('همه دسته‌ها',()=>{path=[];idx=0;resetSearch();render();},!path.length));path.forEach((node,i)=>{const sep=document.createElement('span');sep.textContent='‹';sep.setAttribute('aria-hidden','true');crumb.append(sep,trailButton(node.name,()=>{path=path.slice(0,i+1);idx=0;resetSearch();render();},i===path.length-1));});
  prev.disabled=next.disabled=current.length<2;counter.textContent=`${idx+1} از ${current.length}`;
  const fragment=document.createDocumentFragment();if(current.length===1){fragment.append(card(current[0],0,0));}else{const offsets=[-1,1];fragment.append(card(current[(idx-1+current.length)%current.length],-1,(idx-1+current.length)%current.length));fragment.append(card(current[(idx+1)%current.length],1,(idx+1)%current.length));fragment.append(card(current[idx],0,idx));}
  stage.replaceChildren(fragment);if(empty)empty.hidden=true;view.hidden=false;
 }
 function navigate(delta){const current=items();if(current.length<2)return;idx=(idx+delta+current.length)%current.length;render();}
 prev.addEventListener('click',()=>navigate(-1));next.addEventListener('click',()=>navigate(1));
 stage.addEventListener('pointerdown',e=>{if(e.pointerType==='mouse'||!e.isPrimary)return;gestureStart={x:e.clientX,y:e.clientY};},{passive:true});
 stage.addEventListener('pointerup',e=>{if(!gestureStart)return;const dx=e.clientX-gestureStart.x,dy=e.clientY-gestureStart.y;gestureStart=null;if(Math.abs(dx)>48&&Math.abs(dx)>Math.abs(dy)*1.5){e.preventDefault();navigate(dx<0?1:-1);stage.dataset.pggSwipe='1';setTimeout(()=>delete stage.dataset.pggSwipe,120);}},{passive:false});
 stage.addEventListener('click',e=>{if(stage.dataset.pggSwipe){e.preventDefault();e.stopPropagation();}},true);
 root.addEventListener('keydown',e=>{if(e.target===input)return;if(e.key==='ArrowLeft'){e.preventDefault();navigate(1);}else if(e.key==='ArrowRight'){e.preventDefault();navigate(-1);}else if(e.key==='Escape'&&path.length){e.preventDefault();path.pop();idx=0;resetSearch();render();}});
 function search(){const query=norm(input.value);if(clear)clear.hidden=!query;if(!query){path=[];idx=0;render();return;}let found=null;function visit(nodes,trail){for(const node of nodes){if(norm(node.name).includes(query)){found={node,trail};return true;}if(visit(node.children,trail.concat(node)))return true;}return false;}visit(roots,[]);if(found){path=found.trail;idx=items().indexOf(found.node);render();}else{if(empty){empty.hidden=false;empty.textContent='دسته‌ای با این نام پیدا نشد.';}}}
 if(input)input.addEventListener('input',search);if(clear)clear.addEventListener('click',()=>{input.value='';search();input.focus();});
 root.dataset.pggCarouselReady='1';root.classList.add('is-carousel-ready');render();
}
function scan(){document.querySelectorAll('.pgg-category-directory--tree').forEach(init);}if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',scan,{once:true});else scan();
})();
