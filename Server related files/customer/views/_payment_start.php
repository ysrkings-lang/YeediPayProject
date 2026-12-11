<?php
$presets = $presets ?? TransactionService::PRESET_AMOUNTS;
$max = 200000.0;
$hide_pay_extras = !empty($hide_pay_extras);
if (!$hide_pay_extras && !empty($c['per_txn_limit']) && (float)$c['per_txn_limit'] > 0) {
    $max = min($max, (float)$c['per_txn_limit']);
}
$prefill_amount = $prefill_amount ?? 0;
$selected = 100;
if (!empty($pay_qr['requested_amount'])) {
    $selected = (float)$pay_qr['requested_amount'];
} elseif ((float)$prefill_amount > 0) {
    // Amount passed from an API payment link (?amount=) — pre-fill it.
    $selected = (float)$prefill_amount;
}
$selectedValue = (!empty($pay_qr) || (float)$prefill_amount > 0) ? number_format((float)$selected, 2, '.', '') : (string)(int)$selected;
$amountMode = 'manual';
foreach ($presets as $presetAmt) {
    if (abs((float)$presetAmt - (float)$selected) < 0.001) {
        $amountMode = 'preset';
        break;
    }
}
$maxLabel = $max >= 200000 ? '₹2,00,000.00' : '₹'.amount_fmt($max);
$chipLabel = static function (int $a): string {
    if ($a >= 100000) {
        return '₹1,00,000';
    }
    if ($a >= 1000) {
        return '₹'.number_format($a, 0, '.', '');
    }
    return '₹'.$a;
};
$bank = $bank ?? null;
$pending = $pending ?? null;
$form_action = $form_action ?? url('/p/'.$c['code'].'/start');
$show_top_dashboard = !empty($show_top_dashboard);
$footer_link = $footer_link ?? null;
?>
<div class="pay<?=!empty($pay_shell)?' cust-pay-start':''?>">
    <div class="row">
        <?php $acc = trim((string)($c['account_number'] ?? '')); ?>
        <div class="pay-who grow"><?=e($c['name'])?><div><?php if ($acc !== ''): ?>Account <?=e($acc)?><?php else: ?><?=e($c['code'])?><?php endif; ?></div></div>
        <?php if ($show_top_dashboard): ?>
        <a class="pay-copy" href="<?=e(url('/c/'.$c['code']))?>" style="width:auto;padding:8px 14px;text-decoration:none">Dashboard</a>
        <?php endif; ?>
    </div>
    <?php if (!$hide_pay_extras): ?>
    <div class="pay-upi">
        <div class="pay-upi-mark">UPI</div>
        <div>YEEDI Payments</div>
        <div class="pay-instant">INSTANT</div>
    </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?><div class="error"><?=e($error)?></div><?php endif; ?>
    <?php if (!empty($route_busy)): ?><div class="pay-pending" id="routeBusyNotice"><b>Preparing the next available payment QR…</b><div>Same amount is already active on the available routes. Keep this page open; YEEDIPAY will retry automatically without changing your amount.</div></div><?php endif; ?>
    <form method="post" action="<?=e($form_action)?>" id="payForm">
        <?=csrf_field()?>
        <input type="hidden" name="amount_mode" id="amtMode" value="<?=e($amountMode)?>">
        <h1 class="pay-title" style="font-size:1.35rem;margin:8px 0 4px">Make Payment</h1>
        <label class="pay-lab">Enter Amount (₹)
            <input name="amount" id="amtVal" inputmode="decimal" required value="<?=e($selectedValue)?>" placeholder="500" autocomplete="off"<?=!empty($pay_qr)?' readonly aria-readonly="true"':''?>>
        </label>
        <div class="pay-inr">INR <span id="amtShow"><?=number_format((float)$selected, 2, '.', '')?></span></div>
        <?php if (!$hide_pay_extras): ?>
        <p class="pay-lim">Min/Max Limit: ₹1 / <?=e($maxLabel)?></p>
        <?php endif; ?>
        <div class="pay-chips" id="payChips">
            <?php foreach ($presets as $a): $over = !$hide_pay_extras && $a > $max; $on = abs((float)$a - (float)$selected) < 0.001; ?>
                <button type="button" class="pay-chip<?=$on ? ' on' : ''?>" data-amt="<?=e((string)$a)?>" <?=$over ? 'disabled' : ''?>><?=e($chipLabel($a))?></button>
            <?php endforeach; ?>
        </div>
        <?php if (!$hide_pay_extras): ?>
        <label class="pay-lab">Invoice / Reference (optional)
            <input name="invoice_ref" maxlength="160" placeholder="Invoice number / reference" autocomplete="off">
        </label>
        <?php endif; ?>

        <?php
        $rzpOn = false;

        if (empty($pay_qr) && !empty($c['code']) && class_exists('RazorpayService') && (!class_exists('PaymentRouteService') || !PaymentRouteService::enabled())) {
            try {
                $rzpOn = !empty(
                    RazorpayService::publicConfig(Database::pdo())['enabled']
                );
            } catch (Throwable $e) {
                $rzpOn = false;
            }
        }
        ?>

        <?php if (!$rzpOn && empty($pay_qr)): ?>
            <div id="autoQrHint" class="pay-pending" style="text-align:center">
                <b>QR will appear automatically.</b>
                <div>Enter the amount and keep this page open.</div>
            </div>
        <?php endif; ?>

        <?php if ($rzpOn): ?>
            <button
                type="button"
                id="rzpInlinePay"
                class="pay-go"
                style="margin-top:10px;background:linear-gradient(135deg,#2563eb,#1e40af)"
            >
                Pay
            </button>

            <p
                id="rzpInlineErr"
                style="display:none;color:#F0442E;text-align:center;margin-top:8px"
            ></p>
        <?php endif; ?>

        <?php if (!empty($pay_qr)): ?>
        <?php $t = $pay_qr; $qrSize = 260; include __DIR__.'/_pay_qr.php'; ?>
        <?php $verify = TransactionService::verificationState($t); ?>
        <div style="text-align:center;margin-top:12px;padding:12px;border-radius:12px;background:#fff7ed;border:1px solid #fed7aa">
            <div style="font-size:1.08rem;font-weight:800;color:#171719">Waiting for Payment…</div>
            <div style="margin-top:6px;font-weight:800;color:#F0442E">Pay exactly ₹<?=e(number_format((float)($t['requested_amount'] ?? 0),2,'.',','))?></div>
            <p class="muted" id="paidMsg" style="text-align:center;margin:7px 0 0;color:#7c2d12;font-weight:700"><?=e($verify['message'])?></p>
            <div style="font-size:.9rem;margin-top:6px;color:#52525b">No button is required. Bank confirmation is checked automatically.</div>
        </div>
        <?php $payStatus = strtoupper((string)($t['status'] ?? '')); $payOutcome = TransactionService::customerOutcome($t); ?>
        <?php if ($payStatus === 'SUCCESS'): ?>
        <button type="button" class="pay-go" id="paidBtn" disabled style="margin-top:10px">PAID</button>
        <?php elseif ($payOutcome['code'] === 'pending'): ?>
        <button type="button" class="pay-go pay-quiet" id="cancelBtn" style="margin-top:8px">Cancel Payment</button>
        <?php elseif ($payOutcome['label'] !== ''): ?>
        <h2 id="payOutcome" style="text-align:center;color:#F0442E"><?=e($payOutcome['label'])?></h2>
        <?php endif; ?>
        <?php endif; ?>
    </form>
    <?php if ($pending && !$hide_pay_extras): ?>
    <div class="pay-pending">
        <b><?=e($pending['status'])?></b>
        <div>Reference: <?=e($pending['reference'])?> — Bank confirmation pending...</div>
    </div>
    <?php endif; ?>
    <?php if ($bank && !$hide_pay_extras): ?>
    <p class="pay-route">Current payment route: <?=e($bank['bank_name'])?> • UPI ID: <?=e($bank['vpa'])?></p>
    <button type="button" class="pay-copy" id="copyVpa" data-vpa="<?=e($bank['vpa'])?>">COPY UPI ID</button>
    <?php elseif (!$bank): ?>
    <div class="error">No active bank is configured.</div>
    <?php endif; ?>
    <?php if ($footer_link): ?>
    <p class="pay-more">
        <?php if (!empty($footer_link['class']) && str_contains((string)$footer_link['class'], 'pay-go')): ?>
        <a class="pay-go" href="<?=e($footer_link['href'])?>" style="display:block;text-align:center;text-decoration:none"><?=e($footer_link['label'])?></a>
        <?php else: ?>
        <a href="<?=e($footer_link['href'])?>"><?=e($footer_link['label'])?></a>
        <?php endif; ?>
    </p>
    <?php endif; ?>
</div>
<?php if (!empty($pay_qr)): ?>
<div id="verifyOverlay" class="pay-verify" role="status" aria-live="polite">
    <div class="pay-verify-card">
        <div class="pay-spin"></div>
        <h2>Verifying payment</h2>
        <p>Checking the bank credit SMS. Please wait.</p>
    </div>
</div>
<div id="successPopup" class="pay-pop" role="dialog" aria-modal="true" aria-labelledby="popTitle">
    <div class="pay-pop-card">
        <div class="pay-ok-mark">✓</div>
        <h2 id="popTitle">Payment Successful!</h2>
        <p class="pay-pop-amt">Amount ₹<span id="popAmount"><?=e(number_format((float)($pay_qr['requested_amount'] ?? 0), 2, '.', ''))?></span></p>
        <p>Payment ID: <span class="mono" id="popRef"><?=e((string)$pay_qr['reference'])?></span></p>
        <p id="popUtr" style="display:none">UTR: <b class="mono" id="popUtrVal"></b></p>
        <p class="paid-mark" id="popPaid">PAID</p>
        <p class="muted">Confirmed by the server. The receipt file is created automatically.</p>
        <div class="pay-invoice-actions">
        <a class="pay-go pay-invoice" id="popInvoice" href="<?=e(url('/p/'.$c['code'].'/result/'.$pay_qr['reference'].'/invoice.pdf'))?>" target="_blank" rel="noopener">Payment Success Invoice</a>
        <?php $invoiceHref = url('/p/'.$c['code'].'/result/'.$pay_qr['reference'].'/invoice.pdf'); include __DIR__.'/_invoice_share.php'; ?>
        </div>
        <button type="button" class="pay-go" id="popOk">OK</button>
    </div>
</div>
<style>
.pay-verify,.pay-pop{position:fixed;inset:0;background:rgba(0,0,0,.78);z-index:40;display:none;align-items:center;justify-content:center;padding:18px}
.pay-verify.on,.pay-pop.on{display:flex}
.pay-verify-card,.pay-pop-card{background:#fff;color:#171719;border:1px solid #ececef;border-radius:18px;padding:28px 22px;max-width:420px;width:100%;text-align:center;box-shadow:0 10px 28px rgba(23,23,25,.06)}
.pay-pop-card{border-color:#F0442E}
.pay-spin{width:68px;height:68px;margin:0 auto 16px;border:5px solid #f3d2cb;border-top-color:#F0442E;border-radius:50%;animation:payspin .8s linear infinite}
@keyframes payspin{to{transform:rotate(360deg)}}
.pay-verify-card h2,.pay-pop-card h2{margin:8px 0 8px;font-size:1.45rem}
.pay-verify-card p,.pay-pop-card p{margin:8px 0;color:#3a3a40}
.pay-pop-amt{font-size:1.35rem;font-weight:800;color:#F0442E}
.paid-mark{color:#F0442E;font-weight:800;margin:0 0 10px}
.pay-pop-card .pay-go{width:100%;margin-top:14px}
a.pay-invoice{display:block;text-align:center;text-decoration:none;box-sizing:border-box;border-radius:9px}
.pay-invoice-actions{display:flex;gap:8px;align-items:stretch;margin-top:16px}
.pay-invoice-actions .pay-go,.pay-invoice-actions .pay-invoice{flex:1;width:auto;margin:0}
</style>
<?php endif; ?>
<?php if (!empty($pay_video_url)): ?>
<style>
.pay-video{display:block;width:100%;margin:14px 0 0;border-radius:12px;background:#000}
.pay-video-note{margin:12px 0 0;color:#171719;font-weight:700;line-height:1.45;text-align:center}
</style>
<?php endif; ?>
<?php
$receiptRef = '';
$receiptPdfUrl = '';
$receiptPrintUrl = '';
$receiptAuto = false;
if (!empty($pay_qr['reference']) && !empty($c['code'])) {
    $receiptRef = (string)$pay_qr['reference'];
    $receiptPdfUrl = url('/p/'.$c['code'].'/result/'.$receiptRef.'/invoice.pdf');
    $receiptPrintUrl = url('/p/'.$c['code'].'/result/'.$receiptRef.'/invoice.print');
    $receiptAuto = strtoupper((string)($pay_qr['status'] ?? '')) === 'SUCCESS';
    include __DIR__.'/_receipt_auto.php';
}
?>
<script>
(function(){
  var show=document.getElementById('amtShow'), hid=document.getElementById('amtVal'), mode=document.getElementById('amtMode');
  function paint(n){
    var v=String(n).replace(/,/g,'');
    hid.value=v;
    var num=Number(v);
    show.textContent=isFinite(num)&&v!==''?num.toFixed(2):'0.00';
  }
  var autoQrTimer=null;
  var autoQrEnabled=<?=json_encode(empty($pay_qr) && !$rzpOn)?>;
  var autoSubmitting=false;
  function scheduleAutoQr(){
    if(!autoQrEnabled || autoSubmitting) return;
    if(autoQrTimer) clearTimeout(autoQrTimer);
    var raw=String(hid.value||'').replace(/,/g,'').trim();
    if(!/^\d+(\.\d{0,2})?$/.test(raw) || Number(raw)<1) return;
    autoQrTimer=setTimeout(function(){
      var f=document.getElementById('payForm');
      if(!f || autoSubmitting) return;
      autoSubmitting=true;
      if(typeof f.requestSubmit==='function') f.requestSubmit();
      else f.submit();
    },650);
  }
  hid.addEventListener('input', function(){
    paint(hid.value);
    if(mode) mode.value='manual';
    document.querySelectorAll('.pay-chip').forEach(function(x){ x.classList.remove('on'); });
    scheduleAutoQr();
  });
  document.querySelectorAll('.pay-chip').forEach(function(btn){
    btn.addEventListener('click', function(){
      if(btn.disabled) return;
      document.querySelectorAll('.pay-chip').forEach(function(x){ x.classList.remove('on'); });
      btn.classList.add('on');
      if(mode) mode.value='preset';
      paint(btn.getAttribute('data-amt'));
      scheduleAutoQr();
    });
  });
  var payFormEl=document.getElementById('payForm');
  if(payFormEl){
    payFormEl.addEventListener('submit',function(){
      autoSubmitting=true;
      if(autoQrTimer){clearTimeout(autoQrTimer);autoQrTimer=null;}
    });
  }
  var paidBtn=document.getElementById('paidBtn');
  var statusUrl=<?=json_encode(!empty($pay_qr['reference']) ? url('/pay/'.$pay_qr['reference'].'/status') : '')?>;
  var cancelUrl=<?=json_encode(!empty($pay_qr['reference']) ? url('/pay/'.$pay_qr['reference'].'/cancel') : '')?>;
  var resultUrl=<?=json_encode(!empty($pay_qr['reference']) && !empty($c['code']) ? url('/p/'.$c['code'].'/result/'.$pay_qr['reference']) : '')?>;
  var homeUrl=<?=json_encode(!empty($c['code']) ? url('/p/'.$c['code']) : '/')?>;
  var sellerNext=<?=json_encode($seller_next ?? '')?>;
  var csrf=<?=json_encode(csrf_token())?>;
  var paidMsg=document.getElementById('paidMsg');
  var successBox=document.getElementById('successPopup');
  var verifyBox=document.getElementById('verifyOverlay');
  var receiptPdf=<?=json_encode(!empty($receiptPdfUrl) ? $receiptPdfUrl : '')?>;
  var receiptPrint=<?=json_encode(!empty($receiptPrintUrl) ? $receiptPrintUrl : '')?>;
  var receiptRef=<?=json_encode(!empty($receiptRef) ? $receiptRef : '')?>;
  var pollTimer=null;
  var checking=!!statusUrl;
  var finished=false;
  function stopPoll(){if(pollTimer){clearInterval(pollTimer);pollTimer=null;}}
  function openWebsite(target){
    var next=target || resultUrl || homeUrl;
    if(next) location.replace(next);
  }
  function showSuccess(d){
    if(finished) return;
    finished=true;
    stopPoll();
    if(verifyBox) verifyBox.classList.remove('on');
    if(paidBtn){paidBtn.textContent='PAID';paidBtn.disabled=true;}
    if(sellerNext){
      var ref=String((d && d.reference) || '');
      location.replace(sellerNext + (ref ? ('?receipt=' + encodeURIComponent(ref)) : ''));
      return;
    }
    if(d){
      var amtEl=document.getElementById('popAmount');
      var refEl=document.getElementById('popRef');
      var utrRow=document.getElementById('popUtr');
      var utrVal=document.getElementById('popUtrVal');
      if(amtEl && d.amount) amtEl.textContent=d.amount;
      if(refEl && d.reference) refEl.textContent=d.reference;
      if(utrRow && utrVal && d.utr){utrVal.textContent=d.utr;utrRow.style.display='block';}
    }
    if(successBox) successBox.classList.add('on');
    if(d && d.status==='SUCCESS' && d.receipt===true && d.outcome==='paid' && window.yeediIssueReceipt && receiptPdf){
      window.yeediIssueReceipt(receiptPdf, receiptPrint, d.reference || receiptRef);
    }
  }
  function closedLabel(d){
    var code=String(d.outcome||'');
    if(code==='expired') return 'Session Expired';
    if(code==='cancelled') return 'Payment Cancelled';
    if(code==='failed') return 'Payment Failed';
    var status=String(d.status||'').toUpperCase();
    if(status==='EXPIRED') return 'Session Expired';
    if(status==='FAILED') return 'Payment Failed';
    return '';
  }
  function showClosed(d){
    var label=closedLabel(d);
    if(!label) return false;
    finished=true;
    stopPoll();
    if(paidBtn){paidBtn.textContent=label;paidBtn.disabled=true;}
    if(paidMsg) paidMsg.textContent=label;
    openWebsite(resultUrl);
    return true;
  }
  function applyServer(d){
    if(!d) return;
    var status=String(d.status||'').toUpperCase();
    var view=String(d.view||'');
    if(showClosed(d)) return;
    if(paidMsg && d.customer_message) paidMsg.textContent=d.customer_message;
    if(status==='SUCCESS' && d.outcome==='paid'){showSuccess(d);return;}
    if(!checking) return;
    if(view==='review'){ if(paidMsg) paidMsg.textContent='Payment is under verification. Please do not pay again.'; if(verifyBox) verifyBox.classList.remove('on'); }
  }
  async function poll(){
    if(!statusUrl || finished) return;
    try{
      var r=await fetch(statusUrl,{cache:'no-store'});
      applyServer(await r.json());
    }catch(e){}
  }
  function watchServer(){
    poll();
    if(!pollTimer) pollTimer=setInterval(poll,1000);
  }
  if(statusUrl){
    watchServer();
  }
  var cancelBtn=document.getElementById('cancelBtn');
  if(cancelBtn && cancelUrl){
    cancelBtn.addEventListener('click', async function(){
      if(finished) return;
      cancelBtn.disabled=true;
      if(paidBtn) paidBtn.disabled=true;
      try{
        var body=new URLSearchParams();
        body.set('_csrf', csrf);
        var r=await fetch(cancelUrl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString(),cache:'no-store'});
        applyServer(await r.json());
      }catch(e){
        cancelBtn.disabled=false;
      }
    });
  }
  var popOk=document.getElementById('popOk');
  if(popOk) popOk.addEventListener('click', function(){ openWebsite(resultUrl); });
  var routeBusy=<?=json_encode(!empty($route_busy))?>;
  if(routeBusy && !statusUrl){
    var retryCount=0;
    var retryTimer=setInterval(function(){
      retryCount++;
      if(retryCount>=20){clearInterval(retryTimer);return;}
      var f=document.getElementById('payForm');
      if(f && typeof f.requestSubmit==='function'){clearInterval(retryTimer);setTimeout(function(){f.requestSubmit();},3000);}
    },250);
  }
  // Keep the QR visible while waiting; success is pushed to this page by fast polling.
  var copy=document.getElementById('copyVpa');
  if(copy){
    copy.addEventListener('click', function(){
      var v=copy.getAttribute('data-vpa')||'';
      if(navigator.clipboard&&navigator.clipboard.writeText){ navigator.clipboard.writeText(v); }
      else { var t=document.createElement('textarea'); t.value=v; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
      copy.textContent='COPIED';
      setTimeout(function(){ copy.textContent='COPY UPI ID'; }, 1600);
    });
  }
})();
</script>
<?php if (!empty($rzpOn) && !empty($c['code'])): ?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(function(){
  var btn = document.getElementById('rzpInlinePay');
  if (!btn) return;
  var errEl = document.getElementById('rzpInlineErr');
  var amtEl = document.getElementById('amtVal');
  var CSRF = <?= json_encode(csrf_token()) ?>;
  var ORDER_URL = <?= json_encode(url('/p/'.$c['code'].'/razorpay/order')) ?>;
  var VERIFY_URL = <?= json_encode(url('/p/'.$c['code'].'/razorpay/verify')) ?>;
  var MERCHANT = <?= json_encode((string)$c['name']) ?>;
  function showErr(m){ if(errEl){ errEl.textContent = m; errEl.style.display='block'; } }
  function busy(on){ btn.disabled = on; btn.textContent = on ? 'Opening secure checkout…' : 'Pay with Card / UPI / NetBanking'; }
  btn.addEventListener('click', function(){
    if(errEl) errEl.style.display='none';
    var amt = (amtEl && amtEl.value || '').replace(/,/g,'').trim();
    if (!/^\d+(\.\d{1,2})?$/.test(amt) || Number(amt) < 1) { showErr('Enter a valid amount first.'); return; }
    busy(true);
    var fd = new FormData();
    fd.append('_csrf', CSRF);
    fd.append('amount', amt);
    fetch(ORDER_URL, {method:'POST', body:fd, credentials:'same-origin'})
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (!d.ok) { busy(false); showErr(d.error || 'Could not start payment.'); return; }
        openCheckout(d);
      })
      .catch(function(){ busy(false); showErr('Network error. Please try again.'); });
  });
  function openCheckout(d){
    var opts = {
      key: d.key_id, order_id: d.order_id, amount: d.amount, currency: d.currency,
      name: d.label || 'YEEDIPAY', description: 'Payment to ' + (d.name || MERCHANT || 'YEEDIPAY'),
      prefill: { email: d.prefill_email || '', contact: d.prefill_contact || '' },
      notes: { yeedipay_reference: d.local_reference },
      handler: function(resp){
        var fd = new FormData();
        fd.append('_csrf', CSRF);
        fd.append('razorpay_order_id', resp.razorpay_order_id || d.order_id);
        fd.append('razorpay_payment_id', resp.razorpay_payment_id || '');
        fd.append('razorpay_signature', resp.razorpay_signature || '');
        fetch(VERIFY_URL, {method:'POST', body:fd, credentials:'same-origin'})
          .then(function(r){ return r.json(); })
          .then(function(v){ window.location = v.result_url || d.result_url; })
          .catch(function(){ window.location = d.result_url; });
      },
      modal: { ondismiss: function(){ busy(false); } },
      theme: { color: '#2563eb' }
    };
    try { var rzp = new Razorpay(opts); rzp.open(); busy(false); }
    catch (e) { busy(false); showErr('Could not open checkout. Please try again.'); }
  }
})();
</script>
<?php endif; ?>
