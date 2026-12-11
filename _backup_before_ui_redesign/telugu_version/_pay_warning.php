<?php
/** Attention box (English + Telugu). $warn_variant: 'pay' (before paying, default) or 'done' (after a successful payment). */
$warn_variant = $warn_variant ?? 'pay';
$helpline = trim((string)($warn_helpline ?? ''));
?>
<section class="pu-warn" aria-label="Attention">
    <h2 class="pu-warn-title"><span class="pu-warn-ic" aria-hidden="true">!</span> ATTENTION / <span lang="te">ముఖ్య గమనిక</span></h2>
    <ul class="pu-warn-list">
    <?php if ($warn_variant === 'done'): ?>
        <li>Your payment is complete. You will get a Bill/Receipt for this payment.<small lang="te">మీ పేమెంట్ పూర్తయ్యింది. ఈ పేమెంట్‌కు మీకు బిల్/రసీదు అందుతుంది.</small></li>
        <li>Do not send money to anyone in our company's name.<small lang="te">మా కంపెనీ పేరుతో ఎవరికీ డబ్బు పంపవద్దు.</small></li>
        <li>Do not encourage loan, investment or share-market fraud.<small lang="te">లోన్, పెట్టుబడి లేదా షేర్ మార్కెట్ మోసాలను ప్రోత్సహించవద్దు.</small></li>
        <li>If you did not make this payment or are in doubt, contact our helpline<?=$helpline !== '' ? ' ('.e($helpline).')' : ''?>.<small lang="te">ఈ పేమెంట్ మీరు చేయకపోతే లేదా సందేహం ఉంటే మా హెల్ప్‌లైన్‌ను సంప్రదించండి.</small></li>
    <?php else: ?>
        <li>Do not encourage loan, investment or share-market fraud.<small lang="te">లోన్, పెట్టుబడి లేదా షేర్ మార్కెట్ మోసాలను ప్రోత్సహించవద్దు.</small></li>
        <li>Do not send money to anyone in our company's name.<small lang="te">మా కంపెనీ పేరుతో ఎవరికీ డబ్బు పంపవద్దు.</small></li>
        <li>You will get a Bill/Receipt for your payment.<small lang="te">మీ పేమెంట్‌కు మీకు బిల్/రసీదు అందుతుంది.</small></li>
        <li>If in doubt, contact our helpline<?=$helpline !== '' ? ' ('.e($helpline).')' : ''?>.<small lang="te">సందేహం ఉంటే మా హెల్ప్‌లైన్‌ను సంప్రదించండి.</small></li>
        <li>Verify the UPI ID, name and amount before paying.<small lang="te">చెల్లించే ముందు UPI ID, పేరు మరియు మొత్తాన్ని సరిచూసుకోండి.</small></li>
    <?php endif; ?>
    </ul>
    <?php if ($warn_variant === 'pay'): ?>
    <label class="pu-ack"><input type="checkbox" id="puAck"> <span>I have read and understood the above warning.<small lang="te">పై హెచ్చరికను చదివి అర్థం చేసుకున్నాను.</small></span></label>
    <?php endif; ?>
</section>
