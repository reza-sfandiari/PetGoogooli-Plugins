/* 2.4.9 — avoid expensive third-party autocomplete for our native header search. */
(function(){'use strict';
  // Capture before delegated key/input listeners installed by the suggestion plugin.
  function headerInput(event){
    var t=event.target;
    if(!t || !t.closest || !t.closest('form.pgg-shell__search[data-pgg-native-search]'))return;
    if(t.matches && t.matches('input[name="s"]'))event.stopImmediatePropagation();
  }
  ['input','keyup','keydown','focusin','search'].forEach(function(name){
    document.addEventListener(name,headerInput,true);
  });
})();
