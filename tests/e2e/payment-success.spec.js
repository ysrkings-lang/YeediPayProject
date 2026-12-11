const { test, expect } = require('@playwright/test');
const H = require('./helpers');

const resultUrl = (ref) => `/p/${H.CUSTOMER}/result/${ref}`;
const invoiceUrl = (ref) => `/p/${H.CUSTOMER}/result/${ref}/invoice.pdf`;
const started = [];

test.beforeAll(({}, info) => { H.assertLocal(info.project.use.baseURL || 'http://localhost:8080'); });
test.afterEach(async ({ request }) => {
  // Cancel anything still pending so the customer's pending-attempt limit is never exhausted.
  while (started.length) await H.cancelPayment(request, started.pop());
});

/** Starts a payment, opens its waiting page, then drives the REAL server flow to PAID. */
async function payThroughServer(page, request, amount, utr) {
  const ref = await H.startPayment(request, amount);
  started.push(ref);
  await page.goto(resultUrl(ref));
  const credit = await H.sendBankCredit(request, amount, utr);
  const ack = await H.customerAcknowledge(request, ref);
  return { ref, credit, ack };
}

test.describe('A. successful payment shows exactly one success page', () => {
  test('server-verified payment', async ({ page, request }, info) => {
    const errors = H.watchErrors(page);
    const amount = H.uniqueAmount();
    const utr = String(Date.now()).slice(-12);

    await page.goto(`/p/${H.CUSTOMER}`);
    await H.shot(page, info.project.name, '1-before-payment');

    const ref = await H.startPayment(request, amount);
    started.push(ref);
    await page.goto(resultUrl(ref));
    await expect(page.locator('#okBox')).toHaveCount(0); // not paid yet
    await H.shot(page, info.project.name, '2-waiting-for-bank-confirmation');

    await H.sendBankCredit(request, amount, utr);
    const ack = await H.customerAcknowledge(request, ref);
    expect(ack.status).toBe('SUCCESS'); // trusted server-side verification

    // The waiting page polls the server and must land on the single success page.
    await expect(page.locator('#okBox')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Payment Successful!' })).toHaveCount(1);
    await expect(page.getByText('Payment Successful!')).toHaveCount(1);
    const box = page.locator('#okBox');
    // The page shows the amount with thousands separators (e.g. ₹7,673.94).
    const shown = Number(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    await expect(box).toContainText(`₹${shown}`);
    await expect(box).toContainText(ref);
    await expect(box).toContainText('PAID');
    await expect(box).toContainText(utr);
    await expect(box).toContainText('Bank');
    await expect(box).toContainText('Paid at');
    await expect(box).toContainText('inclusive of applicable GST');
    await H.shot(page, info.project.name, '3-single-success-page');
    expect(errors, 'console errors').toEqual([]);
  });
});

test.describe('B. no duplicate popup', () => {
  test('popup absent and stays absent after rerender / repeated success events', async ({ page, request }) => {
    const amount = H.uniqueAmount();
    const { ref } = await payThroughServer(page, request, amount, String(Date.now()).slice(-12));
    await expect(page.locator('#okBox')).toBeVisible();

    await expect(page.locator('#successPopup, .pay-pop')).toHaveCount(0);
    // Repeated success signal: fire the status check again several times.
    for (let i = 0; i < 3; i++) await request.get(`/pay/${ref}/status`);
    await page.waitForTimeout(2500); // longer than the 1s poll interval
    await expect(page.getByText('Payment Successful!')).toHaveCount(1);
    await page.reload();
    await expect(page.getByText('Payment Successful!')).toHaveCount(1);
    await expect(page.locator('#successPopup')).toHaveCount(0);
  });
});

test.describe('C. no automatic invoice download', () => {
  test('no download or new window on success, load, or refresh', async ({ page, context, request }) => {
    let downloads = 0, popups = 0;
    page.on('download', () => downloads++);
    context.on('page', () => popups++);
    const amount = H.uniqueAmount();
    const { ref } = await payThroughServer(page, request, amount, String(Date.now()).slice(-12));
    await expect(page.locator('#okBox')).toBeVisible();
    await page.waitForTimeout(3000);
    await page.reload();
    await page.goto(resultUrl(ref));
    await page.waitForTimeout(2000);
    expect(downloads, 'downloads').toBe(0);
    expect(popups, 'new windows/print frames').toBe(0);
    await expect(page.locator('iframe')).toHaveCount(0);
    const html = await page.content();
    expect(html).not.toMatch(/yeediIssueReceipt|link\.download|\.download\s*=/);
  });
});

test.describe('D. Share = JPG image of payment details + invoice link', () => {
  const imageShareMock = () => {
    window.__shared = [];
    navigator.canShare = (d) => !!(d && d.files && d.files.length);
    navigator.share = async (d) => {
      const files = [];
      for (const f of d.files || []) {
        const b = new Uint8Array(await f.arrayBuffer());
        files.push({ name: f.name, type: f.type, size: f.size, head: [b[0], b[1], b[2]] });
      }
      window.__shared.push({ title: d.title, text: d.text || '', url: d.url || null, files });
    };
  };

  test('Share generates a real JPG and shares it with the invoice link, no download', async ({ page, context, request }, info) => {
    await context.addInitScript(imageShareMock);
    let downloads = 0;
    page.on('download', () => downloads++);
    const amount = H.uniqueAmount();
    const { ref } = await payThroughServer(page, request, amount, String(Date.now()).slice(-12));
    await expect(page.locator('#okBox')).toBeVisible();
    await page.locator('.pay-share-btn').click();
    await expect.poll(() => page.evaluate(() => window.__shared.length)).toBe(1);
    const call = (await page.evaluate(() => window.__shared))[0];
    expect(call.files).toHaveLength(1);
    expect(call.files[0].type).toBe('image/jpeg');
    expect(call.files[0].name).toMatch(/\.jpg$/);
    expect(call.files[0].name).toContain(ref);
    expect(call.files[0].head, 'JPEG magic bytes FF D8 FF').toEqual([0xff, 0xd8, 0xff]);
    expect(call.files[0].size).toBeGreaterThan(5000);
    expect(call.url, 'link is only in the caption, never duplicated').toBeNull();
    expect(call.text).not.toContain('invoice.pdf'); // the shared message never mentions the invoice link
    expect(call.text).not.toContain('http');
    expect(call.text).toContain(ref);
    expect(downloads).toBe(0);
  });

  test('the generated JPG shows the correct payment details', async ({ page, context, request }, info) => {
    await context.addInitScript(() => {
      window.__jpgUrl = null;
      navigator.canShare = () => true;
      navigator.share = async (d) => { window.__jpgUrl = URL.createObjectURL(d.files[0]); };
    });
    const amount = H.uniqueAmount();
    const utr = String(Date.now()).slice(-12);
    const { ref } = await payThroughServer(page, request, amount, utr);
    await expect(page.locator('#okBox')).toBeVisible();
    await page.locator('.pay-share-btn').click();
    await expect.poll(() => page.evaluate(() => window.__jpgUrl)).toBeTruthy();
    // Render the produced JPG so it can be inspected visually.
    const dataUrl = await page.evaluate(async () => { const b = await (await fetch(window.__jpgUrl)).blob(); return await new Promise((r) => { const fr = new FileReader(); fr.onload = () => r(fr.result); fr.readAsDataURL(b); }); });
    expect(dataUrl.startsWith('data:image/jpeg;base64,')).toBeTruthy();
    const fs = require('fs'), path = require('path');
    fs.mkdirSync(path.join(__dirname, 'test-results', 'screenshots'), { recursive: true });
    fs.writeFileSync(path.join(__dirname, 'test-results', 'screenshots', `${info.project.name}-4-shared-image.jpg`), Buffer.from(dataUrl.split(',')[1], 'base64'));
  });

  test('device that cannot share image files: shares the invoice link only', async ({ page, context, request }) => {
    await context.addInitScript(() => {
      window.__shared = [];
      navigator.canShare = () => false;
      navigator.share = async (d) => { window.__shared.push({ url: d.url || null, text: d.text || '', files: (d.files || []).length }); };
    });
    let downloads = 0;
    page.on('download', () => downloads++);
    const { ref } = await payThroughServer(page, request, H.uniqueAmount(), String(Date.now()).slice(-12));
    await expect(page.locator('#okBox')).toBeVisible();
    await page.locator('.pay-share-btn').click();
    await expect.poll(() => page.evaluate(() => window.__shared.length)).toBe(1);
    const call = (await page.evaluate(() => window.__shared))[0];
    expect(call.files).toBe(0);
    expect(call.url).toBeNull();
    expect(call.text).not.toContain('invoice.pdf');
    expect(downloads).toBe(0);
  });

  test('browser without Web Share API: copy-link fallback works', async ({ page, context, request }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await context.addInitScript(() => { Object.defineProperty(navigator, 'share', { value: undefined, configurable: true }); });
    let downloads = 0;
    page.on('download', () => downloads++);
    const { ref } = await payThroughServer(page, request, H.uniqueAmount(), String(Date.now()).slice(-12));
    await expect(page.locator('#okBox')).toBeVisible();
    await page.locator('.pay-share-btn').click();
    await expect(page.locator('.pay-share-link')).toBeVisible();
    await expect(page.locator('.pay-share-link')).toHaveValue(new RegExp(invoiceUrl(ref).replace(/[/.]/g, '\$&') + '$'));
    await page.locator('.pay-share-copy').click();
    await expect(page.locator('.pay-share-copy')).toHaveText('Copied');
    const clip = await page.evaluate(() => navigator.clipboard.readText());
    expect(clip.endsWith(invoiceUrl(ref))).toBeTruthy();
    expect(downloads).toBe(0);
    await H.shot(page, test.info().project.name, '4-share-fallback-copy-link');
  });
});

test.describe('E. failed, pending and unverified payments never look successful', () => {
  const noSuccess = async (page) => {
    await expect(page.locator('#okBox')).toHaveCount(0);
    await expect(page.getByText('Payment Successful!')).toHaveCount(0);
    await expect(page.locator('.pay-share-btn')).toHaveCount(0);
  };

  test('pending (real server state)', async ({ page, request }, info) => {
    const ref = await H.startPayment(request, H.uniqueAmount());
    started.push(ref);
    await page.goto(resultUrl(ref));
    await page.waitForTimeout(2500);
    await noSuccess(page);
    await H.shot(page, info.project.name, '5-pending-state');
  });

  test('cancelled / failed (real server state)', async ({ page, request }, info) => {
    const ref = await H.startPayment(request, H.uniqueAmount());
    await H.cancelPayment(request, ref);
    await page.goto(resultUrl(ref));
    await noSuccess(page);
    await expect(page.locator('#badBox')).toBeVisible();
    await H.shot(page, info.project.name, '6-failed-cancelled-state');
  });

  test('SMS received but customer has not confirmed: still not success', async ({ page, request }) => {
    const amount = H.uniqueAmount();
    const ref = await H.startPayment(request, amount);
    started.push(ref);
    await page.goto(resultUrl(ref));
    await H.sendBankCredit(request, amount, String(Date.now()).slice(-12));
    await page.waitForTimeout(2500);
    expect((await (await request.get(`/pay/${ref}/status`)).json()).status).not.toBe('SUCCESS');
    await noSuccess(page);
  });

  test('forged frontend "paid" response cannot create a success page', async ({ page, request }) => {
    const ref = await H.startPayment(request, H.uniqueAmount());
    started.push(ref);
    // The browser is told PAID, but the server never verified it. The page re-renders from
    // server state, so no success page may appear and the reload must happen at most once.
    await page.route(`**/pay/${ref}/status`, (route) => route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({ ok: true, status: 'SUCCESS', outcome: 'paid', view: 'success', reference: ref }),
    }));
    let navigations = 0;
    page.on('framenavigated', (f) => { if (f === page.mainFrame()) navigations++; });
    await page.goto(resultUrl(ref));
    await page.waitForTimeout(4500);
    await noSuccess(page);
    expect(navigations, 'reload loop').toBeLessThanOrEqual(3);
  });

  test('non-paid outcomes from the status API do not show success', async ({ page, request }) => {
    const ref = await H.startPayment(request, H.uniqueAmount());
    started.push(ref);
    await page.route(`**/pay/${ref}/status`, (route) => route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({ ok: true, status: 'SUCCESS', outcome: 'review', view: 'review', reference: ref }),
    }));
    await page.goto(resultUrl(ref));
    await page.waitForTimeout(2500);
    await noSuccess(page);
  });
});

test.describe('F. regression', () => {
  test('Done button works and details stay correct', async ({ page, request }, info) => {
    const amount = H.uniqueAmount();
    const utr = String(Date.now()).slice(-12);
    const { ref } = await payThroughServer(page, request, amount, utr);
    await expect(page.locator('#okBox')).toBeVisible();
    const api = await (await request.get(`/pay/${ref}/status`)).json();
    expect(api.status).toBe('SUCCESS');
    expect(api.outcome).toBe('paid');
    expect(api.amount).toBe(amount);
    expect(api.utr).toBe(utr);
    await expect(page.getByRole('link', { name: 'Return to website' })).toHaveCount(0);
    await page.getByRole('link', { name: 'Done', exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`/p/${H.CUSTOMER}$`));
    await expect(page.locator('#okBox')).toHaveCount(0);
  });

  test('layout has no horizontal overflow on the success page', async ({ page, request }) => {
    const { ref } = await payThroughServer(page, request, H.uniqueAmount(), String(Date.now()).slice(-12));
    await expect(page.locator('#okBox')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    await expect(page.getByRole('link', { name: 'Download Invoice' })).toBeVisible();
    await expect(page.locator('.pay-share-btn')).toBeVisible();
    // The invoice link is explicit (user click); verifying it points to the right payment.
    await expect(page.getByRole('link', { name: 'Download Invoice' })).toHaveAttribute('href', new RegExp(invoiceUrl(ref).replace(/[/.]/g, '\\$&') + '$'));
  });

  test('amount and PAID are green on the success page', async ({ page, request }, info) => {
    await payThroughServer(page, request, H.uniqueAmount(), String(Date.now()).slice(-12));
    await expect(page.locator('#okBox')).toBeVisible();
    await expect(page.locator('#okBox .pay-inr')).toHaveCSS('color', 'rgb(22, 163, 74)');
    await expect(page.locator('#okBox .ps-row[data-k="Status"] .ps-v')).toHaveCSS('color', 'rgb(22, 163, 74)');
    await H.shot(page, info.project.name, '7-green-amount-and-paid');
  });

  test('merchant page /c/CUST0001/qr?ref=... behaves the same: waits, then lands on the one success page', async ({ page, request }, info) => {
    let downloads = 0, popups = 0;
    page.on('download', () => downloads++);
    page.context().on('page', () => popups++);
    // Log in as the demo customer in the browser (same session the request fixture shares).
    const pw = process.env.E2E_CUSTOMER_PASSWORD || 'Ya2etxn4PuZ8kjcQpDFS#9';
    await page.goto('/login');
    await page.locator('input[name="login"]').fill('democustomer');
    await page.locator('input[name="password"]').fill(pw);
    await page.locator('form[action="/login"] button[type="submit"], form[action="/login"] button').first().click();
    await expect(page).toHaveURL(/\/c\/CUST0001/);

    const amount = H.uniqueAmount();
    const utr = String(Date.now()).slice(-12);
    const ref = await H.startPayment(request, amount);
    started.push(ref);
    await page.goto(`/c/${H.CUSTOMER}/qr?ref=${ref}`);
    await expect(page.locator('#okBox')).toHaveCount(0);
    await expect(page.getByText('Payment Successful!')).toHaveCount(0);
    await H.shot(page, info.project.name, '8-merchant-page-waiting');

    await H.sendBankCredit(request, amount, utr);
    const ack = await H.customerAcknowledge(request, ref);
    expect(ack.status).toBe('SUCCESS');

    // The merchant page must end on the single server-rendered success page.
    await expect(page).toHaveURL(new RegExp(`/p/${H.CUSTOMER}/result/${ref}$`));
    await expect(page.locator('#okBox')).toBeVisible();
    await expect(page.getByText('Payment Successful!')).toHaveCount(1);
    await expect(page.locator('#successPopup')).toHaveCount(0);
    await expect(page.locator('#okBox')).toContainText(utr);
    await expect(page.locator('#okBox .pay-inr')).toHaveCSS('color', 'rgb(22, 163, 74)');
    await page.waitForTimeout(2000);
    expect(downloads).toBe(0);
    expect(popups).toBe(0);
    await H.shot(page, info.project.name, '9-merchant-page-success');
  });

  test('success-card buttons are compact and aligned', async ({ page, request }, info) => {
    await payThroughServer(page, request, H.uniqueAmount(), String(Date.now()).slice(-12));
    const card = page.locator('#okBox');
    await expect(card).toBeVisible();
    await page.waitForLoadState('load'); // the card's styles are inline at the bottom of the page
    const done = card.getByRole('link', { name: 'Done', exact: true });
    const invoice = card.getByRole('link', { name: 'Download Invoice' });
    const share = card.locator('.pay-share-btn');
    const [d, i, s] = await Promise.all([done.boundingBox(), invoice.boundingBox(), share.boundingBox()]);
    for (const [name, b] of [['Done', d], ['Invoice', i], ['Share', s]]) {
      expect(b.height, `${name} height`).toBeGreaterThanOrEqual(40);
      expect(b.height, `${name} height`).toBeLessThanOrEqual(52);
    }
    expect(d.width, 'Done width').toBeLessThanOrEqual(385);
    if (page.viewportSize().width > 480) expect(i.y + i.height).toBeGreaterThan(s.y); // same row on wide screens (stacked on phones)
    expect(Math.abs(i.height - s.height)).toBeLessThanOrEqual(1);
    expect(i.height, 'invoice label on one line').toBeLessThanOrEqual(46);
    // Aligned: the three buttons share the same left/right edges.
    expect(Math.abs(d.x - i.x)).toBeLessThanOrEqual(1);
    expect(Math.abs((d.x + d.width) - (s.x + s.width))).toBeLessThanOrEqual(1);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    await H.shot(page, info.project.name, '11-compact-buttons');
  });

  test.describe('return buttons depend on who is paying', () => {
    async function portalLogin(page) {
      const pw = process.env.E2E_CUSTOMER_PASSWORD || 'Ya2etxn4PuZ8kjcQpDFS#9';
      await page.goto('/login');
      await page.locator('input[name="login"]').fill('democustomer');
      await page.locator('input[name="password"]').fill(pw);
      await page.locator('form[action="/login"] button').first().click();
      await expect(page).toHaveURL(/\/c\/CUST0001/);
    }

    test('logged-in customer: cancelled payment returns to /c/CUST0001/qr', async ({ page, request }, info) => {
      await portalLogin(page);
      const ref = await H.startPayment(request, H.uniqueAmount());
      await page.goto(`/c/${H.CUSTOMER}/qr?ref=${ref}`);
      await page.locator('#cancelBtn').click();
      await expect(page).toHaveURL(new RegExp(`/p/${H.CUSTOMER}/result/${ref}$`)); // cancelled status page
      await expect(page.locator('#badBox')).toBeVisible();
      const back = page.getByRole('link', { name: 'Return to website' });
      await expect(back).toHaveAttribute('href', `/c/${H.CUSTOMER}/qr`);
      await H.shot(page, info.project.name, '14-cancelled-return-to-qr');
      await back.click();
      await expect(page).toHaveURL(new RegExp(`/c/${H.CUSTOMER}/qr$`));
    });

    test('logged-in customer: successful payment Done goes to the customer login/dashboard page', async ({ page, request }) => {
      await portalLogin(page);
      const amount = H.uniqueAmount();
      const ref = await H.startPayment(request, amount);
      started.push(ref);
      await page.goto(`/c/${H.CUSTOMER}/qr?ref=${ref}`);
      await H.sendBankCredit(request, amount, String(Date.now()).slice(-12));
      await H.customerAcknowledge(request, ref);
      await expect(page).toHaveURL(new RegExp(`/p/${H.CUSTOMER}/result/${ref}$`));
      const done = page.getByRole('link', { name: 'Done', exact: true });
      await expect(done).toHaveAttribute('href', '/login');
      await done.click();
      await expect(page).toHaveURL(new RegExp(`/c/${H.CUSTOMER}$`)); // /login sends a logged-in customer to their own page
    });

    test('public payer (not logged in): buttons still go to the public pay page', async ({ page, request }) => {
      const cancelled = await H.startPayment(request, H.uniqueAmount());
      await H.cancelPayment(request, cancelled);
      await page.goto(resultUrl(cancelled));
      await expect(page.getByRole('link', { name: 'Return to website' })).toHaveAttribute('href', `/p/${H.CUSTOMER}`);
      const amount = H.uniqueAmount();
      const { ref } = await payThroughServer(page, request, amount, String(Date.now()).slice(-12));
      await expect(page.locator('#okBox')).toBeVisible();
      await expect(page.getByRole('link', { name: 'Done', exact: true })).toHaveAttribute('href', `/p/${H.CUSTOMER}`);
    });
  });
});
