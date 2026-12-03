(function(){
  'use strict';
  document.addEventListener('click',function(event){
    var btn=event.target.closest('.pgg-media-button');
    if(!btn || !window.wp || !wp.media) return;
    event.preventDefault();
    var input=btn.closest('.pgg-media-field').querySelector('.pgg-media-url');
    var picker=wp.media({title:'انتخاب بنر',button:{text:'استفاده از تصویر'},multiple:false,library:{type:'image'}});
    picker.on('select',function(){var item=picker.state().get('selection').first().toJSON();if(item.url) { input.value=item.url; input.dispatchEvent(new Event('input', {bubbles:true})); }});
    picker.open();
  });
})();
