/* Only enqueued on staging: keep theme toolbar and late-inserted internal links local. */
(function(){
  'use strict';
  var config=window.PGGHomeStageLinks;
  if(!config || !config.home)return;
  var home=new URL(config.home,location.href);
  var hosts=Array.isArray(config.hosts)?config.hosts:[];
  if(!hosts.length)return;
  function rewrite(link){
    var raw=link.getAttribute('href');
    if(!raw)return;
    try{
      var url=new URL(raw,location.href);
      if(!/^https?:$/.test(url.protocol) || hosts.indexOf(url.hostname.replace(/\.$/, ''))===-1 || url.origin===home.origin)return;
      url.protocol=home.protocol;url.hostname=home.hostname;url.port=home.port;
      link.setAttribute('href',url.href);
    }catch(_){}
  }
  function scan(root){
    if(root.nodeType!==1)return;
    if(root.matches('a[href]'))rewrite(root);
    root.querySelectorAll('a[href]').forEach(rewrite);
  }
  function init(){
    scan(document.body);
    new MutationObserver(function(records){
      records.forEach(function(record){record.addedNodes.forEach(scan);});
    }).observe(document.body,{childList:true,subtree:true});
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
