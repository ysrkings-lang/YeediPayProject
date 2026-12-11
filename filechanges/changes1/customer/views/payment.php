<?php if (empty($embed)) include __DIR__.'/_head.php'; ?>
<?php
if (empty($form_action)) $form_action = url('/p/'.$c['code'].'/start');
$show_top_dashboard = false;
$presets = TransactionService::PUBLIC_PAY_AMOUNTS;
$hide_pay_extras = true;
$footer_link = null;
$pay_video_url = '';
$payVideos = array_merge(glob(YEEDIPAY_ROOT.'/video/*.mp4') ?: [], glob(YEEDIPAY_ROOT.'/video/*.MP4') ?: []);
if ($payVideos) {
    usort($payVideos, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
    $pay_video_url = url('/video/'.rawurlencode(basename($payVideos[0])));
}
$publicPayPage = empty($embed);
?>
<?php if ($publicPayPage): ?><div class="pay-public-layout"><?php endif; ?>
<style>
/* Compact payment page (display only) */
body.pay-dark .wrap{max-width:480px;padding:10px 12px 14px}
body.pay-dark .brand-lockup{margin:2px auto 6px}
body.pay-dark .brand-lockup img{width:min(190px,60%)}
.pay-public-layout{padding:0 0 8px}
.pay-public-layout .pay-stage{padding:0;gap:0;display:block!important}
.pay-public-layout .pay-stage-main,.pay-public-layout .pay{max-width:480px}
.pay-public-layout .pay{padding:14px}
.pay .pu-head{margin:0 0 8px}
.pay .pu-head img{height:30px;max-width:80px}
.pay .pu-card{padding:10px 12px;margin:8px 0}
.pay .pu-card-title{margin:0 0 4px}
.pay .pay-lim{margin:0 0 4px!important}
.pay .pay-lab{margin:6px 0}
.pay .pay-lab input{padding:8px 10px}
.pay .pay-inr{font-size:1.45rem;margin:2px 0 6px}
.pay .pay-chips{gap:6px;margin-bottom:4px}
.pay button.pay-chip{padding:8px 2px}
.pay .pay-pending{margin:8px 0;padding:8px 12px}
.pay .pu-warn{margin:8px 0;padding:8px 12px}
.pay .pu-warn-title{margin:0 0 5px}
.pay .pu-warn--done .pu-warn-list li{margin:0 0 4px}
.pay .pu-warn--done .pu-warn-list{font-size:.84rem;line-height:1.35}
.pay .pay-qrwrap{margin:8px auto!important;padding:8px!important}
.pay-help{gap:28px!important;margin:10px 0 4px!important}
.pay-help-btn{width:48px!important;height:48px!important}
.pay-help-btn svg{width:26px;height:26px}
.pay-help-sep{height:40px!important}
@media(max-width:640px){.pay-public-layout .pay-chips,.pay .pay-chips{grid-template-columns:repeat(4,minmax(0,1fr))}.pay button.pay-chip{font-size:.72rem}}
@media(max-width:480px){body.pay-dark .wrap{padding:8px 10px 12px}.pay-public-layout .pay{padding:12px}}
</style>
<div class="pay-stage">
<div class="pay-stage-main">
<?php include __DIR__.'/_payment_start.php'; ?>
</div>
</div>
<?php if ($publicPayPage):
    $support = customer_support_contacts((array)$c);
    $waText = 'Hello, I need help with my payment. Merchant ID: '.strtoupper((string)($c['code'] ?? '')).'.';
    $waLink = $support['wa_digits'] !== null ? 'https://wa.me/'.$support['wa_digits'].'?text='.rawurlencode($waText) : '';
    $emailLink = $support['email'] !== null ? 'mailto:'.$support['email'] : '';
?>
<div class="pay-help" aria-label="Support">
    <?php if ($waLink !== ''): ?>
    <a class="pay-help-btn pay-help-wa" href="<?=e($waLink)?>" target="_blank" rel="noopener noreferrer" aria-label="WhatsApp support">
        <svg viewBox="0 0 24 24" width="34" height="34"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.435 9.884-9.881 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>
    </a>
    <?php endif; ?>
    <?php if ($waLink !== '' && $emailLink !== ''): ?><span class="pay-help-sep" aria-hidden="true"></span><?php endif; ?>
    <?php if ($emailLink !== ''): ?>
    <a class="pay-help-btn pay-help-mail" href="<?=e($emailLink)?>" aria-label="Email support">
        <svg viewBox="0 0 24 24" width="34" height="34"><path fill="currentColor" d="M3 5h18a1 1 0 0 1 1 1v.4l-10 6.6L2 6.4V6a1 1 0 0 1 1-1zm19 3.4V18a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V8.4l10 6.6z"/></svg>
    </a>
    <?php endif; ?>
</div>
<style>
.pay-help{display:flex;align-items:center;justify-content:center;gap:34px;margin:22px 0 10px}
.pay-help-btn{width:68px;height:68px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;text-decoration:none;box-shadow:0 6px 16px rgba(23,23,25,.12)}
.pay-help-wa{background:#16a34a}
.pay-help-mail{background:#F0442E}
.pay-help-sep{width:1px;height:62px;background:#d9d9de}
</style>
</div>
<?php endif; ?>
<?php if (!$publicPayPage): ?>
<style>
.pay-stage-main{min-width:0}
.pay-side-title{margin:0 0 4px;color:#171719;font-size:1.7rem;font-weight:800;line-height:1.2}
.pay-steps{position:fixed;left:max(24px,6vw);top:50%;transform:translateY(-50%);z-index:20;display:flex;flex-direction:column;align-items:flex-start;gap:16px;color:#171719;font-weight:700;font-size:1.35rem;line-height:1.35;max-width:280px}
.pay-steps-icon{width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,#F0442E,#FFA500);display:inline-flex;align-items:center;justify-content:center;border:0;padding:0;cursor:pointer}
.pay-steps-icon[aria-pressed="true"]{outline:3px solid #F0442E}
.pay-side{position:fixed;right:max(24px,4vw);top:50%;transform:translateY(-50%);z-index:20;width:min(360px,30vw)}
.pay-side .pay-side-title{text-align:center;margin-bottom:12px}
.pay-video{display:block;width:100%;margin:0;border-radius:12px;background:#000}
.pay-video-note{margin:14px 0 0;color:#171719;font-weight:700;font-size:1.05rem;line-height:1.45;text-align:center}
@media(max-width:1200px){
  body:not(.yp) .pay-stage{display:flex;flex-direction:column;gap:18px;max-width:430px;margin:0 auto}
  body:not(.yp) .pay-steps,body:not(.yp) .pay-side{position:static;top:auto;right:auto;bottom:auto;left:auto;transform:none;width:100%;max-width:none;margin:0;z-index:auto}
  .pay-steps{font-size:1.05rem;gap:10px}
  .pay-side-title{font-size:1.35rem}
  .pay-side .pay-side-title{text-align:left;margin-bottom:10px}
  .pay-video{width:100%;height:auto;max-height:240px;object-fit:contain}
  .pay-video-note{font-size:.95rem}
}
@media(max-width:640px){
  .pay-steps{font-size:.98rem}
  .pay-inr{font-size:1.35rem}
  .pay-title{font-size:1.2rem}
  .pay-chips{grid-template-columns:repeat(2,minmax(0,1fr))}
  .pay-invoice-actions{flex-direction:column}
  .pay-share-box{flex:1 1 auto;width:100%}
  .qrbox,.pay-qrwrap{max-width:100%}
  .qrbox canvas,.qrbox img:not(.qr-brand){width:100% !important;height:auto !important}
}
</style>
<?php endif; ?>
<script>
(function(){
  var btn=document.getElementById('paySoundBtn');
  if(!btn) return;
  var video=document.querySelector('.pay-video');
  function setPlaying(on){
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    btn.setAttribute('aria-label', on ? 'Stop payment guide' : 'Play payment guide');
  }
  if(video){
    video.addEventListener('play', function(){ setPlaying(true); });
    video.addEventListener('pause', function(){ setPlaying(false); });
    video.addEventListener('ended', function(){ setPlaying(false); });
    btn.addEventListener('click', function(){
      if(!video.paused && !video.ended){ video.pause(); return; }
      video.muted=false;
      video.volume=1;
      var play=video.play();
      if(play && play.catch) play.catch(function(){ setPlaying(false); });
    });
    return;
  }
  var playing=false;
  var steps='Step 1: Enter amount. Step 2: Generate QR. Step 3: Scan and pay. Step 4: Wait here. Payment confirmation is automatic. Do not pay twice.';
  btn.addEventListener('click', function(){
    if(playing){
      playing=false;
      if(window.speechSynthesis) speechSynthesis.cancel();
      setPlaying(false);
      return;
    }
    playing=true;
    setPlaying(true);
    if(!window.speechSynthesis){ playing=false; setPlaying(false); return; }
    var voice=new SpeechSynthesisUtterance(steps);
    voice.lang='en-IN';
    voice.rate=0.95;
    voice.onend=function(){ playing=false; setPlaying(false); };
    voice.onerror=function(){ playing=false; setPlaying(false); };
    speechSynthesis.cancel();
    speechSynthesis.speak(voice);
  });
})();
</script>
<?php if (empty($embed)) include __DIR__.'/_foot.php'; ?>
