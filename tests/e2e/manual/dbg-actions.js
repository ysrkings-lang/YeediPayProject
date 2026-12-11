const {chromium,request}=require('@playwright/test');const H=require('../helpers');
(async()=>{const br=await chromium.launch();const page=await (await br.newContext({baseURL:'http://localhost:8080',viewport:{width:1280,height:800}})).newPage();
await page.goto('/p/CUST0001');const amount=H.uniqueAmount();await page.fill('#amtVal',amount);await page.waitForSelector('#qr canvas, #qr img',{state:'attached',timeout:20000});
const ref=((await page.content()).match(/pay\?\/([A-Z0-9]{6,})\?\/status/)||[])[1];
const api=await request.newContext({baseURL:'http://localhost:8080'});await H.sendBankCredit(api,amount,String(Date.now()).slice(-12));await H.customerAcknowledge(page.request,ref);
await page.waitForSelector('#okBox',{timeout:20000});await page.waitForTimeout(500);
console.log(JSON.stringify(await page.evaluate(()=>['.ps-actions','.ps-actions .pay-invoice','.pay-share-box','.pay-share-btn'].map(s=>{const e=document.querySelector(s);const r=e.getBoundingClientRect();const c=getComputedStyle(e);return [s,Math.round(r.width),Math.round(r.height),c.padding,c.whiteSpace,c.fontSize]}))));
await br.close();})();
