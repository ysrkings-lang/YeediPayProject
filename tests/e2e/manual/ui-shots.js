// Screenshots of pay page (with QR), success page at 390px. usage: node manual/ui-shots.js <before|after>
const fs=require('fs'),path=require('path');const {chromium,request}=require('@playwright/test');const H=require('../helpers');
const tag=process.argv[2]||'after';const BASE='http://localhost:8080';H.assertLocal(BASE);
const out=path.join(__dirname,'..','test-results','ui-redesign',tag);fs.mkdirSync(out,{recursive:true});
(async()=>{const br=await chromium.launch();const ctx=await br.newContext({baseURL:BASE,viewport:{width:390,height:844},isMobile:true,hasTouch:true});
const page=await ctx.newPage();const errs=H.watchErrors(page);
await page.goto('/p/CUST0001');await page.screenshot({path:path.join(out,'pay-1-amount.png'),fullPage:true});
const amount=H.uniqueAmount();await page.fill('#amtVal',amount);await page.waitForSelector('#qr canvas, #qr img',{timeout:20000,state:'attached'});await page.waitForTimeout(800);
await page.screenshot({path:path.join(out,'pay-2-qr.png'),fullPage:true});
if(await page.locator('#puAck').count()){await page.check('#puAck');await page.waitForTimeout(300);await page.screenshot({path:path.join(out,'pay-3-ticked.png'),fullPage:true});}
const ref=((await page.content()).match(/pay\\?\/([A-Z0-9]{6,})\\?\/status/)||[])[1];
const api=await request.newContext({baseURL:BASE});
await H.sendBankCredit(api,amount,String(Date.now()).slice(-12));
await page.waitForTimeout(200);
const ack=await H.customerAcknowledge(page.request,ref);
await page.waitForURL(/result/,{timeout:20000}).catch(()=>{});await page.waitForSelector('#okBox',{timeout:20000});await page.waitForTimeout(500);
await page.screenshot({path:path.join(out,'success.png'),fullPage:true});
console.log('ref',ref,'status',ack.status,'errors',JSON.stringify(errs));
await br.close();})();
