<?php $invoiceHref = (string)($invoiceHref ?? ''); ?>
<div class="pay-share-box">
    <button type="button" class="pay-share-btn" data-invoice="<?=e($invoiceHref)?>" data-meta="<?=e(json_encode($shareMeta ?? [], JSON_UNESCAPED_UNICODE))?>">Share Receipt</button>
    <div class="pay-share-menu" hidden role="status">
        <div class="pay-share-msg"></div>
        <input type="text" class="pay-share-link" readonly aria-label="Invoice link" hidden>
        <button type="button" class="pay-share-copy" hidden>Copy link</button>
    </div>
</div>
<?php if (empty($invoiceShareReady)): $invoiceShareReady = true; ?>
<style>
.pay-invoice-actions{display:flex;gap:8px;align-items:stretch;margin-top:16px}
.pay-invoice-actions .pay-invoice,.pay-invoice-actions .pay-go{flex:1;margin:0;width:auto}
.pay-share-box{position:relative;flex:0 0 118px;margin:0}
.ps-actions .pay-share-box{flex:1 1 0}
.pay-share-btn{width:100%;border:0;border-radius:9px;font-weight:800;cursor:pointer;padding:14px;background:#fff;color:#171719;border:1px solid #ececef;height:100%}
.pay-share-btn[disabled]{opacity:.6;cursor:wait}
.pay-share-menu{position:absolute;right:0;top:calc(100% + 6px);z-index:6;width:min(260px,80vw);background:#fff;border:1px solid #ececef;border-radius:9px;padding:10px;font-size:.85rem;line-height:1.4;color:#3a3a40}
.pay-share-link{width:100%;box-sizing:border-box;padding:8px;border:1px solid #ececef;border-radius:6px;font-size:.8rem;margin:8px 0 6px}
.pay-share-copy{width:100%;border:0;border-radius:9px;font-weight:800;cursor:pointer;padding:10px;background:#F0442E;color:#fff}
</style>
<script>
/* Share = a JPG image of the confirmed payment details + the invoice link.
   The image is drawn in the browser from the success page that the server already confirmed.
   Nothing is downloaded or sent anywhere except through the device share sheet the customer opens. */
(function(){
  function detailsFrom(box, btn){
    var row = function(k){ var el = box.querySelector('.ps-row[data-k="'+k+'"] .ps-v'); return el ? el.textContent.trim() : ''; };
    var dash = function(v){ return v === '—' ? '' : v; };
    var meta = {};
    try { meta = JSON.parse((btn && btn.getAttribute('data-meta')) || '{}') || {}; } catch(e) {}
    return {
      amount: row('Amount').replace(/^Amount\s*/i,''),
      ref: row('Payment ID'),
      utr: dash(row('UTR / RRN')),
      bank: dash(row('Bank')),
      time: dash(row('Paid at')),
      customer: dash(row('Customer')),
      status: 'SUCCESS',
      code: meta.code || '', account: meta.account || '', upi: meta.upi || dash(row('UPI ID / Payee')),
      merchant: meta.merchant || '', phone: meta.phone || '', email: meta.email || ''
    };
  }
  function drawJpg(d){
    return new Promise(function(resolve, reject){
      var W = 1060, H = 1500, PAD = 63;
      var c = document.createElement('canvas'); c.width = W; c.height = H;
      var x = c.getContext('2d');
      if(!x){ reject(new Error('canvas')); return; }
      var dash = function(v){ return v && String(v).trim() ? String(v) : '—'; };
      var fit = function(text, font, maxW){ var s = parseInt(font.match(/(\d+)px/)[1], 10); x.font = font; while(x.measureText(text).width > maxW && s > 16){ s -= 1; x.font = font.replace(/\d+px/, s + 'px'); } };
      x.fillStyle = '#ffffff'; x.fillRect(0, 0, W, H);
      x.fillStyle = '#F0442E'; x.fillRect(0, 0, W, 14);
      // tick
      x.fillStyle = '#16a34a'; x.beginPath(); x.arc(W/2, 118, 60, 0, Math.PI*2); x.fill();
      x.strokeStyle = '#fff'; x.lineWidth = 12; x.lineCap = 'round'; x.lineJoin = 'round';
      x.beginPath(); x.moveTo(W/2-27, 120); x.lineTo(W/2-6, 142); x.lineTo(W/2+30, 94); x.stroke();
      x.textAlign = 'center'; x.fillStyle = '#171719'; x.font = '700 54px Arial, sans-serif';
      x.fillText('Payment Successful!', W/2, 238);
      x.fillStyle = '#16a34a'; x.font = '800 84px Arial, sans-serif';
      x.fillText(d.amount ? ('₹' + d.amount.replace(/^₹/, '')) : '', W/2, 328);
      // rows
      var rows = [['Payment ID', d.ref], ['Status', d.status], ['Paid at', d.time], ['Customer', d.customer], ['Customer code', d.code],
                  ['Account', d.account], ['Bank', d.bank], ['Payee / UPI ID', d.upi], ['UTR / RRN', d.utr]];
      var y = 370; x.strokeStyle = '#ececef'; x.lineWidth = 2;
      rows.forEach(function(r){
        x.beginPath(); x.moveTo(PAD, y); x.lineTo(W-PAD, y); x.stroke();
        x.textAlign = 'left'; x.fillStyle = '#6b6b73'; x.font = '400 25px Arial, sans-serif';
        x.fillText(r[0], PAD, y + 39);
        x.textAlign = 'right'; x.fillStyle = r[0] === 'Status' ? '#16a34a' : '#171719';
        fit(dash(r[1]), '700 25px Arial, sans-serif', W - 2*PAD - 280);
        x.fillText(dash(r[1]), W-PAD, y + 39);
        y += 59;
      });
      x.beginPath(); x.moveTo(PAD, y); x.lineTo(W-PAD, y); x.stroke();
      // ATTENTION box
      var bt = y + 26, bh = 250;
      x.fillStyle = '#fff1ef'; x.strokeStyle = '#F0442E'; x.lineWidth = 2;
      x.beginPath(); x.rect(PAD, bt, W-2*PAD, bh); x.fill(); x.stroke();
      x.fillStyle = '#F0442E'; x.beginPath(); x.moveTo(110, bt+14); x.lineTo(138, bt+62); x.lineTo(82, bt+62); x.closePath(); x.fill();
      x.fillStyle = '#fff'; x.fillRect(108, bt+30, 4, 16); x.beginPath(); x.arc(110, bt+54, 2.6, 0, Math.PI*2); x.fill();
      x.textAlign = 'left'; x.fillStyle = '#cc2e1f'; x.font = '700 31px Arial, sans-serif'; x.fillText('ATTENTION', 158, bt+52);
      var lines = ['Your payment is complete. You will get a Bill/Receipt for this payment.', "Do not send money to anyone in our company's name.",
                   'Do not encourage loans, investment or share-market frauds.', 'If you did not make this payment or are in doubt, contact our helpline.'];
      lines.forEach(function(t, i){
        var ly = bt + 102 + i*40;
        x.fillStyle = '#F0442E'; x.beginPath(); x.arc(109, ly-8, 4.5, 0, Math.PI*2); x.fill();
        x.fillStyle = '#171719'; x.font = '400 24px Arial, sans-serif'; x.fillText(t, 139, ly);
      });
      // note + footer
      var ny = bt + bh + 46;
      x.fillStyle = '#6b6b73'; x.font = '400 22px Arial, sans-serif'; x.fillText('Note: The bill amount is inclusive of applicable GST.', PAD, ny);
      var fy = ny + 50; x.strokeStyle = '#ececef'; x.beginPath(); x.moveTo(PAD, fy); x.lineTo(W-PAD, fy); x.stroke();
      x.fillStyle = '#171719'; x.font = '700 28px Arial, sans-serif'; x.fillText('For Support', PAD, fy + 40);
      var ico = function(path, ix, iy){ x.save(); x.translate(ix, iy); x.scale(1.15, 1.15); x.fillStyle = '#0f1f3d'; x.fill(new Path2D(path)); x.restore(); };
      ico('M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z', PAD, fy + 52);
      ico('M3 5h18a1 1 0 0 1 1 1v.4l-10 6.6L2 6.4V6a1 1 0 0 1 1-1zm19 3.4V18a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V8.4l10 6.6z', PAD, fy + 92);
      x.fillStyle = '#6b6b73'; x.font = '400 23px Arial, sans-serif';
      x.fillText(dash(d.phone), PAD + 55, fy + 80); x.fillText(dash(d.email), PAD + 55, fy + 120);
      x.strokeStyle = '#ececef'; x.beginPath(); x.moveTo(W/2, fy + 30); x.lineTo(W/2, fy + 136); x.stroke();
      x.textAlign = 'right'; x.fillStyle = '#6b6b73'; x.font = '400 22px Arial, sans-serif'; x.fillText('Thank you for your payment.', W-PAD, fy + 44);
      x.fillStyle = '#0f1f3d'; fit(dash(d.merchant), '700 32px Arial, sans-serif', W/2 - PAD - 30); x.fillText(dash(d.merchant), W-PAD, fy + 88);
      x.fillStyle = '#6b6b73'; x.font = '400 21px Arial, sans-serif'; x.fillText('Safe Payments • Secure Business', W-PAD, fy + 124);
      c.toBlob(function(b){ b ? resolve(b) : reject(new Error('jpg')); }, 'image/jpeg', 0.92);
    });
  }
  document.addEventListener('click', function(ev){
    var copyBtn = ev.target.closest && ev.target.closest('.pay-share-copy');
    if(copyBtn){
      var f = copyBtn.parentElement.querySelector('.pay-share-link');
      if(f){
        f.select();
        var done = function(){ copyBtn.textContent = 'Copied'; setTimeout(function(){ copyBtn.textContent = 'Copy link'; }, 1600); };
        if(navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(f.value).then(done, function(){ try{ document.execCommand('copy'); done(); }catch(e){} });
        else { try{ document.execCommand('copy'); done(); }catch(e){} }
      }
      return;
    }
    var btn = ev.target.closest && ev.target.closest('.pay-share-btn');
    if(!btn || btn.disabled) return;
    var menu = btn.parentElement.querySelector('.pay-share-menu');
    var msg = menu.querySelector('.pay-share-msg'), field = menu.querySelector('.pay-share-link'), copy = menu.querySelector('.pay-share-copy');
    var link = new URL(btn.getAttribute('data-invoice') || '', location.href).href;
    var box = btn.closest('.pay-ok') || document;
    var d = detailsFrom(box, btn);
    var text = 'Payment Successful' + (d.amount ? ' - ' + d.amount : '') + (d.ref ? '\nPayment ID: ' + d.ref : '') + '\nInvoice: ' + link;
    var showLink = function(m){
      msg.textContent = m; field.value = link; field.hidden = false; copy.hidden = false; menu.hidden = false;
    };
    menu.hidden = true; field.hidden = true; copy.hidden = true;
    if(!navigator.share){ showLink('Sharing is not available here. Copy the invoice link:'); return; }
    btn.disabled = true;
    drawJpg(d).then(function(blob){
      var file = new File([blob], (d.ref ? d.ref + '-' : '') + 'payment-success.jpg', {type: 'image/jpeg'});
      if(navigator.canShare && navigator.canShare({files: [file]})){
        // The link lives only in the caption (text) shown under the image; a separate `url`
        // field would make some apps print the link twice.
        return navigator.share({title: 'Payment Successful', text: text, files: [file]});
      }
      // Device cannot share image files: share the same caption (with the invoice link) only.
      return navigator.share({title: 'Payment Successful', text: text});
    }).catch(function(err){
      if(err && err.name === 'AbortError') return;
      showLink('Could not open sharing. Copy the invoice link:');
    }).then(function(){ btn.disabled = false; });
  });
})();
</script>
<?php endif; ?>
