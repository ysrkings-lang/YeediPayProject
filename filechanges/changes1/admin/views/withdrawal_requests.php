<?php
include __DIR__.'/_head.php';
/**
 * Required: $wdReady, $tabs, $tab, $rows, $totals, $daily, $detail
 * Bank details are masked here; the full account number is revealed only on the Super Admin screen.
 */
$S = \App\WithdrawalRequestService::class;
$cls = static fn(string $s): string => match ($s) {
    'COMPLETED', 'REFUNDED' => 'ok', 'REJECTED_BY_ADMIN', 'REJECTED_BY_SUPER_ADMIN', 'CANCELLED', 'PAYOUT_FAILED' => 'error', default => 'warn',
};
$money = static fn($v): string => '₹'.number_format((float)$v, 2);
$when = static fn($v): string => $v ? \BankSmsService::formatLocal((string)$v) : '—';
?>
<div class="card">
    <h1>Wallet Management</h1>
    <?php if (!$wdReady): ?>
    <div class="error"><b>Not set up yet.</b> Run <code>php bin/migrate_withdrawal_workflow.php</code> once, then reload this page.</div>
    <?php elseif ($detail): ?>
    <?php $d = $detail; $pendingAdmin = $d['status'] === $S::PENDING_ADMIN; ?>
    <p><a href="<?=e(url('/admin/withdrawal-requests'))?>">&larr; Back to requests</a></p>
    <h2><?=e((string)$d['request_ref'])?> <span class="<?=e($cls((string)$d['status']))?>" style="padding:3px 10px;border-radius:8px;font-size:.8em"><?=e((string)$d['status'])?></span></h2>
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px">
        <div>
            <h3>Customer</h3>
            <p><?=e((string)$d['customer_name'])?> (<?=e((string)$d['customer_code'])?>)<br>Company: <?=e((string)$d['company_name'])?><br>Mobile: <?=e((string)($d['mobile'] ?? '—'))?><br>Email: <?=e((string)($d['email'] ?? '—'))?></p>
            <h3>Amount and wallet</h3>
            <p>Requested: <b><?=e($money($d['amount']))?></b><br>Available before: <?=e($money($d['available_before']))?><br>
            Wallet now - available: <?=e($money($d['wallet_available']))?> / pending withdrawal: <?=e($money($d['wallet_pending']))?> / withdrawn: <?=e($money($d['wallet_withdrawn']))?></p>
        </div>
        <div>
            <h3>Bank details (masked)</h3>
            <p>Account holder: <?=e((string)$d['account_holder_name'])?> (<?=e(ucfirst(strtolower((string)$d['account_type'])))?>)<br>
            Account: <span class="mono"><?=e((string)$d['account_masked'])?></span><br>
            Bank: <?=e((string)$d['bank_name'])?> &middot; IFSC <span class="mono"><?=e((string)$d['ifsc'])?></span><br>
            Branch: <?=e((string)$d['branch_name'])?><br><?=e((string)$d['branch_address'])?></p>
            <?php if (!empty($d['bank_utr'])): ?><p>Bank UTR / RRN: <b class="mono"><?=e((string)$d['bank_utr'])?></b></p><?php endif; ?>
            <?php if (!empty($d['rejection_reason'])): ?><p>Reason: <?=e((string)$d['rejection_reason'])?></p><?php endif; ?>
        </div>
    </div>
    <?php if ($pendingAdmin): ?>
    <div class="row" style="gap:20px;align-items:flex-start;margin-top:14px">
        <form method="post" action="<?=e(url('/admin/withdrawal-requests/'.$d['id'].'/approve'))?>" class="grow">
            <input type="hidden" name="_csrf" value="<?=e(csrf_token())?>">
            <label>Internal remarks (optional)<input name="remarks" maxlength="500" style="width:100%"></label>
            <button type="submit">Approve and send to Super Admin</button>
        </form>
        <form method="post" action="<?=e(url('/admin/withdrawal-requests/'.$d['id'].'/reject'))?>" class="grow">
            <input type="hidden" name="_csrf" value="<?=e(csrf_token())?>">
            <label>Rejection reason (required)<input name="reason" maxlength="500" required style="width:100%"></label>
            <button type="submit" class="danger">Reject and return amount</button>
        </form>
    </div>
    <?php else: ?>
    <p class="muted">Admin action is finished for this request. Admin approval alone does not complete a withdrawal: the Super Admin gives the final approval and the payout is confirmed with a bank UTR.</p>
    <?php endif; ?>
    <h3>Approval history</h3>
    <div class="scroll"><table>
        <tr><th>When</th><th>From</th><th>To</th><th>By</th><th>Remarks</th></tr>
        <?php foreach ($d['history'] as $h): ?>
        <tr><td><?=e($when($h['created_at']))?></td><td><?=e((string)($h['from_status'] ?? '—'))?></td><td><?=e((string)$h['to_status'])?></td><td><?=e((string)$h['actor_role'])?> <?=e((string)$h['actor'])?></td><td><?=e((string)($h['remarks'] ?? ''))?></td></tr>
        <?php endforeach; ?>
    </table></div>
    <?php else: ?>
    <nav class="row" style="gap:8px;margin-bottom:12px;flex-wrap:wrap">
        <?php foreach ($tabs as $k => $label): ?>
        <a class="btn<?=$k === $tab ? '' : ' btn2'?>" href="<?=e(url('/admin/withdrawal-requests?tab='.$k))?>"><?=e($label)?><?php if ($k === 'pending' && ($totals[$S::PENDING_ADMIN]['count'] ?? 0) > 0): ?> (<?=e((string)$totals[$S::PENDING_ADMIN]['count'])?>)<?php endif; ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($tab === 'overview' || $tab === 'reports'): ?>
    <div class="scroll"><table>
        <tr><th>Status</th><th>Requests</th><th>Amount</th></tr>
        <?php foreach ($totals as $st => $t): ?>
        <tr><td><?=e($st)?></td><td><?=e((string)$t['count'])?></td><td><?=e($money($t['total']))?></td></tr>
        <?php endforeach; ?>
    </table></div>
    <?php if ($tab === 'reports'): ?>
    <h3>Last 30 days</h3>
    <div class="scroll"><table>
        <tr><th>Date</th><th>Requests</th><th>Requested</th><th>Paid out</th></tr>
        <?php foreach ($daily as $r): ?>
        <tr><td><?=e((string)$r['d'])?></td><td><?=e((string)$r['n'])?></td><td><?=e($money($r['t']))?></td><td><?=e($money($r['paid']))?></td></tr>
        <?php endforeach; ?>
        <?php if ($daily === []): ?><tr><td colspan="4" class="muted">No requests in the last 30 days.</td></tr><?php endif; ?>
    </table></div>
    <?php endif; ?>
    <?php else: ?>
    <div class="scroll"><table>
        <tr><th>Date</th><th>Request ID</th><th>Customer</th><th>Amount</th><th>Company</th><th>Bank details</th><th>Status</th><th>Action</th></tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td><?=e($when($r['requested_at']))?></td>
            <td class="mono"><?=e((string)$r['request_ref'])?></td>
            <td><?=e((string)$r['customer_name'])?><br><small><?=e((string)$r['customer_code'])?></small></td>
            <td><b><?=e($money($r['amount']))?></b></td>
            <td><?=e((string)$r['company_name'])?></td>
            <td><?=e((string)$r['bank_name'])?><br><small><?=e((string)$r['account_masked'])?> &middot; <?=e((string)$r['ifsc'])?></small></td>
            <td><span class="<?=e($cls((string)$r['status']))?>" style="padding:2px 8px;border-radius:8px"><?=e((string)$r['status'])?></span></td>
            <td><a class="btn btn2" href="<?=e(url('/admin/withdrawal-requests/'.$r['id']))?>"><?=$r['status'] === $S::PENDING_ADMIN ? 'Review' : 'View'?></a></td>
        </tr>
        <?php endforeach; ?>
        <?php if ($rows === []): ?><tr><td colspan="8" class="muted">No withdrawal requests here.</td></tr><?php endif; ?>
    </table></div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php include __DIR__.'/_foot.php'; ?>
