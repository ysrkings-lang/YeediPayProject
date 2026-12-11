# YEEDIPAY Multi-QR Auto Success Specification

## Intent
Keep the customer-entered rupee amount unchanged. When another open payment already uses the same amount on one receiving route, assign a different enabled QR/receiving route. A verified bank credit SMS is the automatic SUCCESS authority. The customer must not tap an "I Have Paid" button.

## Required behaviour
- Exact customer amount is preserved; no unique-paise adjustment.
- Route = one enabled bank profile/QR bound to one active SMS relay device/account.
- Do not assign the same route + same amount while an earlier PENDING attempt on that route is still inside its reservation window.
- Prefer least-recently assigned eligible route, then routing order/id.
- Store route SMS device snapshot and reservation expiry on the transaction.
- Bank SMS matching is restricted to the route bound to the SMS relay device; do not fan a credit out to unrelated active relay phones.
- SUCCESS requires authenticated relay event + exact amount + exact receiving account + valid unique UTR/RRN + one pending transaction candidate.
- Ambiguous/unmatched SMS remains review/unmatched; never manufacture SUCCESS.
- Payment page polls status automatically at ~1 second while pending and shows "do not pay again".
- Existing bank API/webhook is not required.
- Existing Android relay HMAC/nonce protections and UTR uniqueness stay enabled.
- PHP/MySQL/shared-hosting compatible; no Redis/WebSocket dependency required.
