<?php include __DIR__.'/_super_head.php'; ?>
<?php /** Required: $withdrawals, $csrfToken. Optional: $withdrawalReady (false until database/migrate_withdrawal_requests_v1.sql has been run) */ ?>
<h1>Withdrawal Requests</h1>
<div class="sa-panel">
    <p class="sa-note">Customer withdrawal requests for manual bank transfer. Never store a bank portal password, OTP or PIN here. The full account number is shown on this screen only.</p>
    <?php if (isset($withdrawalReady) && !$withdrawalReady): ?>
    <div class="sa-error"><b>Not set up yet.</b> The table <code>withdrawal_requests_v1</code> does not exist. Run <code>database/migrate_withdrawal_requests_v1.sql</code> once, then reload this page.</div>
    <?php else: ?>
    <div class="sa-table-wrap scroll">
        <table class="sa-table">
            <thead>
                <tr><th>Date</th><th>Request</th><th>Customer</th><th>Amount</th><th>Company</th><th>Bank Details</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
            <?php foreach ($withdrawals as $r): ?>
                <tr>
                    <td><?=e(Portal::when((string)$r['requested_at']))?></td>
                    <td class="mono"><?=e((string)$r['request_ref'])?></td>
                    <td><?=e((string)$r['customer_code'])?><br><?=e((string)$r['customer_name'])?></td>
                    <td><b>₹<?=number_format((float)$r['amount'], 2)?></b><br><small>Before: ₹<?=number_format((float)$r['available_before'], 2)?></small></td>
                    <td><?=e((string)$r['company_name'])?><br><small><?=e((string)$r['account_holder_name'])?> (<?=e(ucfirst(strtolower((string)$r['account_type'])))?>)</small></td>
                    <td>
                        <b><?=e((string)$r['bank_name'])?></b><br>
                        A/C: <span class="mono"><?=e((string)$r['account_number'])?></span><br>
                        IFSC: <span class="mono"><?=e((string)$r['ifsc'])?></span><br>
                        <?=e((string)$r['branch_name'])?><br>
                        <small><?=e((string)$r['branch_address'])?></small>
                        <?php if (!empty($r['mobile']) || !empty($r['email'])): ?><br><small><?=e(trim((string)($r['mobile'] ?? '').' '.(string)($r['email'] ?? '')))?></small><?php endif; ?>
                    </td>
                    <td>
                        <?=e((string)$r['status'])?>
                        <?php if (!empty($r['bank_utr'])): ?><br><small>UTR: <?=e((string)$r['bank_utr'])?></small><?php endif; ?>
                        <?php if (!empty($r['admin_note'])): ?><br><small><?=e((string)$r['admin_note'])?></small><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['status'] === 'REQUESTED'): ?>
                        <form method="post" action="<?=e(url('/super-admin/withdrawal-requests/'.$r['id'].'/processing'))?>">
                            <input type="hidden" name="_csrf" value="<?=e($csrfToken)?>">
                            <button class="sa-btn" type="submit">PROCESSING</button>
                        </form>
                        <?php endif; ?>
                        <?php if (in_array($r['status'], ['REQUESTED', 'PROCESSING'], true)): ?>
                        <form method="post" action="<?=e(url('/super-admin/withdrawal-requests/'.$r['id'].'/paid'))?>" class="sa-inline">
                            <input type="hidden" name="_csrf" value="<?=e($csrfToken)?>">
                            <input name="bank_utr" placeholder="Bank UTR / Ref" maxlength="120" required>
                            <input name="admin_note" placeholder="Note (optional)" maxlength="500">
                            <button class="sa-btn" type="submit">MARK PAID</button>
                        </form>
                        <form method="post" action="<?=e(url('/super-admin/withdrawal-requests/'.$r['id'].'/reject'))?>" class="sa-inline">
                            <input type="hidden" name="_csrf" value="<?=e($csrfToken)?>">
                            <input name="admin_note" placeholder="Reject reason" maxlength="500" required>
                            <button class="sa-btn" type="submit">REJECT</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($withdrawals === []): ?>
                <tr><td colspan="8" style="text-align:left;color:#6b6b73">No withdrawal requests yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php include __DIR__.'/_super_foot.php'; ?>
