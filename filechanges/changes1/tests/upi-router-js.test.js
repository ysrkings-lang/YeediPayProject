const assert = require('assert');
const path = require('path');
const modPath = path.join(__dirname, '../customer/public/assets/upi-router.js');
let router;
try { router = require(modPath); } catch (e) { console.error('FAIL: upi-router.js module missing or unloadable'); process.exit(1); }

function fakeEnv(){
  const timers=[];
  const listeners={};
  const env={
    document:{hidden:false,addEventListener:(n,fn)=>{listeners[n]=fn;},removeEventListener:()=>{}},
    navigateCalls:[],
    setTimeout(fn){timers.push(fn); return timers.length;},
    clearTimeout(){},
    listeners,
    runNext(){const fn=timers.shift(); if(fn) fn();},
  };
  env.navigate=(uri)=>env.navigateCalls.push(uri);
  return env;
}

{
  const env=fakeEnv();
  let fallback=0;
  router.launchCascade({routes:['app-intent','generic-intent','upi://raw'],onFallback:()=>fallback++},env);
  assert.deepStrictEqual(env.navigateCalls,['app-intent']);
  env.runNext();
  assert.deepStrictEqual(env.navigateCalls,['app-intent','generic-intent']);
  env.runNext();
  assert.deepStrictEqual(env.navigateCalls,['app-intent','generic-intent','upi://raw']);
  env.runNext();
  assert.strictEqual(fallback,1);
  console.log('PASS: visible browser cascades app -> generic -> raw -> QR fallback');
}

{
  const env=fakeEnv();
  let returned=0;
  router.launchCascade({routes:['app-intent','generic-intent','upi://raw'],onReturn:()=>returned++},env);
  env.document.hidden=true;
  env.listeners.visibilitychange();
  env.runNext();
  assert.deepStrictEqual(env.navigateCalls,['app-intent']);
  env.document.hidden=false;
  env.listeners.visibilitychange();
  assert.strictEqual(returned,1);
  console.log('PASS: successful external-app handoff cancels cascade and return is detected');
}
console.log('upi-router-js.test.js: PASS');
