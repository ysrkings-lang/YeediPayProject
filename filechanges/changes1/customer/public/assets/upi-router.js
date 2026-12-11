(function(root,factory){
  var api=factory();
  if(typeof module==='object' && module.exports) module.exports=api;
  if(root) root.YeediUpiRouter=api;
})(typeof window!=='undefined'?window:null,function(){
  'use strict';

  function uniqueRoutes(routes){
    var out=[];
    (routes||[]).forEach(function(uri){
      uri=String(uri||'').trim();
      if(uri && out.indexOf(uri)===-1) out.push(uri);
    });
    return out;
  }

  function launchCascade(options,env){
    options=options||{};
    env=env||{};
    var doc=env.document || (typeof document!=='undefined'?document:null);
    var navigate=env.navigate || function(uri){ window.location.href=uri; };
    var setTimer=env.setTimeout || setTimeout;
    var clearTimer=env.clearTimeout || clearTimeout;
    var routes=uniqueRoutes(options.routes);
    var delay=Math.max(500,Number(options.delayMs||1200));
    var timer=null, index=0, handedOff=false, done=false;

    function cleanup(){
      if(timer!==null){ clearTimer(timer); timer=null; }
      if(doc && doc.removeEventListener) doc.removeEventListener('visibilitychange',onVisibility);
    }
    function finishFallback(){
      if(done) return;
      done=true;
      cleanup();
      if(typeof options.onFallback==='function') options.onFallback();
    }
    function scheduleNext(){
      if(done || handedOff) return;
      timer=setTimer(function(){
        timer=null;
        if(done || handedOff || (doc && doc.hidden)) return;
        index++;
        if(index>=routes.length){ finishFallback(); return; }
        try{ navigate(routes[index]); }catch(e){}
        scheduleNext();
      },delay);
    }
    function onVisibility(){
      if(!doc) return;
      if(doc.hidden){
        handedOff=true;
        if(timer!==null){ clearTimer(timer); timer=null; }
        return;
      }
      if(handedOff && !done){
        done=true;
        cleanup();
        if(typeof options.onReturn==='function') options.onReturn();
      }
    }

    if(doc && doc.addEventListener) doc.addEventListener('visibilitychange',onVisibility);
    if(routes.length===0){ finishFallback(); return {cancel:cleanup}; }
    try{ navigate(routes[0]); }catch(e){}
    scheduleNext();
    return {cancel:function(){done=true;cleanup();}};
  }

  function enhance(scope){
    scope=scope || (typeof document!=='undefined'?document:null);
    if(!scope || !scope.querySelectorAll) return;
    scope.querySelectorAll('[data-upi-router]').forEach(function(box){
      var hint=box.querySelector('[data-upi-hint]');
      box.querySelectorAll('[data-upi-target]').forEach(function(btn){
        btn.addEventListener('click',function(ev){
          ev.preventDefault();
          if(btn.getAttribute('aria-disabled')==='true') return;
          var target=btn.getAttribute('data-upi-target')||'';
          var generic=btn.getAttribute('data-upi-generic')||'';
          var raw=btn.getAttribute('data-upi-raw')||'';
          var label=btn.getAttribute('data-upi-label')||'UPI app';
          if(hint) hint.textContent='Opening '+label+'…';
          try{ if(btn.getAttribute('data-upi-app')) localStorage.setItem('yeedipay_last_upi_app',btn.getAttribute('data-upi-app')); }catch(e){}
          launchCascade({
            routes:[target,generic,raw],
            delayMs:1200,
            onFallback:function(){ if(hint) hint.textContent='UPI app did not open. Scan the same QR above to pay.'; },
            onReturn:function(){ if(hint) hint.textContent='Returned from UPI app. Checking payment confirmation…'; }
          });
        });
      });
    });
  }

  if(typeof document!=='undefined'){
    if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',function(){enhance(document);});
    else enhance(document);
  }

  return {uniqueRoutes:uniqueRoutes,launchCascade:launchCascade,enhance:enhance};
});
