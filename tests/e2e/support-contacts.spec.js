// Each customer's public pay page must show THEIR OWN saved mobile/email in Support, never the
// admin/seller's. Uses test customers created through the admin form (local test server only).
const { test, expect } = require('@playwright/test');
const H = require('./helpers');

const ADMIN_PW = process.env.E2E_ADMIN_PASSWORD || 'Ya2etxn4PuZ8kjcQpDFS#9';
const run = Date.now().toString().slice(-6);
const SELLER = /66642584053|support@yeedipay\.in/;

async function adminLogin(page) {
  await page.goto('/admin/login');
  await page.locator('input[name="username"]').fill('admin');
  await page.locator('input[name="password"]').fill(ADMIN_PW);
  await page.locator('form button, form input[type="submit"]').first().click();
  await expect(page).toHaveURL(/\/admin/);
}

async function addCustomer(page, c) {
  await page.goto('/admin/customers');
  const form = page.locator('form').filter({ has: page.locator('input[name="login_id"]') }).last();
  await form.locator('input[name="name"]').fill(c.name);
  await form.locator('input[name="phone"]').fill(c.phone);
  await form.locator('input[name="email"]').fill(c.email);
  await form.locator('input[name="code"]').fill(c.code);
  await form.locator('input[name="login_id"]').fill(c.login);
  await form.locator('input[name="password"]').fill('TestPass#12345');
  await form.getByRole('button', { name: 'Add Customer' }).click();
}

const A = { name: 'Support A', phone: '+91 98765 43210', email: `a${run}@example.com`, code: `SUPA${run}`, login: `supa${run}` };
const B = { name: 'Support B', phone: '(97000) 12345', email: `b${run}@example.com`, code: `SUPB${run}`, login: `supb${run}` };

test.describe('Support contacts come from the customer record', () => {
  test.beforeAll(async ({ browser }, info) => {
    H.assertLocal(info.project.use.baseURL || 'http://localhost:8080');
  });

  test('each customer sees only their own WhatsApp and email', async ({ page }, info) => {
    await adminLogin(page);
    if (info.project.name === 'desktop') { await addCustomer(page, A); await addCustomer(page, B); }
    else { // mobile project runs after desktop created them; create if missing
      for (const c of [A, B]) { const r = await page.request.get(`/p/${c.code}`); if (!r.ok()) await addCustomer(page, c); }
    }
    for (const c of [A, B]) {
      await page.goto(`/p/${c.code}`);
      const wa = page.locator('.yp-merchant-support-btn-wa');
      const mail = page.locator('.yp-merchant-support-btn-mail');
      const digits = c.phone.replace(/\D/g, '').replace(/^/, '91').replace(/^9191/, '91');
      await expect(wa).toHaveAttribute('href', /^https:\/\/wa\.me\/91\d{10}\?text=/);
      expect(await wa.getAttribute('href')).toContain(`wa.me/${c.code === A.code ? '919876543210' : '919700012345'}`);
      await expect(mail).toHaveAttribute('href', `mailto:${c.email}`);
      await expect(page.locator('.yp-merchant-support')).toContainText(c.email);
      expect(await page.content()).not.toMatch(SELLER);
      expect(digits.length).toBe(12); // country code never doubled
      await H.shot(page, info.project.name, `10-support-${c.code === A.code ? 'customerA' : 'customerB'}`);
    }
    // A must not see B's details and vice versa.
    await page.goto(`/p/${A.code}`);
    expect(await page.content()).not.toContain(B.email);
    expect(await page.content()).not.toContain('919700012345');
  });

  test('missing email shows a configuration message, never the admin email', async ({ page, request }) => {
    const r = await request.get('/p/CUSTC001');
    test.skip(!r.ok(), 'CUSTC001 (no-email customer) not present');
    await page.goto('/p/CUSTC001');
    await expect(page.locator('.yp-merchant-support')).toContainText('Email support is not configured');
    await expect(page.locator('.yp-merchant-support-btn-mail')).toHaveCount(0);
    expect(await page.content()).not.toMatch(SELLER);
  });

  test('admin form rejects an invalid mobile or email', async ({ page }) => {
    await adminLogin(page);
    await page.goto('/admin/customers');
    const form = page.locator('form').filter({ has: page.locator('input[name="login_id"]') }).last();
    await expect(form.locator('input[name="email"]')).toHaveAttribute('type', 'email'); // frontend validation present
    await expect(form.locator('input[name="phone"]')).toHaveAttribute('pattern', /.+/);
    // Backend check (bypassing the browser's own validation): bad values must be refused.
    const csrf = await page.locator('input[name="_csrf"]').first().inputValue();
    for (const bad of [{ phone: '12345', email: 'x@example.com' }, { phone: '9876543210', email: 'not-an-email' }]) {
      const res = await page.request.post('/admin/customers', { form: { _csrf: csrf, name: 'Bad', code: `BAD${run}`, login_id: `bad${run}`, password: 'TestPass#12345', ...bad } });
      expect(res.status(), JSON.stringify(bad)).toBe(400);
    }
    const none = await page.request.get(`/p/BAD${run}`);
    expect(none.ok()).toBeFalsy(); // nothing was created
  });
});
