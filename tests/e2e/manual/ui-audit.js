// Responsive + console audit of the main pages of all three panels. Read-only (GET + logins only).
// Needs the throwaway accounts: customer WDE2E01, admin wde2e_admin, super admin wde2e_super (same password).
// Run from tests/e2e:  node manual/ui-audit.js
const { chromium } = require('@playwright/test');
const BASE = process.env.BASE || 'http://localhost:8080';
const PASS = process.env.PASS || 'E2e-Test-Pass-1';
const widths = [['phone', 390, 800], ['tablet', 768, 1000], ['laptop', 1366, 800]];

const PAGES = {
  public: [['/login', null], ['/p/CUST0001', null], ['/admin/login', null], ['/super-admin/login', null]],
  customer: ['/c/WDE2E01', '/c/WDE2E01/qr', '/c/WDE2E01/withdrawals', '/c/WDE2E01/payments', '/c/WDE2E01/billing', '/c/WDE2E01/reports', '/c/WDE2E01/settings', '/c/WDE2E01/statement'],
  admin: ['/admin', '/admin/customers', '/admin/transactions', '/admin/banks', '/admin/wallet', '/admin/withdrawal-requests', '/admin/withdrawal-requests?tab=pending', '/admin/settlements'],
  super: ['/super-admin', '/super-admin/transactions', '/super-admin/customer-accounts', '/super-admin/banks', '/super-admin/admin-users', '/super-admin/billing', '/super-admin/reports', '/super-admin/wallet', '/super-admin/withdrawal-requests'],
};

(async () => {
  let browser;
  try { browser = await chromium.launch(); } catch (e) { browser = await chromium.launch({ channel: 'msedge' }); }
  const issues = []; let checked = 0;
  const audit = async (ctx, label, url, [wname, w, h]) => {
    const page = await ctx.newPage();
    await page.setViewportSize({ width: w, height: h });
    const errs = [];
    page.on('pageerror', (e) => errs.push('JS: ' + e.message.slice(0, 80)));
    page.on('console', (m) => { if (m.type() === 'error' && !/favicon|ERR_FAILED|net::/.test(m.text())) errs.push('console: ' + m.text().slice(0, 80)); });
    page.on('response', (r) => { const u = r.url(); if (r.status() >= 400 && u.startsWith(BASE) && !/favicon/.test(u)) errs.push(`HTTP ${r.status()} ${u.replace(BASE, '')}`); });
    try {
      const resp = await page.goto(BASE + url, { waitUntil: 'load', timeout: 30000 });
      if (resp && resp.status() >= 400) errs.push('page HTTP ' + resp.status());
      await page.waitForTimeout(250);
      const m = await page.evaluate(() => {
        const de = document.documentElement;
        const wide = [...document.querySelectorAll('body *')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.right > window.innerWidth + 2 && getComputedStyle(e).position !== 'fixed'; }).length;
        const tiny = [...document.querySelectorAll('a,button,input,select')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && (r.height < 30 || r.width < 30) && e.offsetParent !== null && !/checkbox|radio|hidden/.test(e.type || ''); }).length;
        return { over: de.scrollWidth - window.innerWidth, wide, tiny, blank: document.body.innerText.trim().length < 20 };
      });
      checked++;
      if (m.over > 1) issues.push(`${label} ${wname} ${url}: page scrolls sideways by ${m.over}px`);
      if (m.blank) issues.push(`${label} ${wname} ${url}: page looks blank`);
      if (wname === 'phone' && m.tiny > 6) issues.push(`${label} phone ${url}: ${m.tiny} tap targets smaller than 30px`);
      for (const e of [...new Set(errs)]) issues.push(`${label} ${wname} ${url}: ${e}`);
    } catch (e) { issues.push(`${label} ${wname} ${url}: ${e.message.split('\n')[0]}`); }
    await page.close();
  };
  const login = async (path, fields) => {
    const ctx = await browser.newContext({ baseURL: BASE });
    const p = await ctx.newPage(); p.setDefaultTimeout(60000);
    await p.goto(path);
    for (const [sel, val] of fields) await p.fill(sel, val);
    await p.locator('form button').first().click();
    await p.waitForLoadState('load');
    await p.close();
    return ctx;
  };
  const pub = await browser.newContext({ baseURL: BASE });
  for (const [u] of PAGES.public) for (const wd of widths) await audit(pub, 'public', u, wd);
  const cust = await login('/login', [['input[name=login]', 'WDE2E01'], ['input[name=password]', PASS]]);
  for (const u of PAGES.customer) for (const wd of widths) await audit(cust, 'customer', u, wd);
  const adm = await login('/admin/login', [['input[name=username]', 'wde2e_admin'], ['input[name=password]', PASS]]);
  for (const u of PAGES.admin) for (const wd of widths) await audit(adm, 'admin', u, wd);
  const sup = await login('/super-admin/login', [['input[name=username]', 'wde2e_super'], ['input[name=password]', PASS]]);
  for (const u of PAGES.super) for (const wd of widths) await audit(sup, 'super', u, wd);
  await browser.close();
  console.log(`audited ${checked} page/width combinations`);
  if (!issues.length) console.log('NO ISSUES'); else { console.log(`${issues.length} issue(s):`); issues.forEach((i) => console.log(' - ' + i)); }
})();
