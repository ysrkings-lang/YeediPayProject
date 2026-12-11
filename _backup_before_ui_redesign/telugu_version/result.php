<?php
include __DIR__.'/_head.php';
$st = strtoupper((string)$t['status']);
$amt = TransactionService::displayAmount($t);
$viewState = BankSmsService::customerView($t);
$isOk = $viewState === 'success';
$isReview = $viewState === 'review';
$isUnmatched = $viewState === 'unmatched';
$isWaiting = $viewState === 'waiting';
$isBad = $viewState === 'closed';
$utrShow = BankSmsService::displayUtr($t);
$when = BankSmsService::formatLocal((string)($isOk ? ($t['updated_at'] ?? $t['created_at']) : $t['created_at']));
$verify = TransactionService::verificationState($t);
$paidAck = !empty($t['customer_paid_ack_at']);
// API/merchant orders carry a return_url — offer a "Return to Merchant" link once paid.
$merchantReturn = trim((string)(($merchant_order ?? null)['return_url'] ?? ''));
// A logged-in customer viewing their OWN payment (started from /c/CODE/qr) goes back to their portal
// pages; everyone else (public /p/CODE payers) keeps the public pay page. Server-side session check only.
// Only a GENUINE password login counts: a successful payment also auto-creates a customer session,
// which must not turn a public payer's buttons into portal links.
$ownPortalPayment = (int)($c['id'] ?? 0) > 0 && (int)($_SESSION['customer_password_login'] ?? 0) === (int)$c['id'] && (int)($_SESSION['customer_id'] ?? 0) === (int)$c['id'];
$backToQrUrl = $ownPortalPayment ? url('/c/'.$c['code'].'/qr') : url('/p/'.$c['code']);   // cancelled / failed / waiting
$doneUrl = $ownPortalPayment ? url('/login') : url('/p/'.$c['code']);                      // successful payment
?>
<div class="pay">
    <div class="row">
        <?php $acc=trim((string)($c['account_number']??'')); ?>
        <div class="pay-who grow"><?=e($c['name'])?><div><?php if($acc!==''): ?>Account <?=e($acc)?><?php else: ?><?=e($c['code'])?><?php endif; ?></div></div>
        <a class="pay-copy" href="<?=e(url('/c/'.$c['code'].'/qr'))?>" style="width:auto;padding:8px 14px;text-decoration:none">Merchant QR</a>
    </div>

    <?php if ($isOk): ?>
    <?php
    $psBuyer = TransactionService::displayBuyerName($t);
    if ($psBuyer === 'Not Available' || trim((string)$psBuyer) === '') $psBuyer = '—';
    $psTz = (string)Env::get('APP_TIMEZONE', 'Asia/Kolkata');
    $psPayee = trim((string)($t['payee_name'] ?? ''));
    $psVpa = trim((string)($t['vpa'] ?? ''));
    $psUpi = trim($psPayee !== '' && $psVpa !== '' && strcasecmp($psPayee, $psVpa) !== 0 ? $psPayee.' · '.$psVpa : ($psVpa !== '' ? $psVpa : $psPayee));
    $psRows = [
        ['Payment ID', (string)$t['reference'], '#', true, 'ps-mono'],
        ['Status', 'PAID', '✓', false, 'ok'],
        ['Paid at', $when.' '.$psTz, '◷', false, ''],
        ['Customer', $psBuyer, '☺', false, ''],
        ['Amount', '₹'.($amt !== '' ? $amt : '0.00'), '₹', false, 'pay-inr'],
        ['Bank', (string)($t['bank_name'] ?? '') !== '' ? (string)$t['bank_name'] : '—', '▣', false, ''],
        ['UPI ID / Payee', $psUpi !== '' ? $psUpi : '—', '@', $psVpa !== '', 'ps-mono'],
        ['UTR / RRN', $utrShow !== '' ? $utrShow : '—', '№', $utrShow !== '', 'ps-mono'],
    ];
    $psBack = $merchantReturn !== '' ? $merchantReturn : $doneUrl;
    ?>
    <div id="okBox" class="pay-ok">
        <div class="ps-top">
            <a class="ps-back" href="<?=e($psBack)?>" aria-label="Back">←</a>
            <span class="ps-top-title" lang="te">పేమెంట్ విజయవంతం</span>
        </div>
        <div class="ps-hero">
            <div class="pay-ok-mark">✓</div>
            <h1>Payment Successful!</h1>
            <p class="muted" lang="te" style="margin:4px 0 0">మీ పేమెంట్ విజయవంతంగా పూర్తయ్యింది.</p>
        </div>
        <div class="ps-rows">
            <?php foreach ($psRows as [$psL, $psV, $psIc, $psCopy, $psCls]): ?>
            <div class="ps-row" data-k="<?=e($psL)?>">
                <span class="ps-ic" aria-hidden="true"><?=e($psIc)?></span>
                <span class="ps-l"><?=e($psL)?></span>
                <span class="ps-v <?=e($psCls)?>"><?=e($psV)?></span>
                <?php if ($psCopy): ?><button type="button" class="pu-copy" data-copy="<?=e($psL === 'UPI ID / Payee' ? $psVpa : $psV)?>">Copy</button><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="muted" style="margin:10px 0 0">Note: The bill amount is inclusive of applicable GST.</p>
        <?php $warn_variant = 'done'; $warn_helpline = (string)(customer_support_contacts((array)$c)['wa_display'] ?? ''); include __DIR__.'/_pay_warning.php'; ?>
        <div class="ps-actions">
            <a class="pay-go pay-invoice" href="<?=e(url('/p/'.$c['code'].'/result/'.$t['reference'].'/invoice.pdf'))?>" target="_blank" rel="noopener">Download Invoice</a>
            <?php $invoiceHref = url('/p/'.$c['code'].'/result/'.$t['reference'].'/invoice.pdf'); include __DIR__.'/_invoice_share.php'; ?>
        </div>
        <?php if ($merchantReturn !== ''): ?>
        <a class="pay-go" href="<?=e($merchantReturn)?>" style="display:block;text-align:center;text-decoration:none;margin-top:12px;">Return to Merchant</a>
        <?php else: ?>
        <a class="pay-go" href="<?=e($doneUrl)?>" style="display:block;text-align:center;text-decoration:none;margin-top:12px;">Done</a>
        <?php endif; ?>
    </div>
    <?php elseif ($isReview): ?>
    <div id="reviewBox" class="warn" style="color:#3d3200">
        <h1 style="font-size:1.25rem;margin:0 0 8px">Payment Received Under Verification</h1>
        <p>We received your payment but multiple payments are pending. Our team will verify shortly.</p>
        <p>Payment ID: <span class="mono"><?=e($t['reference'])?></span></p>
        <p>Amount: ₹<?=e($amt !== '' ? $amt : '0.00')?></p>
    </div>
    <?php elseif ($isUnmatched): ?>
    <div id="missBox" class="error">
        <h1 style="font-size:1.25rem;margin:0 0 8px">Payment Not Matched Yet</h1>
        <p>We have not found a matching payment for this transaction. It will be reviewed manually.</p>
        <p>Amount: ₹<?=e($amt !== '' ? $amt : '0.00')?></p>
        <p>Time: <?=e($when)?></p>
        <p>Payment ID: <span class="mono"><?=e($t['reference'])?></span></p>
    </div>
    <?php elseif ($isBad): ?>
    <?php $outcome = TransactionService::customerOutcome($t); ?>
    <div id="badBox" class="error">
        <h1 style="font-size:1.35rem;margin:0 0 8px"><?=e($outcome['label'])?></h1>
        <p>Payment ID: <span class="mono"><?=e($t['reference'])?></span></p>
        <p>Amount: ₹<?=e($amt !== '' ? $amt : '0.00')?></p>
        <a class="pay-go" href="<?=e($backToQrUrl)?>" style="display:block;text-align:center;text-decoration:none;margin-top:14px;">Return to website</a>
    </div>
    <?php endif; ?>

    <?php if ($isWaiting): ?>
    <div class="pay-upi">
        <div class="pay-upi-mark">UPI</div>
        <div>Scan &amp; Pay</div>
        <div class="pay-instant">₹<?=e($amt !== '' ? $amt : '0.00')?></div>
    </div>
    <p class="pay-scan">Scan and pay ₹<?=e($amt !== '' ? $amt : '0.00')?>. Your UPI app will open with this amount filled in.</p>
    <?php $qrSize = 260; include __DIR__.'/_pay_qr.php'; ?>
    <?php $warn_variant = 'info'; $warn_helpline = (string)(customer_support_contacts((array)$c)['wa_display'] ?? ''); include __DIR__.'/_pay_warning.php'; ?>
    <p class="pay-route">Payment ID: <span class="mono"><?=e($t['reference'])?></span></p>
    <p class="muted" id="paidMsg" style="color:#F0442E;font-weight:700"><?=e($verify['message'])?></p>
    <div class="pay-pending" id="autoCheckStatus"><b>Waiting for bank confirmation…</b><div>No button is required. This page updates automatically.</div></div>
    <button type="button" class="pay-go pay-quiet" id="cancelBtn" style="margin-top:8px">Cancel</button>
    <?php if (trim((string)($t['adc_payment_id'] ?? '')) !== '' && trim((string)($t['adc_public_token'] ?? '')) !== ''): ?>
    <p class="pay-route"><a href="<?=e('/ADC/03_CUSTOMER_PAYMENT_DASHBOARD/?payment_id='.rawurlencode((string)$t['adc_payment_id']).'&token='.rawurlencode((string)$t['adc_public_token']))?>">Open payment check</a></p>
    <?php endif; ?>
    <p class="pay-route">Current payment route: <?=e($t['bank_name'])?> • UPI ID: <?=e($t['vpa'])?></p>
    <button type="button" class="pay-copy" id="copyVpa" data-vpa="<?=e($t['vpa'])?>">COPY UPI ID</button>
    <?php endif; ?>

    <?php if (!$isOk && !$isBad): ?>
    <p class="pay-more">
        <a class="pay-go" href="<?=e($backToQrUrl)?>" style="display:block;text-align:center;text-decoration:none;margin-bottom:10px;">Return to website</a>
    </p>
    <?php endif; ?>
</div>
<?php if (!$isBad): ?>
<div id="verifyOverlay" class="pay-verify" role="status" aria-live="polite">
    <div class="pay-verify-card">
        <div class="pay-spin"></div>
        <h2>Verifying payment</h2>
        <p>Checking the bank credit SMS. Please wait.</p>
    </div>
</div>
<?php endif; ?>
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
.pay-pop-card .pay-go{width:100%;margin-top:14px}
.paid-mark{color:#16a34a;font-weight:800;margin:0 0 10px}
#okBox .pay-inr{color:#16a34a}
/* Success-card buttons: compact, same look as the site's .yp-btn (12px radius, bold gradient). */
#okBox>.pay-go,#okBox .pay-invoice-actions{max-width:380px;margin-left:auto;margin-right:auto}
#okBox .pay-go{display:flex!important;align-items:center;justify-content:center;min-height:44px;padding:0 18px;border-radius:12px;font-size:.95rem;font-weight:700;letter-spacing:0;line-height:1.2;transition:filter .15s}
#okBox .pay-go:hover{filter:brightness(1.05)}
#okBox>.pay-go{margin-top:18px!important}
#okBox .ps-actions{max-width:380px;margin-left:auto;margin-right:auto;gap:10px}#okBox .ps-actions .pay-share-box{flex:1 1 0}#okBox .pay-invoice-actions{gap:10px;margin-top:10px;align-items:stretch}
#okBox .pay-invoice-actions .pay-invoice{flex:1 1 auto;padding:0 14px;text-align:center}
#okBox .pay-share-box{flex:0 0 96px}
#okBox .pay-share-btn{min-height:44px;padding:0 12px;border-radius:12px;font-size:.95rem;font-weight:700;background:#fff;color:#171719;border:1px solid #d9d9df}
#okBox .pay-share-btn:hover{border-color:#F0442E;color:#F0442E}
@media (max-width:480px){
  #okBox .pay-invoice-actions .pay-invoice{font-size:.85rem;padding:0 8px;white-space:nowrap}
  #okBox .pay-share-box{flex-basis:80px}
  #okBox .pay-share-btn{padding:0 8px;font-size:.9rem}
}a.pay-invoice{display:block;text-align:center;text-decoration:none;box-sizing:border-box;border-radius:9px}
.pay-ok .pay-invoice{margin-top:16px}
.pay-invoice-actions{display:flex;gap:8px;align-items:stretch;margin-top:16px}
.pay-invoice-actions .pay-go,.pay-invoice-actions .pay-invoice{flex:1;width:auto;margin:0}
</style>
<script>
(function(){
  document.querySelectorAll('[data-copy]').forEach(function(b){b.addEventListener('click',function(){var v=b.getAttribute('data-copy')||'';if(navigator.clipboard&&navigator.clipboard.writeText)navigator.clipboard.writeText(v);var o=b.textContent;b.textContent='Copied';setTimeout(function(){b.textContent=o;},1400);});});
  var copy=document.getElementById('copyVpa');
  if(copy){copy.addEventListener('click',function(){var v=copy.getAttribute('data-vpa')||'';if(navigator.clipboard&&navigator.clipboard.writeText)navigator.clipboard.writeText(v);copy.textContent='COPIED';setTimeout(function(){copy.textContent='COPY UPI ID';},1600);});}
  var url=<?=json_encode(url('/pay/'.$t['reference'].'/status'))?>;
  var cancelUrl=<?=json_encode(url('/pay/'.$t['reference'].'/cancel'))?>;
  var csrf=<?=json_encode(csrf_token())?>;
  var view=<?=json_encode($viewState)?>;
  var autoStatus=document.getElementById('autoCheckStatus');
  var paidMsg=document.getElementById('paidMsg');
  var pollTimer=null;
  var checking=true;
  var finished=false;
  function stopPoll(){if(pollTimer){clearInterval(pollTimer);pollTimer=null;}}
  function showSuccess(d){
    if(finished) return;
    finished=true;
    stopPoll();
    if(autoStatus) autoStatus.innerHTML='<b>Payment confirmed</b><div>Bank credit SMS matched successfully.</div>';
    // Server has confirmed PAID: reload once so the single server-rendered success page is shown.
    var reloadKey='yeedi-success-reload:'+<?=json_encode($t['reference'])?>;
    try{ if(sessionStorage.getItem(reloadKey)) return; sessionStorage.setItem(reloadKey,'1'); }catch(e){}
    location.reload();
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
    if(autoStatus) autoStatus.innerHTML='<b>'+label+'</b>';
    if(paidMsg) paidMsg.textContent=label;
    location.reload();
    return true;
  }
  function applyServer(d){
    if(!d) return;
    var status=String(d.status||'').toUpperCase();
    var viewName=String(d.view||'');
    if(showClosed(d)) return;
    if(paidMsg && d.customer_message) paidMsg.textContent=d.customer_message;
    if(status==='SUCCESS' && d.outcome==='paid'){showSuccess(d);return;}
    if((view==='review'||view==='unmatched') && viewName && viewName!==view){location.reload();return;}
    if(!checking) return;
    if(autoStatus){
      if(viewName==='review') autoStatus.innerHTML='<b>Payment under verification</b><div>Please do not pay again.</div>';
      else autoStatus.innerHTML='<b>Waiting for bank confirmation…</b><div>Please do not pay again after payment.</div>';
    }
  }
  async function poll(){
    if(finished) return;
    try{
      var r=await fetch(url,{cache:'no-store'});
      applyServer(await r.json());
    }catch(e){}
  }
  function watchServer(){
    poll();
    if(!pollTimer) pollTimer=setInterval(poll,1000);
  }
  var cancelBtn=document.getElementById('cancelBtn');
  if(cancelBtn){
    cancelBtn.addEventListener('click', async function(){
      if(finished) return;
      cancelBtn.disabled=true;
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
  if(view==='waiting'||view==='review'||view==='unmatched'){
    watchServer();
  }
})();
</script>
<?php include __DIR__.'/_foot.php'; ?>
