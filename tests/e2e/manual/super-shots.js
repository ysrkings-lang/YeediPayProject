// Super Admin responsive audit. usage: node manual/super-shots.js <before|after>
const fs=require('fs'),path=require('path');
const {chromium}=require('@playwright/test');
const {login}=require('../responsive-lib');
const tag=process.argv[2]||'before';
const BASE='http://localhost:8080';
const pages=['','/transactions','/customer-accounts','/banks','/admin-users','/billing','/gst','/reports','/tickets','/wallet','/withdrawal-requests'];
const vps=[[390,844,true],[768,1024,true],[1280,800,false]];
const out=path.join(__dirname,'..','test-results','super-responsive',tag);fs.mkdirSync(out,{recursive:true});
const M=()=>{const W=innerWidth;const de=document.documentElement;
 // true overflow ignoring overflow-x:clip: elements whose box passes the viewport and are not inside a scroll container
 const leaks=[];const inScroll=(el)=>{for(let p=el.parentElement;p&&p!==document.body;p=p.parentElement){const o=getComputedStyle(p).overflowX;if(o==='auto'||o==='scroll')return true}return false};
 document.querySelectorAll('body *').forEach(el=>{const r=el.getBoundingClientRect();if(r.width&&r.right>W+1&&!inScroll(el)&&getComputedStyle(el).position!=='fixed'){leaks.push(el.tagName.toLowerCase()+'.'+(el.className||'').toString().split(' ')[0]+' r='+Math.round(r.right))}});
 const small=[];document.querySelectorAll('a,button,input:not([type=hidden]),select,textarea').forEach(el=>{const r=el.getBoundingClientRect();if(r.width&&r.height&&getComputedStyle(el).visibility!=='hidden'&&r.height<40&&!(el.type==='checkbox'||el.type==='radio'))small.push((el.tagName+'.'+(el.className||el.name||'')).toString().slice(0,30)+' h='+Math.round(r.height))});
 return {sw:de.scrollWidth,iw:W,bodySw:document.body.scrollWidth,leaks:leaks.slice(0,6),nleaks:leaks.length,small:small.length,smallEx:small.slice(0,3)}};
(async()=>{const br=await chromium.launch();const rows=[];
for(const [w,h,m] of vps){const ctx=await br.newContext({baseURL:BASE,viewport:{width:w,height:h},isMobile:m,hasTouch:m});const p=await ctx.newPage();await login(p,'super');
 for(const u of pages){const resp=await p.goto('/super-admin'+u,{waitUntil:'load'});await p.waitForTimeout(300);const r=await p.evaluate(M);
  const name=(u.slice(1)||'dashboard').replace(/\//g,'_');await p.screenshot({path:path.join(out,`${name}-${w}.png`),fullPage:true});
  rows.push({w,u:u||'/',status:resp.status(),...r});}
 await ctx.close();}
await br.close();
for(const r of rows)console.log(`${r.w} ${r.u.padEnd(22)} ${r.status} sw=${r.sw}/${r.iw} leaks=${r.nleaks} small=${r.small} ${r.leaks.slice(0,3).join(' | ')}`);
fs.writeFileSync(path.join(out,'audit.json'),JSON.stringify(rows,null,1));})();
