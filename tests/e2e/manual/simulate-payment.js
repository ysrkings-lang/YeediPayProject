// Manual-test helper (LOCAL TEST SERVER ONLY): completes a pending test payment without real money.
// It sends the same HMAC-signed "bank credit" the Android relay sends, then does the customer's
// "I paid" confirmation, so the phone you are testing with moves to the success page.
//
//   node manual/simulate-payment.js <PAYMENT_ID>        e.g. YDPT0001ICI10291015449B8E24
//   node manual/simulate-payment.js --latest            the newest pending payment
const crypto = require('crypto');
const { execFileSync } = require('child_process');

const BASE = process.env.E2E_BASE_URL || 'http://localhost:8080';
const CODE = process.env.E2E_CUSTOMER || 'CUST0001';
const DEVICE_ID = process.env.E2E_DEVICE_ID || 'YP4DF06528';
const DEVICE_SECRET = process.env.E2E_DEVICE_SECRET || '8d030b34f071fbb8daf185e14bea30e79f723c0bcdb6759d';
const host = new URL(BASE).hostname;
if (!['localhost', '127.0.0.1'].includes(host)) { console.error('Refusing: local test server only.'); process.exit(1); }

let cookie = '';
async function call(path, opts = {}) {
  const res = await fetch(BASE + path, { ...opts, headers: { ...(opts.headers || {}), cookie } });
  const set = res.headers.getSetCookie ? res.headers.getSetCookie() : [];
  if (set.length) cookie = set.map((c) => c.split(';')[0]).join('; ');
  return res;
}

(async () => {
  let ref = process.argv[2];
  if (!ref) { console.error('Usage: node manual/simulate-payment.js <PAYMENT_ID | --latest>'); process.exit(1); }
  if (ref === '--latest') {
    const mysql = 'C:/Program Files/MySQL/MySQL Server 8.0/bin/mysql.exe';
    ref = execFileSync(mysql, ['-uroot', '--protocol=TCP', '--host=127.0.0.1', '--port=3307', 'yeedipay', '-N', '-e',
      "select reference from transactions where status='PENDING' order by id desc limit 1"]).toString().trim();
    if (!ref) { console.error('No pending payment found.'); process.exit(1); }
  }
  ref = ref.toUpperCase();
  const st = await (await call(`/pay/${ref}/status`)).json();
  if (!st.ok && st.error) { console.error('Payment not found:', ref); process.exit(1); }
  if (st.status !== 'PENDING') { console.error(`Payment ${ref} is ${st.status}, not PENDING.`); process.exit(1); }
  const amount = Number(st.amount).toFixed(2);
  const utr = String(Date.now()).slice(-12);
  console.log(`Payment ${ref}  amount ₹${amount}`);

  const body = JSON.stringify({ event_id: crypto.randomBytes(16).toString('hex'), bank: 'ICICI', channel: 'UPI', amount,
    reference: utr, account_last4: '0001', sender: 'ICICIB', received_at: new Date().toISOString(), is_test: false, phone_label: 'PHONE-01', sim_slot: 1 });
  const ts = Math.floor(Date.now() / 1000), nonce = crypto.randomBytes(16).toString('hex');
  const sig = crypto.createHmac('sha256', DEVICE_SECRET).update(`${ts}\n${nonce}\n${body}`).digest('hex');
  const sms = await (await call('/api/bank-relay/webhook_bank_sms.php', { method: 'POST', body,
    headers: { 'Content-Type': 'application/json', 'X-Device-Id': DEVICE_ID, 'X-Timestamp': String(ts), 'X-Nonce': nonce, 'X-Signature': sig } })).json();
  console.log('1) bank SMS received by server:', sms.match || sms.error);

  const page = await (await call(`/p/${CODE}`)).text();
  const csrf = (page.match(/name="_csrf" value="([^"]+)"/) || [])[1];
  const ack = await (await call(`/pay/${ref}/acknowledge`, { method: 'POST', body: new URLSearchParams({ _csrf: csrf }),
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })).json();
  console.log(`2) customer confirmed -> status=${ack.status} outcome=${ack.outcome} utr=${ack.utr}`);
  console.log(ack.status === 'SUCCESS' ? 'DONE: the phone should now show the success page.' : 'Not completed - check the payment state.');
})();
