<?php
/** "Pay online" button: sends the payer to the CentralCore collect page (UPI / Cards / Netbanking). Needs $t. */
$__collectUrl = trim((string)Env::get('CENTRALCORE_COLLECT_URL', ''));
$__ref = (string)($t['reference'] ?? '');
if ($__collectUrl === '' || $__ref === '' || strtoupper((string)($t['status'] ?? '')) !== 'PENDING') return;
$__amt = (float)($t['requested_amount'] ?? 0);
if ($__amt > 0) {
    $__collectUrl .= (str_contains($__collectUrl, '?') ? '&' : '?')
        . http_build_query(['amount' => number_format($__amt, 2, '.', ''), 'ref' => $__ref]);
}
?>
<div class="pay-section-lab" style="margin-top:14px">Or pay online</div>
<a class="pay-go" id="payOnlineBtn" href="<?=e($__collectUrl)?>" style="display:block;text-align:center;text-decoration:none;margin-top:8px">Pay with UPI / Cards / Netbanking</a>
<p style="text-align:center;font-size:12px;opacity:.7;margin-top:6px">You will enter the amount and choose Google Pay, PhonePe, Paytm, card or netbanking on the next page.</p>
