<?php include __DIR__.'/_super_head.php'; ?>
<?php
/**
 * Required: $withdrawals, $csrfToken, $wdTabs, $wdTab, $wdCounts, $detail. Optional: $withdrawalReady
 * The full account number is revealed only on the detail screen, after an audited "Reveal" click.
 */
$WD = \App\WithdrawalRequestService::class;
$money = static fn($v): string => '₹'.number_format((float)$v, 2);
$when = static fn($v): string => $v ? \BankSmsService::formatLocal((string)$v) : '—';
$bad = ['REJECTED_BY_ADMIN', 'REJECTED_BY_SUPER_ADMIN', 'CANCELLED', 'PAYOUT_FAILED'];
$statusColor = static fn(string $s): string => in_array($s, ['REJECTED_BY_ADMIN', 'REJECTED_BY_SUPER_ADMIN', 'CANCELLED', 'PAYOUT_FAILED'], true) ? '#b01818' : (in_array($s, ['COMPLETED', 'REFUNDED'], true) ? '#087d31' : '#a36a00');
?>
<style>
/* Withdrawal Requests: centred card, compact tabs, phone-friendly rows (display only) */
.wd-wrap{max-width:1040px;margin:0 auto}
.wd-wrap .sa-panel h1{margin:0 0 6px;font-size:1.6rem}
.wd-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0 14px}
.wd-tab{display:inline-block;padding:8px 14px;border-radius:999px;border:1px solid #e1e1e6;background:#fff;color:#171719;font-size:.85rem;font-weight:700;text-decoration:none;white-space:nowrap}
.wd-tab.on{border-color:transparent;background:linear-gradient(90deg,var(--brand-red),var(--brand-orange));color:#fff}
.wd-btn{display:inline-block;padding:8px 14px;border:0;border-radius:9px;background:linear-gradient(90deg,var(--brand-red),var(--brand-orange));color:#fff;font:inherit;font-size:.85rem;font-weight:800;text-decoration:none;white-space:nowrap;cursor:pointer}
.wd-table{width:100%;border-collapse:collapse}
.wd-table th{padding:10px 8px;text-align:left;font-size:.8rem;background:#f5f6f8;white-space:nowrap}
.wd-table td{padding:10px 8px;font-size:.86rem;vertical-align:top;border-top:1px solid #ececef}
.wd-table td.mono{word-break:break-all}
.wd-table td.act{white-space:nowrap}
.wd-kv{width:100%;border-collapse:collapse}
.wd-kv th{width:30%;text-align:left;background:#f5f6f8;padding:10px;font-size:.84rem;vertical-align:top}
.wd-kv td{padding:10px;border-top:1px solid #ececef;word-break:break-word}
.wd-kv th{border-top:1px solid #ececef}
.wd-actions .sa-inline{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:8px 0}
.wd-actions input:not([type=checkbox]){flex:1 1 220px;min-width:0}
@media(max-width:900px){
  .wd-wrap .sa-panel{padding:14px}
  .wd-table thead{display:none}
  .wd-table,.wd-table tbody,.wd-table tr{display:block;width:100%}
  .wd-table tr{border:1px solid #ececef;border-radius:12px;padding:6px 12px;margin:0 0 12px;background:#fff}
  .wd-table td{display:flex;justify-content:space-between;gap:12px;border:0;padding:6px 0;text-align:right}
  .wd-table td::before{content:attr(data-label);flex:0 0 40%;font-weight:700;color:#6b6b73;text-align:left}
  .wd-table td.act{justify-content:stretch}
  .wd-table td.act::before{display:none}
  .wd-table td.act .wd-btn{display:block;width:100%;text-align:center}
  .wd-table td.empty{display:block;text-align:left}
  .wd-table td.empty::before{display:none}
  .wd-kv,.wd-kv tbody,.wd-kv tr,.wd-kv th,.wd-kv td{display:block;width:100%}
  .wd-kv th{border-top:1px solid #ececef;padding:8px 10px 2px;background:#f5f6f8}
  .wd-kv td{border-top:0;padding:2px 10px 10px}
  .wd-actions .sa-inline{flex-direction:column;align-items:stretch}
  .wd-actions input:not([type=checkbox]){flex:0 0 auto;width:100%}
  .wd-actions .wd-btn{width:100%}
}
</style>
<div class="wd-wrap">
<div class="sa-panel">
    <h1>Withdrawal Requests</h1>
    <?php if (isset($withdrawalReady) && !$withdrawalReady): ?>
    <div class="sa-error"><b>Not set up yet.</b> Run <code>php bin/migrate_withdrawal_workflow.php</code> once, then reload this page.</div>
    <?php elseif (!empty($detail)): ?>
    <?php $d = $detail; $st = (string)$d['status']; $post = static fn(string $act): string => url('/super-admin/withdrawal-requests/'.$d['id'].'/'.$act); ?>
    <p><a href="<?=e(url('/super-admin/withdrawal-requests'))?>">&larr; Back to requests</a></p>
    <h2 style="word-break:break-all"><?=e((string)$d['request_ref'])?><br><small style="color:<?=e($statusColor($st))?>"><?=e($st)?></small></h2>
    <table class="wd-kv">
        <tr><th>Customer</th><td><?=e((string)$d['customer_name'])?> &middot; ID <?=e((string)$d['customer_id'])?> &middot; Code <?=e((string)$d['customer_code'])?></td></tr>
        <tr><th>Company</th><td><?=e((string)$d['company_name'])?></td></tr>
        <tr><th>Requested amount</th><td><b><?=e($money($d['amount']))?></b></td></tr>
        <tr><th>Wallet</th><td>Original <?=e($money($d['wallet_original']))?><br>Available <?=e($money($d['wallet_available']))?><br>Pending withdrawal <?=e($money($d['wallet_pending']))?><br>Withdrawn <?=e($money($d['wallet_withdrawn']))?><br><small>Available before this request: <?=e($money($d['available_before']))?></small></td></tr>
        <tr><th>Account holder</th><td><?=e((string)$d['account_holder_name'])?> (<?=e(ucfirst(strtolower((string)$d['account_type'])))?>)</td></tr>
        <tr><th>Bank account number</th><td>
            <?php if (isset($d['account_number'])): ?><span class="mono"><b><?=e((string)$d['account_number'])?></b></span> <small>(revealed and logged)</small>
            <?php else: ?><span class="mono"><?=e((string)$d['account_masked'])?></span>
            <form method="post" action="<?=e(url('/super-admin/withdrawal-requests/'.$d['id'].'/reveal'))?>" style="margin-top:8px"><input type="hidden" name="_csrf" value="<?=e($csrfToken)?>"><button class="wd-btn" type="submit">Reveal full number</button></form>
            <?php endif; ?></td></tr>
        <tr><th>Bank / IFSC</th><td><?=e((string)$d['bank_name'])?> &middot; <span class="mono"><?=e((string)$d['ifsc'])?></span></td></tr>
        <tr><th>Branch</th><td><?=e((string)$d['branch_name'])?><br><small><?=e((string)$d['branch_address'])?></small></td></tr>
        <tr><th>Mobile / Email</th><td><?=e((string)($d['mobile'] ?? '—'))?><br><?=e((string)($d['email'] ?? '—'))?></td></tr>
        <tr><th>Admin approval</th><td><?=e((string)($d['admin_user'] ?? '—'))?> &middot; <?=e($when($d['admin_approved_at'] ?? null))?><br><small>Remarks: <?=e((string)($d['admin_remarks'] ?? '—'))?></small></td></tr>
        <tr><th>Super Admin</th><td><?=e((string)($d['super_admin_user'] ?? '—'))?> &middot; <?=e($when($d['super_approved_at'] ?? null))?><br><small>Remarks: <?=e((string)($d['super_remarks'] ?? '—'))?></small></td></tr>
        <?php if (!empty($d['bank_utr'])): ?><tr><th>Bank UTR / RRN</th><td class="mono"><b><?=e((string)$d['bank_utr'])?></b> &middot; <?=e($when($d['payout_at'] ?? null))?></td></tr><?php endif; ?>
        <?php if (!empty($d['rejection_reason'])): ?><tr><th>Reason</th><td><?=e((string)$d['rejection_reason'])?></td></tr><?php endif; ?>
    </table>

    <div class="wd-actions">
    <?php if ($st === $WD::PENDING_SUPER): ?>
    <h3>Final decision</h3>
    <form method="post" action="<?=e($post('approve'))?>" class="sa-inline"><input type="hidden" name="_csrf" value="<?=e($csrfToken)?>"><input name="remarks" placeholder="Final approval remarks (optional)" maxlength="500"><button class="wd-btn" type="submit">FINAL APPROVE</button></form>
    <form method="post" action="<?=e($post('reject'))?>" class="sa-inline"><input type="hidden" name="_csrf" value="<?=e($csrfToken)?>"><input name="reason" placeholder="Rejection reason (required)" maxlength="500" required><button class="wd-btn" type="submit">REJECT AND RETURN AMOUNT</button></form>
    <?php elseif ($st === $WD::PROCESSING): ?>
    <h3>Bank payout</h3>
    <p class="sa-note">Transfer the money in the bank portal yourself. Enter the UTR only after the bank has confirmed the transfer.</p>
    <form method="post" action="<?=e($post('complete'))?>" class="sa-inline"><input type="hidden" name="_csrf" value="<?=e($csrfToken)?>"><input name="bank_utr" placeholder="Bank UTR / RRN" maxlength="120" required><input name="note" placeholder="Note (optional)" maxlength="400"><button class="wd-btn" type="submit">MARK COMPLETED</button></form>
    <form method="post" action="<?=e($post('payout-failed'))?>" class="sa-inline"><input type="hidden" name="_csrf" value="<?=e($csrfToken)?>"><input name="reason" placeholder="Why the payout failed (required)" maxlength="500" required><button class="wd-btn" type="submit">PAYOUT FAILED</button></form>
    <?php elseif ($st === $WD::PAYOUT_FAILED): ?>
    <h3>Payout failed: review</h3>
    <form method="post" action="<?=e($post('retry'))?>" class="sa-inline"><input type="hidden" name="_csrf" value="<?=e($csrfToken)?>"><input name="note" placeholder="Note (optional)" maxlength="400"><button class="wd-btn" type="submit">RETRY PAYOUT</button></form>
    <form method="post" action="<?=e($post('refund'))?>" class="sa-inline"><input type="hidden" name="_csrf" value="<?=e($csrfToken)?>"><input name="reason" placeholder="Refund reason (required)" maxlength="500" required>
        <label><input type="checkbox" name="confirm_not_paid" value="1" required> I confirmed the money did NOT reach the bank account</label><button class="wd-btn" type="submit">REFUND TO WALLET</button></form>
    <?php endif; ?>
    </div>

    <h3>Approval history</h3>
    <table class="wd-table">
        <thead><tr><th>When</th><th>From</th><th>To</th><th>By</th><th>Remarks</th></tr></thead>
        <tbody>
        <?php foreach ($d['history'] as $h): ?>
        <tr><td data-label="When"><?=e($when($h['created_at']))?></td><td data-label="From"><?=e((string)($h['from_status'] ?? '—'))?></td><td data-label="To"><?=e((string)$h['to_status'])?></td><td data-label="By"><?=e((string)$h['actor_role'])?> <?=e((string)$h['actor'])?></td><td data-label="Remarks"><?=e((string)($h['remarks'] ?? ''))?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <h3>Wallet ledger entries</h3>
    <table class="wd-table">
        <thead><tr><th>When</th><th>Entry</th><th>Amount</th><th>Available after</th><th>Note</th></tr></thead>
        <tbody>
        <?php foreach ($d['ledger'] as $l): ?>
        <tr><td data-label="When"><?=e($when($l['created_at']))?></td><td data-label="Entry"><?=e((string)$l['entry_type'])?></td><td data-label="Amount"><?=e($money($l['amount']))?></td><td data-label="Available after"><?=e($money($l['available_after']))?></td><td data-label="Note"><?=e((string)($l['note'] ?? ''))?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="sa-note">Customer withdrawal requests that the Admin has already approved. Give the final approval here, then transfer the money in the bank portal and enter the UTR. Never store a bank portal password, OTP or PIN. Bank details are masked until you reveal them.</p>
    <nav class="wd-tabs">
        <?php foreach ($wdTabs as $k => $label): ?>
        <a class="wd-tab<?=$k === $wdTab ? ' on' : ''?>" href="<?=e(url('/super-admin/withdrawal-requests?tab='.$k))?>"><?=e($label)?><?php if ($k === 'final' && ($wdCounts[$WD::PENDING_SUPER]['count'] ?? 0) > 0): ?> (<?=e((string)$wdCounts[$WD::PENDING_SUPER]['count'])?>)<?php endif; ?></a>
        <?php endforeach; ?>
    </nav>
    <table class="wd-table">
        <thead>
            <tr><th>Request Date</th><th>Request ID</th><th>Customer</th><th>Amount</th><th>Company</th><th>Bank Details</th><th>Admin Approval</th><th>Status</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php foreach ($withdrawals as $r): ?>
            <tr>
                <td data-label="Request Date"><?=e(Portal::when((string)$r['requested_at']))?></td>
                <td data-label="Request ID" class="mono"><?=e((string)$r['request_ref'])?></td>
                <td data-label="Customer"><?=e((string)$r['customer_name'])?><br><small>ID <?=e((string)$r['customer_id'])?> &middot; <?=e((string)$r['customer_code'])?></small></td>
                <td data-label="Amount"><b><?=e($money($r['amount']))?></b></td>
                <td data-label="Company"><?=e((string)$r['company_name'])?></td>
                <td data-label="Bank Details"><?=e((string)$r['bank_name'])?><br><small><?=e((string)$r['account_masked'])?> &middot; <?=e((string)$r['ifsc'])?></small></td>
                <td data-label="Admin Approval"><?=e((string)($r['admin_user'] ?? '—'))?><br><small><?=e($when($r['admin_approved_at'] ?? null))?></small></td>
                <td data-label="Status" style="color:<?=e($statusColor((string)$r['status']))?>;font-weight:700"><?=e(str_replace('_', ' ', (string)$r['status']))?><?php if (!empty($r['bank_utr'])): ?><br><small>UTR: <?=e((string)$r['bank_utr'])?></small><?php endif; ?></td>
                <td class="act"><a class="wd-btn" href="<?=e(url('/super-admin/withdrawal-requests/'.$r['id']))?>"><?=$r['status'] === $WD::PENDING_SUPER ? 'Review' : 'View'?></a></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($withdrawals === []): ?>
            <tr><td colspan="9" class="empty" style="color:#6b6b73">No withdrawal requests here.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
</div>
<?php include __DIR__.'/_super_foot.php'; ?>
