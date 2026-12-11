// Whole-site responsive regression tests. LOCAL TEST SERVER ONLY.
// html/body use overflow-x:clip, which HIDES anything wider than the screen, so these tests look for
// text/controls that are cut off (not just a scrollbar). Runs once (it sets its own viewports).
const { test, expect } = require('@playwright/test');
const H = require('./helpers');
const { PW, VIEWPORTS, GROUPS, login, MEASURE } = require('./responsive-lib');

test.beforeEach(({}, info) => {
  H.assertLocal(info.project.use.baseURL || 'http://localhost:8080');
  test.skip(info.project.name !== 'desktop', 'sets its own viewports; run once');
});
test.setTimeout(240000);

const ctxOpts = (vp) => ({ viewport: { width: vp.width, height: vp.height }, isMobile: vp.mobile, hasTouch: vp.mobile });

test.describe('every page fits every screen size', () => {
  for (const vp of VIEWPORTS) {
    for (const [group, loginKind, urls] of GROUPS) {
      test(`${group} pages @ ${vp.name}: nothing cut off, viewport tag present, no error pages`, async ({ browser }) => {
        const ctx = await browser.newContext({ baseURL: 'http://localhost:8080', ...ctxOpts(vp) });
        const page = await ctx.newPage();
        const errors = H.watchErrors(page);
        if (loginKind) await login(page, loginKind);
        const problems = [];
        for (const url of urls) {
          const resp = await page.goto(url, { waitUntil: 'load' });
          await page.waitForTimeout(350);
          const m = await page.evaluate(MEASURE);
          if (resp.status() >= 500) problems.push(`${url}: HTTP ${resp.status()}`);
          if (!m.hasViewport) problems.push(`${url}: missing <meta viewport>`);
          if (m.errorPage) problems.push(`${url}: shows a PHP error`);
          if (m.over > 1) problems.push(`${url}: page scrolls sideways by ${m.over}px`);
          if (m.cut > 0) problems.push(`${url}: ${m.cut} items cut off, e.g. ${m.leaks.map((l) => `${l.sel} (right edge ${l.right}px > ${m.vw}px)`).join('; ')}`);
        }
        await ctx.close();
        expect(problems, problems.join('\n')).toEqual([]);
        expect(errors.filter((e) => !/favicon|Failed to load resource/i.test(e)), 'console errors').toEqual([]);
      });
    }
  }
});

test.describe('navigation works on small screens', () => {
  test('customer portal: Menu button opens the drawer and links work (phone)', async ({ browser }) => {
    const ctx = await browser.newContext({ baseURL: 'http://localhost:8080', ...ctxOpts(VIEWPORTS[0]) });
    const page = await ctx.newPage();
    await login(page, 'customer');
    const btn = page.locator('.yp-menu-btn');
    await expect(btn).toBeVisible();
    expect((await btn.boundingBox()).height).toBeGreaterThanOrEqual(40);   // comfortable tap target
    await expect(page.locator('.yp-side')).not.toBeInViewport();           // drawer starts closed
    await btn.tap();
    await expect(page.locator('.yp-app')).toHaveClass(/yp-nav-open/);
    await expect(btn).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('.yp-side')).toBeInViewport();
    const labels = await page.locator('.yp-nav a:visible').allInnerTexts();
    expect(labels.map((t) => t.trim())).toEqual(['Dashboard', 'Payments', 'Customers', 'Merchants', 'Withdrawals', 'Reports', 'Settings', 'Support']);
    await page.locator('.yp-nav a', { hasText: 'Payments' }).tap();
    await expect(page).toHaveURL(/\/c\/CUST0001\/statement/);
    await expect(page.locator('.yp-app')).not.toHaveClass(/yp-nav-open/);  // drawer closes after choosing a page
    await ctx.close();
  });

  test('customer portal: backdrop closes the drawer; button hidden on wide screens', async ({ browser }) => {
    const ctx = await browser.newContext({ baseURL: 'http://localhost:8080', ...ctxOpts({ width: 820, height: 1100, mobile: false }) });
    const page = await ctx.newPage();
    await login(page, 'customer');
    await expect(page.locator('.yp-menu-btn')).toBeVisible();              // tablets also get the menu
    await page.locator('.yp-menu-btn').click();
    await expect(page.locator('.yp-app')).toHaveClass(/yp-nav-open/);
    await page.locator('.yp-nav-backdrop').click({ position: { x: 700, y: 400 } });
    await expect(page.locator('.yp-app')).not.toHaveClass(/yp-nav-open/);
    await page.setViewportSize({ width: 1280, height: 800 });
    await expect(page.locator('.yp-menu-btn')).toBeHidden();
    await expect(page.locator('.yp-side')).toBeInViewport();                // sidebar always visible on laptops
    await ctx.close();
  });

  test('admin and super-admin: Menu button toggles the navigation on phones', async ({ browser }) => {
    for (const [kind, nav] of [['admin', '#adminNav'], ['super', '#saNav']]) {
      const ctx = await browser.newContext({ baseURL: 'http://localhost:8080', ...ctxOpts(VIEWPORTS[0]) });
      const page = await ctx.newPage();
      await login(page, kind);
      await page.goto(kind === 'admin' ? '/admin' : '/super-admin');
      const btn = page.locator(kind === 'admin' ? '.nav-menu-btn' : '.sa-menu-btn');
      await expect(btn).toBeVisible();
      await expect(page.locator(nav)).toBeHidden();
      await btn.tap();
      await expect(page.locator(nav)).toBeVisible();
      await ctx.close();
    }
  });
});

test.describe('controls are usable on a phone', () => {
  test('statement date fields are normal height (not 140px tall)', async ({ browser }) => {
    const ctx = await browser.newContext({ baseURL: 'http://localhost:8080', ...ctxOpts(VIEWPORTS[0]) });
    const page = await ctx.newPage();
    await login(page, 'customer');
    await page.goto('/c/CUST0001/statement');
    for (const input of await page.locator('.yp-range input[type=date]').all()) {
      const box = await input.boundingBox();
      expect(box.height).toBeGreaterThanOrEqual(40);
      expect(box.height).toBeLessThanOrEqual(64);
      expect(box.width).toBeLessThanOrEqual(360);
    }
    await ctx.close();
  });

  test('support-ticket form fits and fields are full width (phone)', async ({ browser }) => {
    const ctx = await browser.newContext({ baseURL: 'http://localhost:8080', ...ctxOpts(VIEWPORTS[0]) });
    const page = await ctx.newPage();
    await login(page, 'customer');
    await page.goto('/c/CUST0001/tickets');
    for (const f of await page.locator('.yp-ticket-form input:not([type=file]):not([type=hidden]), .yp-ticket-form select, .yp-ticket-form textarea').all()) {
      const b = await f.boundingBox();
      expect(b.x).toBeGreaterThanOrEqual(0);
      expect(b.x + b.width).toBeLessThanOrEqual(360);
    }
    await ctx.close();
  });

  test('long UPI IDs and URLs wrap inside their card (admin dashboard, phone)', async ({ browser }) => {
    const ctx = await browser.newContext({ baseURL: 'http://localhost:8080', ...ctxOpts(VIEWPORTS[0]) });
    const page = await ctx.newPage();
    await login(page, 'admin');
    await page.goto('/admin/payment-gateway');
    for (const el of await page.locator('.mono').all()) {
      const b = await el.boundingBox();
      if (b) expect(b.x + b.width).toBeLessThanOrEqual(361);
    }
    await ctx.close();
  });
});
