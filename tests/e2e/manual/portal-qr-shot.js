const path=require('path');const {chromium}=require('@playwright/test');const {login}=require('../responsive-lib');
(async()=>{const br=await chromium.launch();
for(const [w,h,m] of [[1280,900,false],[390,844,true]]){
const ctx=await br.newContext({baseURL:'http://localhost:8080',viewport:{width:w,height:h},isMobile:m});const p=await ctx.newPage();await login(p,'customer');
await p.goto('/c/CUST0001/qr');await p.fill('#amtVal','500').catch(()=>{});await p.waitForSelector('#qr canvas, #qr img',{state:'attached',timeout:20000}).catch(()=>{});await p.waitForTimeout(1200);
await p.screenshot({path:path.join(__dirname,'..','test-results','ui-redesign','after',`portal-qr-${w}.png`),fullPage:true});await ctx.close();}
await br.close();})();
