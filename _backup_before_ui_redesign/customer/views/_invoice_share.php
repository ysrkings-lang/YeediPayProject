<?php $invoiceHref = (string)($invoiceHref ?? ''); ?>
<div class="pay-share-box">
    <button type="button" class="pay-share-btn" data-invoice="<?=e($invoiceHref)?>">Share</button>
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
  function detailsFrom(box){
    var txt = function(sel){ var el = box.querySelector(sel); return el ? el.textContent.trim() : ''; };
    var para = function(prefix){
      var ps = box.querySelectorAll('p');
      for(var i=0;i<ps.length;i++){ var t = ps[i].textContent.trim(); if(t.indexOf(prefix)===0) return t.slice(prefix.length).trim(); }
      return '';
    };
    return {
      amount: txt('.pay-inr').replace(/^Amount\s*/i,''),
      ref: para('Payment ID:'),
      utr: para('UTR:'),
      bank: para('Bank:'),
      time: para('Time:'),
      status: txt('.paid-mark') || 'PAID'
    };
  }
  function drawJpg(d){
    return new Promise(function(resolve, reject){
      var W = 900, rows = [['Payment ID', d.ref], ['Status', d.status]];
      if(d.utr) rows.push(['UTR / RRN', d.utr]);
      if(d.bank) rows.push(['Bank', d.bank]);
      if(d.time) rows.push(['Date & time', d.time]);
      var H = 560 + rows.length * 96;
      var c = document.createElement('canvas'); c.width = W; c.height = H;
      var x = c.getContext('2d');
      if(!x){ reject(new Error('canvas')); return; }
      x.fillStyle = '#ffffff'; x.fillRect(0, 0, W, H);
      x.fillStyle = '#F0442E'; x.fillRect(0, 0, W, 14);
      x.fillStyle = '#16a34a'; x.beginPath(); x.arc(W/2, 150, 62, 0, Math.PI*2); x.fill();
      x.strokeStyle = '#fff'; x.lineWidth = 12; x.lineCap = 'round'; x.lineJoin = 'round';
      x.beginPath(); x.moveTo(W/2-28, 152); x.lineTo(W/2-6, 176); x.lineTo(W/2+32, 124); x.stroke();
      x.textAlign = 'center'; x.fillStyle = '#171719'; x.font = '700 50px Arial, sans-serif';
      x.fillText('Payment Successful!', W/2, 290);
      x.fillStyle = '#16a34a'; x.font = '800 78px Arial, sans-serif';
      x.fillText(d.amount ? ('₹' + d.amount.replace(/^₹/, '')) : '', W/2, 395);
      var y = 470;
      x.strokeStyle = '#ececef'; x.lineWidth = 2;
      rows.forEach(function(r){
        x.beginPath(); x.moveTo(60, y); x.lineTo(W-60, y); x.stroke();
        x.textAlign = 'left'; x.fillStyle = '#6b6b73'; x.font = '400 30px Arial, sans-serif';
        x.fillText(r[0], 60, y + 58);
        x.textAlign = 'right'; x.fillStyle = r[0] === 'Status' ? '#16a34a' : '#171719'; x.font = '700 32px Arial, sans-serif';
        var v = r[1], maxW = W - 120 - 250;
        while(x.measureText(v).width > maxW && v.length > 4) v = v.slice(0, -2);
        x.fillText(v === r[1] ? v : v + '…', W-60, y + 58);
        y += 96;
      });
      x.textAlign = 'center'; x.fillStyle = '#6b6b73'; x.font = '400 24px Arial, sans-serif';
      x.fillText('Bill amount is inclusive of applicable GST.', W/2, H - 54);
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
    var d = detailsFrom(box);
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
