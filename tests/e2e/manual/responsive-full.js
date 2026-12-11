// Crawls every reachable GET page of the customer, admin and super-admin panels (depth 3) and checks each at
// phone / tablet / laptop widths: page-level sideways scroll, elements that stick out of the screen (outside a
// scrolling container), blank pages, JS errors and broken requests. Read-only: GET requests and logins only.
// Run from tests/e2e:  node manual/responsive-full.js
const { chromium } = require('@playwright/test');
const BASE = process.env.BASE || 'http://localhost:8080';
const ACCOUNTS = {
  customer: { login: '/login', fields: [['input[name=login]', 'CUST0001'], ['input[name=password]', process.env.CPASS || 'Yeedi@Demo2026']], start: ['/c/CUST0001'] },
  admin: { login: '/admin/login', fields: [['input[name=username]', 'superadmin'], ['input[name=password]', process.env.APASS || 'SuperAdmin@Yeedi2026']], start: ['/admin'] },
  super: { login: '/super-admin/login', fields: [['input[name=username]', 'superadmin'], ['input[name=password]', process.env.APASS || 'SuperAdmin@Yeedi2026']], start: ['/super-admin'] },
};
const PUBLIC = ['/login', '/p/CUST0001', '/admin/login', '/super-admin/login'];
const widths = [['phone', 360, 780], ['tablet', 768, 1000], ['laptop', 1366, 768]];
const SKIP = /logout|\/cancel|\.(css|js|png|jpg|jpeg|svg|pdf|csv|xls|xlsx|mp4|ico)(\?|$)|^\/(image|video|assets)\/|\/invoice\.|\/download|\/export|razorpay\/order|^\/api\//i;

(async () => {
  let browser;
  try { browser = await chromium.launch(); } catch (e) { browser = await chromium.launch({ channel: 'msedge' }); }
  const issues = []; let pages = 0;

  async function login(name) {
    const a = ACCOUNTS[name];
    const ctx = await browser.newContext({ baseURL: BASE });
    const p = await ctx.newPage(); p.setDefaultTimeout(60000);
    await p.goto(a.login);
    for (const [sel, v] of a.fields) await p.fill(sel, v);
    await p.locator('form button').first().click();
    await p.waitForLoadState('load');
    await p.close();
    return ctx;
  }

  async function crawl(ctx, starts) {
    const seen = new Set(); let frontier = [...starts]; const all = [];
    for (let depth = 0; depth < 3; depth++) {
      const next = [];
      for (const u of frontier) {
        if (seen.has(u)) continue; seen.add(u);
        const p = await ctx.newPage();
        try {
          const r = await p.goto(BASE + u, { waitUntil: 'domcontentloaded', timeout: 30000 });
          if (r && r.status() < 400 && !/\/login/.test(p.url())) {
            all.push(u);
            const links = await p.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => a.getAttribute('href')));
            for (let l of links) {
              if (!l || l[0] !== '/' || l.startsWith('//') || l.includes('#')) continue;
              if (SKIP.test(l)) continue;
              l = l.replace(/&amp;/g, '&');
              if (!seen.has(l)) next.push(l);
            }
          }
        } catch (e) { /* ignore */ }
        await p.close();
      }
      frontier = [...new Set(next)].slice(0, 120);
    }
    return all;
  }

  async function audit(ctx, label, url, [wname, w, h]) {
    const p = await ctx.newPage();
    await p.setViewportSize({ width: w, height: h });
    const errs = [];
    p.on('pageerror', (e) => errs.push('JS error: ' + e.message.slice(0, 90)));
    p.on('response', (r) => { const u = r.url(); if (r.status() >= 400 && u.startsWith(BASE) && !/favicon/.test(u)) errs.push(`HTTP ${r.status()} ${u.replace(BASE, '')}`); });
    try {
      const r = await p.goto(BASE + url, { waitUntil: 'load', timeout: 30000 });
      if (r && r.status() >= 400) errs.push('page HTTP ' + r.status());
      await p.waitForTimeout(200);
      const m = await p.evaluate(() => {
        const de = document.documentElement;
        const inScroller = (e) => { for (let n = e.parentElement; n && n !== document.body; n = n.parentElement) { const o = getComputedStyle(n).overflowX; if (o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip') return true; } return false; };
        const sticking = [...document.querySelectorAll('body *')].filter((e) => {
          const r = e.getBoundingClientRect(); const cs = getComputedStyle(e);
          return r.width > 0 && r.height > 0 && r.right > window.innerWidth + 2 && cs.position !== 'fixed' && cs.display !== 'none' && cs.visibility !== 'hidden' && !inScroller(e);
        }).slice(0, 3).map((e) => e.tagName.toLowerCase() + (e.className && typeof e.className === 'string' ? '.' + e.className.split(' ')[0] : ''));
        const fixedWide = [...document.querySelectorAll('*')].filter((e) => getComputedStyle(e).position === 'fixed' && e.getBoundingClientRect().width > window.innerWidth + 2).length;
        return { over: de.scrollWidth - window.innerWidth, sticking, fixedWide, blank: document.body.innerText.trim().length < 15 };
      });
      pages++;
      if (m.over > 1) issues.push(`${label} ${wname} ${url}: page scrolls sideways by ${m.over}px (sticking out: ${m.sticking.join(', ') || 'n/a'})`);
      else if (m.sticking.length) issues.push(`${label} ${wname} ${url}: element sticks out of the screen: ${m.sticking.join(', ')}`);
      if (m.fixedWide) issues.push(`${label} ${wname} ${url}: fixed element wider than the screen`);
      if (m.blank) issues.push(`${label} ${wname} ${url}: page looks blank`);
    } catch (e) { issues.push(`${label} ${wname} ${url}: ${e.message.split('\n')[0]}`); }
    for (const e of [...new Set(errs)]) issues.push(`${label} ${wname} ${url}: ${e}`);
    await p.close();
  }

  const pub = await browser.newContext({ baseURL: BASE });
  for (const u of PUBLIC) for (const wd of widths) await audit(pub, 'public', u, wd);
  const summary = {};
  for (const name of Object.keys(ACCOUNTS)) {
    const ctx = await login(name);
    const list = await crawl(ctx, ACCOUNTS[name].start);
    summary[name] = list.length;
    console.log(`${name}: ${list.length} pages found`);
    for (const u of list) for (const wd of widths) await audit(ctx, name, u, wd);
  }
  await browser.close();
  console.log(`\naudited ${pages} page/width combinations`);
  const grouped = {};
  for (const i of issues) { const k = i.replace(/^(\S+) (phone|tablet|laptop) /, '$1 '); (grouped[k] = grouped[k] || []).push(i.split(' ')[1]); }
  const keys = Object.keys(grouped);
  if (!keys.length) console.log('NO ISSUES');
  else { console.log(`${keys.length} distinct issue(s):`); keys.forEach((k) => console.log(` - [${[...new Set(grouped[k])].join('/')}] ${k}`)); }
})();
