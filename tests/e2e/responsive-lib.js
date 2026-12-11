// Shared by manual/responsive-audit.js and responsive.spec.js. LOCAL TEST SERVER ONLY.
const { execFileSync } = require('child_process');
const PW = process.env.E2E_ADMIN_PASSWORD || 'Ya2etxn4PuZ8kjcQpDFS#9';
const MYSQL = 'C:/Program Files/MySQL/MySQL Server 8.0/bin/mysql.exe';
const sql = (q) => execFileSync(MYSQL, ['-uroot', '--protocol=TCP', '--host=127.0.0.1', '--port=3307', 'yeedipay', '-N', '-B', '-e', q]).toString().trim().split(String.fromCharCode(10))[0].trim();

const VIEWPORTS = [
  { name: 'phone-360', width: 360, height: 740, mobile: true },
  { name: 'tablet-768', width: 768, height: 1024, mobile: false },
  { name: 'laptop-1280', width: 1280, height: 800, mobile: false },
];

const ok = sql("select reference from transactions where status='SUCCESS' and customer_id=1 order by id desc limit 1");
const failedRef = sql("select reference from transactions where status='FAILED' and customer_id=1 order by id desc limit 1");

const PUBLIC = ['/login', '/p/CUST0001', `/p/CUST0001/result/${ok}`, `/p/CUST0001/result/${failedRef}`, '/admin/login', '/super-admin/login'];
const CUSTOMER = ['', '/statement', '/customers', '/qr', '/withdrawals', '/reports', '/settings', '/tickets', '/billing'].map((p) => `/c/CUST0001${p}`);
const ADMIN = ['/admin', '/admin/banks', '/admin/customers', '/admin/customers/CUST0001', '/admin/transactions', '/admin/settlements', '/admin/reconciliation',
  '/admin/sms', '/admin/audit', '/admin/payout', '/admin/payout/tenants', '/admin/payout/pricing', '/admin/payout/connectors', '/admin/payout/bank-verification',
  '/admin/payout/kyb', '/admin/payout/support', '/admin/payout/reports', '/admin/payout/requested', '/admin/security', '/admin/bank-sms', '/admin/tickets',
  '/admin/wallet', '/admin/wallet/withdrawals', '/admin/payment-gateway', '/admin/razorpay', '/admin/accounts', '/admin/accounts/CUSTB001', '/admin/accounts/CUST0001/statement',
  '/admin/accounts/CUST0001/billing', '/admin/accounts/CUST0001/wallet'];
const SUPER = ['', '/admin-users', '/banks', '/billing', '/customer-accounts', '/customers', '/gst', '/reports', '/tickets', '/transactions', '/wallet', '/wallet/withdrawals'].map((p) => `/super-admin${p}`);

async function login(page, kind) {
  if (kind === 'customer') {
    await page.goto('/login');
    await page.locator('input[name="login"]').fill('democustomer');
    await page.locator('input[name="password"]').fill(PW);
    await page.locator('form[action="/login"] button').first().click();
    await page.waitForURL(/\/c\/CUST0001$/);
  } else {
    await page.goto(kind === 'super' ? '/super-admin/login' : '/admin/login');
    await page.locator('input[name="username"]').fill('admin');
    await page.locator('input[name="password"]').fill(PW);
    await page.locator('form button, form input[type=submit]').first().click();
    await page.waitForLoadState('load');
  }
}

// runs in the page: which text/controls are CUT OFF by the screen edge? (html/body use overflow-x:clip, which hides leaks)
const MEASURE = () => {
  const vw = document.documentElement.clientWidth;
  const sw = document.documentElement.scrollWidth;
  const hasViewport = !!document.querySelector('meta[name="viewport"]');
  // nearest ancestor that clips this element: 'scroll' (user can scroll to it - fine) or 'cut' (content lost)
  const clipKind = (el) => {
    for (let p = el.parentElement; p; p = p.parentElement) {
      const ox = getComputedStyle(p).overflowX;
      if (/(auto|scroll)/.test(ox)) { const r = p.getBoundingClientRect(); return r.right <= vw + 1 ? 'scroll' : 'cut'; }
      if (p === document.documentElement || p === document.body) continue;
      if (/(hidden|clip)/.test(ox)) { const r = p.getBoundingClientRect(); return r.right <= vw + 1 ? 'cut-inside' : 'cut'; }
    }
    return 'cut'; // only html/body clip it
  };
  const decor = (el) => !!el.closest('[aria-hidden="true"],.yp-sr,.yp-dash-hero-bg,.yp-nav-backdrop,[hidden]');
  const hasOwnText = (el) => [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim().length > 0);
  const interesting = (el) => hasOwnText(el) || /^(A|BUTTON|INPUT|SELECT|TEXTAREA|IMG|CANVAS|VIDEO|TD|TH|LABEL)$/.test(el.tagName);
  const seen = new Map();
  for (const el of document.body.querySelectorAll('*')) {
    if (!interesting(el) || decor(el)) continue;
    const cs = getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden' || cs.position === 'fixed') continue;
    const r = el.getBoundingClientRect();
    if (r.width === 0 || r.height === 0 || r.right <= vw + 1) continue;
    const kind = clipKind(el);
    if (kind === 'scroll') continue;
    const cls = typeof el.className === 'string' && el.className.trim() ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : '';
    const sel = el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + cls + (hasOwnText(el) ? ` "${el.textContent.trim().slice(0, 24)}"` : '');
    if (!seen.has(sel)) seen.set(sel, { sel, right: Math.round(r.right), w: Math.round(r.width) });
  }
  const err = /\b(Fatal error|Warning:|Uncaught|Stack trace)\b/.test(document.body.innerText.slice(0, 2000));
  const leaks = [...seen.values()];
  return { vw, sw, over: Math.max(0, sw - vw), hasViewport, cut: leaks.length, leaks: leaks.slice(0, 4), title: document.title, errorPage: err };
};


module.exports = { PW, sql, VIEWPORTS, GROUPS: [['public', null, PUBLIC], ['customer', 'customer', CUSTOMER], ['admin', 'admin', ADMIN], ['super', 'super', SUPER]], login, MEASURE };
