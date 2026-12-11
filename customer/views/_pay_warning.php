<?php
/** Attention box (English + Telugu). $warn_variant: 'pay' (before paying, default) or 'done' (after a successful payment). */
$warn_variant = $warn_variant ?? 'pay';
// The pay page uses the same red ATTENTION box (no tick-box) as the success page.
$warn_is_pay = ($warn_variant === 'pay');
if ($warn_is_pay) $warn_variant = 'done';
$helpline = $warn_is_pay ? '' : trim((string)(customer_support_contacts((array)($c ?? []))['email'] ?? ''));
?>
<section class="pu-warn<?=$warn_variant === 'done' ? ' pu-warn--done' : ''?><?=$warn_is_pay ? ' pu-warn--pay' : ''?>" aria-label="Attention">
    <h2 class="pu-warn-title"><span class="pu-warn-ic" aria-hidden="true"><?php if ($warn_variant === 'done' && !$warn_is_pay): ?><svg viewBox="0 0 24 24" width="30" height="30"><path d="M12 3 1.8 20.5h20.4z" fill="#F0442E" stroke="#F0442E" stroke-width="2" stroke-linejoin="round"/><path d="M12 9.5v5" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/><circle cx="12" cy="17.6" r="1.2" fill="#fff"/></svg><?php else: ?>!<?php endif; ?></span> ATTENTION</h2>
    <ul class="pu-warn-list">
    <?php if ($warn_variant === 'done'): ?>
        <?php if ($warn_is_pay): ?>
        <li>After successful payment, a Bill/Receipt will be generated.</li>
        <?php else: ?>
        <li>Your payment is complete. You will get a Bill/Receipt for this payment.</li>
        <?php endif; ?>
        <li>Do not send money to anyone in our company's name.</li>
        <li>Do not encourage loan, investment or share-market fraud.</li>
        <li>If you did not make this payment or are in doubt, contact our helpline<?=$helpline !== '' ? ' ('.e($helpline).')' : ''?>.</li>
    <?php else: ?>
        <li>Do not encourage loan, investment or share-market fraud.</li>
        <li>Do not send money to anyone in our company's name.</li>
        <li>You will get a Bill/Receipt for your payment.</li>
        <li>If in doubt, contact our helpline<?=$helpline !== '' ? ' ('.e($helpline).')' : ''?>.</li>
        <li>Verify the UPI ID, name and amount before paying.</li>
    <?php endif; ?>
    </ul>
    <?php if ($warn_variant === 'pay'): ?>
    <label class="pu-ack"><input type="checkbox" id="puAck"> <span>I have read and understood the above warning.</span></label>
    <?php endif; ?>
</section>
