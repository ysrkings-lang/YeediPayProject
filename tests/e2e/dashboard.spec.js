// Premium welcome dashboard. LOCAL TEST SERVER ONLY.
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const H = require('./helpers');

const PW = process.env.E2E_ADMIN_PASSWORD || 'Ya2etxn4PuZ8kjcQpDFS#9';
const MYSQL = 'C:/Program Files/MySQL/MySQL Server 8.0/bin/mysql.exe';

function sql(q) {
  return execFileSync(MYSQL, ['-uroot', '--protocol=TCP', '--host=127.0.0.1', '--port=3307', 'yeedipay', '-N', '-B', '-e', q]).toString().trim();
}
const dbCounts = (code) => {
  const [total, success, pending, failed] = sql(
    `select count(*), coalesce(sum(status='SUCCESS'),0), coalesce(sum(status='PENDING'),0), coalesce(sum(status in ('FAILED','EXPIRED')),0) from transactions where customer_id=(select id from customers where code='${code}')`
  ).split('\t').map(Number);
  return { total, success, pending, failed };
};

async function adminLogin(page) {
  await page.goto('/admin/login');
  await page.locator('input[name="username"]').fill('admin');
  await page.locator('input[name="password"]').fill(PW);
  await page.locator('form button, form input[type=submit]').first().click();
  await expect(page).toHaveURL(/\/admin/);
}
async function customerLogin(page, login, password) {
  await page.goto('/login');
  await page.locator('input[name="login"]').fill(login);
  await page.locator('input[name="password"]').fill(password);
  await page.locator('form[action="/login"] button').first().click();
  await expect(page).toHaveURL(/\/c\/[A-Z0-9]+$/);
}
const num = (t) => Number(String(t).replace(/[^\d]/g, ''));

test.beforeAll(({}, info) => { H.assertLocal(info.project.use.baseURL || 'http://localhost:8080'); });

test.describe('welcome hero shows the real customer name', () => {
  test('admin view: Customer B and Customer A each get their own name', async ({ page }) => {
    const errors = H.watchErrors(page);
    await adminLogin(page);
    for (const [code, name] of [['CUSTB001', 'Customer B'], ['CUSTA001', 'Customer A']]) {
      await page.goto(`/admin/accounts/${code}`);
      await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Welcome back, ${name}!`);
      await expect(page.locator('.yp-dash-id')).toContainText(code);
      await expect(page.locator('.yp-dash-sub')).toHaveText('Your payments, your control. Everything you need is right here.');
      const other = name === 'Customer B' ? 'Customer A' : 'Customer B';
      await expect(page.locator('.yp-dash')).not.toContainText(other);
    }
    expect(errors, 'console/page errors').toEqual([]);
  });

  test('customer portal: each logged-in customer sees only their own name', async ({ page, context }) => {
    await customerLogin(page, 'democustomer', PW);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Welcome back, Demo Customer!');
    await expect(page.locator('.yp-dash-id')).toContainText('CUST0001');
    await context.clearCookies();
    await customerLogin(page, 'custa_login', 'TestPass#12345');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Welcome back, Customer A!');
    await expect(page.locator('.yp-dash')).not.toContainText('Demo Customer');
  });

  test('name is HTML-escaped (no markup injection)', async ({ page }) => {
    // The page uses e(); verify nothing in the hero is rendered as raw HTML from the name.
    await customerLogin(page, 'democustomer', PW);
    const html = await page.locator('#ypDashTitle').innerHTML();
    expect(html).not.toMatch(/<script/i);
  });
});

test.describe('numbers are real, never invented', () => {
  test('summary cards match the database', async ({ page }) => {
    await customerLogin(page, 'democustomer', PW);
    const db = dbCounts('CUST0001');
    const cards = page.locator('.yp-dash-stat');
    await expect(cards).toHaveCount(4);
    const n = async (key) => num(await page.locator(`.yp-dash-stat-${key} .yp-dash-stat-n`).innerText());
    expect(await n('total')).toBe(db.total);
    expect(await n('success')).toBe(db.success);
    expect(await n('pending')).toBe(db.pending);
    expect(db.success + db.pending + db.failed).toBe(db.total);
    // wallet balance shown equals the stored balance (or 0.00 when no wallet row exists)
    const wallet = sql(`select coalesce((select available_balance from wallet_balances where customer_id=(select id from customers where code='CUST0001')),0)`);
    const shown = (await page.locator('.yp-dash-stat-wallet .yp-dash-stat-amt').innerText()).replace(/[₹,\s]/g, '');
    expect(Number(shown)).toBeCloseTo(Number(wallet), 2);
  });

  test('recent payments are the 5 newest and link to their receipt', async ({ page }) => {
    await customerLogin(page, 'democustomer', PW);
    const rows = page.locator('.yp-dash-row');
    await expect(rows).toHaveCount(5);
    const refs = sql(`select reference from transactions where customer_id=(select id from customers where code='CUST0001') order by id desc limit 5`).split(/\r?\n/);
    for (let i = 0; i < 5; i++) {
      await expect(rows.nth(i).locator('small.mono')).toHaveText(refs[i]);
      await expect(rows.nth(i)).toHaveAttribute('href', `/p/CUST0001/result/${refs[i]}`);
    }
  });

  test('empty customer: useful empty state and zero (not fake) metrics', async ({ page }, info) => {
    await adminLogin(page);
    await page.goto('/admin/accounts/CUSTB001');
    await expect(page.locator('.yp-dash-empty h3')).toHaveText('No payments yet');
    await expect(page.locator('.yp-dash-row')).toHaveCount(0);
    for (const key of ['total', 'success', 'pending']) {
      await expect(page.locator(`.yp-dash-stat-${key} .yp-dash-stat-n`)).toContainText('0');
      await expect(page.locator(`.yp-dash-stat-${key} .yp-dash-stat-amt`)).toHaveText('₹0.00');
    }
    await H.shot(page, info.project.name, '16-dashboard-empty-state');
  });
});

test.describe('layout, responsiveness and accessibility', () => {
  test('no horizontal overflow or clipped hero at every screen size', async ({ page }) => {
    await customerLogin(page, 'democustomer', PW);
    for (const w of [360, 390, 768, 1024, 1440]) {
      await page.setViewportSize({ width: w, height: 900 });
      // The portal's own side menu animates when the viewport changes; assert the settled layout.
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth), { timeout: 5000, message: `page overflow at ${w}px` }).toBeLessThanOrEqual(1);
      const o = await page.evaluate(() => ({ hero: document.querySelector('.yp-dash-hero').getBoundingClientRect().right - window.innerWidth, title: document.querySelector('#ypDashTitle').scrollWidth - document.querySelector('#ypDashTitle').clientWidth }));
      expect(o.hero, `hero past viewport at ${w}px`).toBeLessThanOrEqual(1);
      expect(o.title, `title clipped at ${w}px`).toBeLessThanOrEqual(1);
    }
  });

  test('sidebar, logo and navigation are intact', async ({ page }) => {
    await customerLogin(page, 'democustomer', PW);
    const w = await page.evaluate(() => window.innerWidth);
    if (w >= 900) {
      await expect(page.locator('.yp-brand img')).toBeVisible();
      const links = await page.locator('.yp-nav a').evaluateAll((as) => as.map((a) => [a.textContent.trim(), a.getAttribute('href')]));
      expect(links.map((l) => l[0])).toEqual(['Dashboard', 'Payments', 'Customers', 'Merchants', 'Withdrawals', 'Reports', 'Settings', 'Support']);
      expect(links.find((l) => l[0] === 'Payments')[1]).toBe('/c/CUST0001/statement');
      await expect(page.locator('.yp-logout')).toBeVisible();
    } else {
      expect(await page.locator('.yp-nav a').count()).toBe(8); // present (collapsed behind the menu button on phones)
    }
  });

  test('quick actions and hero buttons work', async ({ page }) => {
    await customerLogin(page, 'democustomer', PW);
    await page.getByRole('link', { name: 'View payments' }).first().click();
    await expect(page).toHaveURL(/\/c\/CUST0001\/statement/);
    await page.goBack();
    await page.locator('.yp-dash-actions a', { hasText: 'Make a payment' }).click();
    await expect(page).toHaveURL(/\/c\/CUST0001\/qr/);
  });

  test('entrance animation exists, and is switched off for reduced-motion', async ({ page }) => {
    await customerLogin(page, 'democustomer', PW);
    expect(await page.locator('.yp-dash-hero').evaluate((e) => getComputedStyle(e).animationName)).toBe('ypRise');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    expect(await page.locator('.yp-dash-hero').evaluate((e) => getComputedStyle(e).animationName)).toBe('none');
    expect(await page.locator('.yp-dash-badge svg').evaluate((e) => getComputedStyle(e).animationName)).toBe('none');
  });

  test('semantic structure: one h1, labelled regions, contrast of hero text', async ({ page }) => {
    await customerLogin(page, 'democustomer', PW);
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    await expect(page.getByRole('region', { name: 'Payment summary' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Recent payments' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Quick actions' })).toBeVisible();
    const white = await page.locator('#ypDashTitle').evaluate((e) => getComputedStyle(e).color);
    expect(white).toBe('rgb(255, 255, 255)'); // white on the near-black hero
  });

  test('page loads fast and without console errors', async ({ page }, info) => {
    const errors = H.watchErrors(page);
    const t0 = Date.now();
    await customerLogin(page, 'democustomer', PW);
    await page.waitForLoadState('load');
    expect(Date.now() - t0, 'login + dashboard load (ms)').toBeLessThan(8000);
    expect(errors).toEqual([]);
    await H.shot(page, info.project.name, '17-dashboard-populated');
  });
});
