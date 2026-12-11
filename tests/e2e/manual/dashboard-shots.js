// Screenshots of the customer dashboard (admin view of a customer, and the customer's own portal).
//   node manual/dashboard-shots.js before     -> test-results/screenshots/dashboard-before-*.png
//   node manual/dashboard-shots.js after      -> test-results/screenshots/dashboard-after-*.png
// LOCAL TEST SERVER ONLY.
const path = require('path');
const { chromium } = require('@playwright/test');

const tag = process.argv[2] || 'after';
const BASE = process.env.E2E_BASE_URL || 'http://localhost:8080';
if (!['localhost', '127.0.0.1'].includes(new URL(BASE).hostname)) throw new Error('local test server only');
const PW = process.env.E2E_ADMIN_PASSWORD || 'Ya2etxn4PuZ8kjcQpDFS#9';
const out = path.join(__dirname, '..', 'test-results', 'screenshots');
const sizes = { desktop: { width: 1440, height: 900 }, tablet: { width: 820, height: 1100 }, mobile: { width: 390, height: 844 } };

(async () => {
  const br = await chromium.launch();
  for (const [name, vp] of Object.entries(sizes)) {
    // 1) admin viewing a customer account (the page you were looking at)
    const a = await br.newContext({ baseURL: BASE, viewport: vp, isMobile: name === 'mobile', hasTouch: name === 'mobile' });
    const ap = await a.newPage();
    await ap.goto('/admin/login');
    await ap.locator('input[name="username"]').fill('admin');
    await ap.locator('input[name="password"]').fill(PW);
    await ap.locator('form button, form input[type=submit]').first().click();
    await ap.goto('/admin/accounts/CUSTB001');
    await ap.waitForLoadState('load');
    await ap.waitForTimeout(900); // let the entrance animation finish
    await ap.screenshot({ path: path.join(out, `dashboard-${tag}-admin-CUSTB001-${name}.png`), fullPage: true });
    await a.close();
    // 2) the customer's own portal (has payments, so it shows the populated state)
    const c = await br.newContext({ baseURL: BASE, viewport: vp, isMobile: name === 'mobile', hasTouch: name === 'mobile' });
    const cp = await c.newPage();
    await cp.goto('/login');
    await cp.locator('input[name="login"]').fill('democustomer');
    await cp.locator('input[name="password"]').fill(PW);
    await cp.locator('form[action="/login"] button').first().click();
    await cp.waitForURL(/\/c\/CUST0001/);
    await cp.waitForLoadState('load');
    await cp.waitForTimeout(900);
    await cp.screenshot({ path: path.join(out, `dashboard-${tag}-customer-CUST0001-${name}.png`), fullPage: true });
    await c.close();
  }
  await br.close();
  console.log('saved dashboard-' + tag + '-*.png');
})();
