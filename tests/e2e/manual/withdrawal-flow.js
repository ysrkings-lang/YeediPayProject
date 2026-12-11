// Full withdrawal flow in a real browser: customer -> Admin -> Super Admin -> customer.
// Needs throwaway data (customer WDE2E01 with a Rs.10,000 collection, wde2e_admin, wde2e_super; all with the same password).
// Run from tests/e2e:  node manual/withdrawal-flow.js   (env: BASE, PASS, SHOTS)
const { chromium } = require('@playwright/test');

const BASE = process.env.BASE || 'http://localhost:8080';
const PASS = process.env.PASS || 'E2e-Test-Pass-1';
const SHOTS = process.env.SHOTS || '.';
const results = [];
const check = (name, ok, detail = '') => { results.push([name, ok]); console.log((ok ? 'PASS  ' : 'FAIL  ') + name + (ok || !detail ? '' : '  -> ' + detail)); };
const money = (s) => parseFloat(String(s).replace(/[^0-9.]/g, ''));

async function launch() {
  try { return await chromium.launch(); } catch (e) { return await chromium.launch({ channel: 'msedge' }); }
}

(async () => {
  const browser = await launch();
  const mk = async (viewport = { width: 1280, height: 900 }) => { const c = await browser.newContext({ baseURL: BASE, viewport }); const p = await c.newPage(); p.setDefaultTimeout(120000); return p; };
  const customer = await mk(), admin = await mk(), sup = await mk();
  const fill = async (p, amount, account, holder) => {
    await p.fill('input[name=amount]', String(amount));
    await p.fill('input[name=company_name]', 'E2E Traders Pvt Ltd');
    await p.fill('input[name=account_holder_name]', holder);
    await p.fill('input[name=account_number]', account);
    await p.fill('input[name=confirm_account_number]', account);
    await p.fill('input[name=bank_name]', 'ICICI Bank');
    await p.fill('input[name=ifsc]', 'ICIC0001234');
    await p.fill('input[name=branch_name]', 'Madhapur');
    await p.fill('input[name=branch_address]', '1 Test Road, Hyderabad');
    await p.fill('input[name=mobile]', '9999999999');
    await p.fill('input[name=email]', 'e2e@example.com');
  };
  const summary = async (p) => {
    const t = await p.locator('#request-withdrawal p', { hasText: 'Available Wallet Balance' }).first().innerText();
    const m = t.match(/Available Wallet Balance:\s*₹([\d,\.]+).*Pending Withdrawal:\s*₹([\d,\.]+).*Total Withdrawn:\s*₹([\d,\.]+)/s);
    return m ? { avail: money(m[1]), pending: money(m[2]), withdrawn: money(m[3]) } : null;
  };
  try {
    // ---- 1. customer logs in and sees the panel ------------------------------------------------------------------
    await customer.goto('/login');
    await customer.fill('input[name=login]', 'WDE2E01');
    await customer.fill('input[name=password]', PASS);
    await customer.click('button[type=submit]');
    await customer.goto('/c/WDE2E01/withdrawals');
    check('customer sees the Request Withdrawal form above Settled collections',
      (await customer.locator('#request-withdrawal').count()) === 1 && (await customer.locator('text=Settled collections').count()) >= 1);
    let s = await summary(customer);
    check('wallet starts at 10,000 available / 0 pending / 0 withdrawn', s && s.avail === 10000 && s.pending === 0 && s.withdrawn === 0, JSON.stringify(s));

    // ---- 2. submit request #1 (3000) ----------------------------------------------------------------------------------
    await fill(customer, 3000, '123456789012', 'E2E Holder One');
    await customer.click('#request-withdrawal button[type=submit]');
    await customer.waitForURL(/withdrawals\?requested=/);
    const ref1 = (await customer.locator('.yp-flash .mono').innerText()).trim();
    check('confirmation shows a unique request ID', /^WDR\d{14}[0-9A-F]{8}$/.test(ref1), ref1);
    s = await summary(customer);
    check('available dropped to 7,000 immediately, 3,000 pending', s.avail === 7000 && s.pending === 3000, JSON.stringify(s));
    const row1 = customer.locator('tr', { hasText: ref1 });
    check('customer history shows masked account and "Pending Admin Approval"',
      (await row1.innerText()).includes('****9012') && (await row1.innerText()).includes('Pending Admin Approval'));
    check('customer never sees the full account number', !(await customer.content()).includes('123456789012'));
    await customer.screenshot({ path: `${SHOTS}/wf_1_customer_submitted.png`, fullPage: true });

    // ---- 3. Admin dashboard: same request, approve ---------------------------------------------------------------------
    await admin.goto('/admin/login');
    await admin.fill('input[name=username]', 'wde2e_admin');
    await admin.fill('input[name=password]', PASS);
    await admin.locator('form button').first().click();
    await admin.goto('/admin/withdrawal-requests?tab=pending');
    check('request appears in the existing Admin dashboard (Wallet Management)', (await admin.locator('tr', { hasText: ref1 }).count()) === 1);
    check('Admin list shows masked bank details only', !(await admin.content()).includes('123456789012'));
    await admin.locator('tr', { hasText: ref1 }).getByRole('link', { name: 'Review' }).click();
    check('Admin detail never reveals the full account number', !(await admin.content()).includes('123456789012'));
    await admin.screenshot({ path: `${SHOTS}/wf_2_admin_detail.png`, fullPage: true });
    await admin.fill('input[name=remarks]', 'KYC checked');
    await admin.click('text=Approve and send to Super Admin');
    check('Admin approval shows PENDING_SUPER_ADMIN_APPROVAL', (await admin.locator('h2').first().innerText()).includes('PENDING_SUPER_ADMIN_APPROVAL'));
    check('Admin approval history shows both steps', (await admin.locator('table').last().innerText()).includes('ADMIN_APPROVED'));

    // ---- 4. Super Admin: sees it, reveals, final approve, enter UTR ---------------------------------------------------------
    await sup.goto('/super-admin/login');
    await sup.fill('input[name=username]', 'wde2e_super');
    await sup.fill('input[name=password]', PASS);
    await sup.click('button[type=submit]');
    await sup.goto('/super-admin/withdrawal-requests');
    check('same request now waits for Super Admin final approval', (await sup.locator('tr', { hasText: ref1 }).count()) === 1);
    check('Super Admin list is masked', !(await sup.content()).includes('123456789012'));
    await sup.locator('tr', { hasText: ref1 }).getByRole('link', { name: 'Review' }).click();
    check('detail is masked until revealed', !(await sup.content()).includes('123456789012'));
    await sup.click('text=Reveal full number');
    check('Reveal shows the full account number (audited)', (await sup.content()).includes('123456789012'));
    await sup.screenshot({ path: `${SHOTS}/wf_3_super_revealed.png`, fullPage: true });
    await sup.fill('input[name=remarks]', 'approved to pay');
    await sup.click('text=FINAL APPROVE');
    check('Super Admin approval moves it to PROCESSING', (await sup.locator('h2').first().innerText()).includes('PROCESSING'));
    check('UTR is required to finish', (await sup.locator('input[name=bank_utr]').getAttribute('required')) !== null);
    await sup.fill('input[name=bank_utr]', 'UTR202610300001');
    await sup.click('text=MARK COMPLETED');
    check('COMPLETED only after the UTR is entered', (await sup.locator('h2').first().innerText()).includes('COMPLETED') && (await sup.content()).includes('UTR202610300001'));
    await sup.screenshot({ path: `${SHOTS}/wf_4_super_completed.png`, fullPage: true });

    // ---- 5. customer sees the result ----------------------------------------------------------------------------------
    await customer.goto('/c/WDE2E01/withdrawals');
    s = await summary(customer);
    check('customer: withdrawn 3,000, pending 0, available 7,000', s.withdrawn === 3000 && s.pending === 0 && s.avail === 7000, JSON.stringify(s));
    const done = await customer.locator('tr', { hasText: ref1 }).innerText();
    check('customer history shows Completed and the UTR', done.includes('Completed') && done.includes('UTR202610300001'));
    await customer.screenshot({ path: `${SHOTS}/wf_5_customer_completed.png`, fullPage: true });

    // ---- 6. rejection path: amount comes back --------------------------------------------------------------------------
    await fill(customer, 2000, '998877665544', 'E2E Holder Two');
    await customer.click('#request-withdrawal button[type=submit]');
    await customer.waitForURL(/withdrawals\?requested=/);
    const ref2 = (await customer.locator('.yp-flash .mono').innerText()).trim();
    s = await summary(customer);
    check('second request reserved 2,000 (available 5,000)', s.avail === 5000 && s.pending === 2000, JSON.stringify(s));
    await admin.goto('/admin/withdrawal-requests?tab=pending');
    await admin.locator('tr', { hasText: ref2 }).getByRole('link', { name: 'Review' }).click();
    await admin.fill('input[name=reason]', 'Account name does not match');
    await admin.click('text=Reject and return amount');
    check('Admin rejection shows REJECTED_BY_ADMIN', (await admin.locator('h2').first().innerText()).includes('REJECTED_BY_ADMIN'));
    await customer.goto('/c/WDE2E01/withdrawals');
    s = await summary(customer);
    check('rejected amount returned: available 7,000, pending 0', s.avail === 7000 && s.pending === 0, JSON.stringify(s));
    const rej = await customer.locator('tr', { hasText: ref2 }).innerText();
    check('customer sees "Rejected" with the reason', rej.includes('Rejected') && rej.includes('Account name does not match'));
    await sup.goto('/super-admin/withdrawal-requests?tab=all');
    check('rejected request is not waiting in Super Admin final approval', (await (async () => { await sup.goto('/super-admin/withdrawal-requests'); return sup.locator('tr', { hasText: ref2 }).count(); })()) === 0);

    // ---- 7. responsive: Super Admin and Admin pages on a phone -----------------------------------------------------------
    for (const [name, url, p0] of [['super', '/super-admin/withdrawal-requests?tab=all', sup], ['admin', '/admin/withdrawal-requests', admin]]) {
      const ctx = await browser.newContext({ baseURL: BASE, viewport: { width: 390, height: 800 } });
      const mp = await ctx.newPage(); mp.setDefaultTimeout(120000);
      const cookies = await p0.context().cookies();
      await ctx.addCookies(cookies);
      await mp.goto(url);
      const overflow = await mp.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      check(`${name} page has no sideways scroll on a 390px phone`, overflow <= 1, 'overflow ' + overflow + 'px');
      await mp.screenshot({ path: `${SHOTS}/wf_6_${name}_mobile.png`, fullPage: true });
      await ctx.close();
    }
  } catch (e) {
    check('flow finished without an unexpected error', false, e.message.split('\n')[0]);
    for (const [n, p] of [['customer', customer], ['admin', admin], ['super', sup]]) { try { await p.screenshot({ path: `${SHOTS}/wf_error_${n}.png`, fullPage: true }); } catch (_) {} }
  }
  await browser.close();
  const failed = results.filter((r) => !r[1]).length;
  console.log(`\n${results.length} checks, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
