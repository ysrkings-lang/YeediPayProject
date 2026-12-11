// Test helpers. They use the app's own public flow against the local TEST server and the
// local TEST relay device (HMAC-signed, same as the Android app). No real payment is made.
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

const CUSTOMER = process.env.E2E_CUSTOMER || 'CUST0001';
const DEVICE_ID = process.env.E2E_DEVICE_ID || 'YP4DF06528';
const DEVICE_SECRET = process.env.E2E_DEVICE_SECRET || '8d030b34f071fbb8daf185e14bea30e79f723c0bcdb6759d';
const SHOT_DIR = path.join(__dirname, 'test-results', 'screenshots');

function assertLocal(baseURL) {
  const host = new URL(baseURL).hostname;
  if (!['localhost', '127.0.0.1'].includes(host)) {
    throw new Error('Refusing to run payment tests against non-local host: ' + host);
  }
}

let seq = 0;
function uniqueAmount() {
  // Unique per run so matching by amount never collides with other pending payments.
  const rupees = 200 + Math.floor(Math.random() * 8000);
  const paise = (Date.now() + (seq++)) % 100;
  return rupees + '.' + String(paise).padStart(2, '0');
}

async function csrfFrom(request) {
  const html = await (await request.get(`/p/${CUSTOMER}`)).text();
  const m = html.match(/name="_csrf" value="([^"]+)"/);
  if (!m) throw new Error('csrf token not found');
  return m[1];
}

async function startPayment(request, amount) {
  const csrf = await csrfFrom(request);
  const res = await request.post(`/p/${CUSTOMER}/start`, { form: { _csrf: csrf, amount } });
  const html = await res.text();
  // The page embeds the status URL JSON-escaped (\/pay\/REF\/status), so accept both forms.
  const m = html.match(/\\?\/pay\\?\/([A-Z0-9]{6,})\\?\/status/);
  if (!m) throw new Error('payment reference not found for amount ' + amount);
  return m[1];
}

async function sendBankCredit(request, amount, utr) {
  const body = JSON.stringify({
    event_id: crypto.randomBytes(16).toString('hex'), bank: 'ICICI', channel: 'UPI', amount, reference: utr,
    account_last4: '0001', sender: 'ICICIB', received_at: new Date().toISOString(), is_test: false,
    phone_label: 'PHONE-01', sim_slot: 1,
  });
  const ts = Math.floor(Date.now() / 1000);
  const nonce = crypto.randomBytes(16).toString('hex');
  const sig = crypto.createHmac('sha256', DEVICE_SECRET).update(`${ts}\n${nonce}\n${body}`).digest('hex');
  const res = await request.post('/api/bank-relay/webhook_bank_sms.php', {
    data: body,
    headers: { 'Content-Type': 'application/json', 'X-Device-Id': DEVICE_ID, 'X-Timestamp': String(ts), 'X-Nonce': nonce, 'X-Signature': sig },
  });
  return res.json();
}

async function customerAcknowledge(request, ref) {
  const csrf = await csrfFrom(request);
  const res = await request.post(`/pay/${ref}/acknowledge`, { form: { _csrf: csrf } });
  return res.json();
}

async function cancelPayment(request, ref) {
  try {
    const csrf = await csrfFrom(request);
    await request.post(`/pay/${ref}/cancel`, { form: { _csrf: csrf } });
  } catch (e) { /* best-effort cleanup */ }
}

async function shot(page, project, name) {
  fs.mkdirSync(SHOT_DIR, { recursive: true });
  const file = path.join(SHOT_DIR, `${project}-${name}.png`);
  await page.screenshot({ path: file, fullPage: true });
  return file;
}

/** Collect console errors and uncaught page errors. */
function watchErrors(page) {
  const errors = [];
  page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()); });
  return errors;
}

module.exports = { CUSTOMER, assertLocal, uniqueAmount, startPayment, sendBankCredit, customerAcknowledge, cancelPayment, shot, watchErrors };
