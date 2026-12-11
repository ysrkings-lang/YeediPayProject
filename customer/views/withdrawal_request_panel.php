<?php
/**
 * Withdrawal request panel (from YEEDIPAY_WITHDRAWAL_REQUEST_PATCH_V1, restyled with the portal's own classes).
 * Required: $withdrawalAvailable, $withdrawalRows, $withdrawalRequestKey, $csrfToken, $customerCode
 * Optional: $withdrawalError (string), $withdrawalOld (array of values to refill), $withdrawalSubmitted (request ref)
 * The full account number is never shown here: only the last 4 digits of earlier requests.
 */
$old = static fn(string $k): string => e((string)(($withdrawalOld ?? [])[$k] ?? ''));
$avail = (float)$withdrawalAvailable;
$sum = $withdrawalSummary ?? ['available' => $avail, 'pending' => 0.0, 'withdrawn' => 0.0];
$statusClass = static fn(string $s): string => match ($s) { 'COMPLETED', 'REFUNDED' => 'ok', 'REJECTED_BY_ADMIN', 'REJECTED_BY_SUPER_ADMIN', 'CANCELLED', 'PAYOUT_FAILED' => 'bad', default => 'wait' };
$statusLabel = static fn(string $s): string => match ($s) {
    'PENDING_ADMIN_APPROVAL' => 'Pending Admin Approval', 'ADMIN_APPROVED', 'PENDING_SUPER_ADMIN_APPROVAL' => 'Pending Super Admin Approval',
    'SUPER_ADMIN_APPROVED' => 'Approved', 'REJECTED_BY_ADMIN', 'REJECTED_BY_SUPER_ADMIN' => 'Rejected (amount returned)',
    'PROCESSING' => 'Processing payout', 'COMPLETED' => 'Completed', 'PAYOUT_FAILED' => 'Payout under review',
    'REFUND_PENDING' => 'Refund pending', 'REFUNDED' => 'Refunded to wallet', 'CANCELLED' => 'Cancelled', default => $s,
};
?>
<section class="yp-sheet" id="request-withdrawal">
    <div class="yp-sheet-head"><h1>Request Withdrawal</h1></div>

    <?php if (!empty($withdrawalSubmitted)): ?>
    <div class="yp-flash" role="status"><strong>Request submitted.</strong> Your request ID is <span class="mono"><?=e((string)$withdrawalSubmitted)?></span>. The amount is reserved and, once approved, YEEDIPAY will transfer it to your bank account.</div>
    <?php endif; ?>
    <?php if (!empty($withdrawalError)): ?>
    <div class="yp-error" role="alert"><?=e((string)$withdrawalError)?></div>
    <?php endif; ?>

    <p><b>Available Wallet Balance:</b> ₹<?=number_format($avail, 2)?> &nbsp;|&nbsp; <b>Pending Withdrawal:</b> ₹<?=number_format((float)$sum['pending'], 2)?> &nbsp;|&nbsp; <b>Total Withdrawn:</b> ₹<?=number_format((float)$sum['withdrawn'], 2)?></p>

    <form class="yp-ticket-form" method="post" action="<?=e(url('/c/'.$customerCode.'/withdrawals/request'))?>" autocomplete="off">
        <input type="hidden" name="_csrf" value="<?=e($csrfToken)?>">
        <input type="hidden" name="request_key" value="<?=e($withdrawalRequestKey)?>">
        <label>Withdrawal Amount (₹)
            <input type="number" name="amount" min="0.01" max="<?=e(number_format($avail, 2, '.', ''))?>" step="0.01" value="<?=$old('amount')?>" required>
        </label>
        <label>Company Name
            <input name="company_name" maxlength="190" value="<?=$old('company_name')?>" required>
        </label>
        <label>Account Holder Name
            <input name="account_holder_name" maxlength="190" value="<?=$old('account_holder_name')?>" required>
        </label>
        <label>Account Type
            <select name="account_type" required>
                <option value="CURRENT"<?=($old('account_type') === 'SAVINGS') ? '' : ' selected'?>>Current</option>
                <option value="SAVINGS"<?=($old('account_type') === 'SAVINGS') ? ' selected' : ''?>>Savings</option>
            </select>
        </label>
        <label>Bank Account Number
            <input name="account_number" inputmode="numeric" pattern="[0-9 ]{6,24}" minlength="6" maxlength="24" required>
        </label>
        <label>Confirm Account Number
            <input name="confirm_account_number" inputmode="numeric" pattern="[0-9 ]{6,24}" minlength="6" maxlength="24" required>
        </label>
        <label>Bank Name
            <input name="bank_name" maxlength="190" value="<?=$old('bank_name')?>" required>
        </label>
        <label>IFSC Code
            <input name="ifsc" maxlength="11" pattern="[A-Za-z]{4}0[A-Za-z0-9]{6}" title="11 characters, e.g. ICIC0001234" style="text-transform:uppercase" value="<?=$old('ifsc')?>" required>
        </label>
        <label>Branch Name
            <input name="branch_name" maxlength="190" value="<?=$old('branch_name')?>" required>
        </label>
        <label>Branch Address
            <input name="branch_address" maxlength="500" value="<?=$old('branch_address')?>" required>
        </label>
        <label>Mobile
            <input name="mobile" inputmode="tel" maxlength="20" value="<?=$old('mobile')?>">
        </label>
        <label>Email
            <input type="email" name="email" maxlength="190" value="<?=$old('email')?>">
        </label>
        <div class="yp-form-actions yp-span">
            <button class="yp-btn" type="submit"<?=$avail <= 0 ? ' disabled' : ''?>>Submit withdrawal request</button>
            <?php if ($avail <= 0): ?><span class="yp-note">No balance is available to withdraw right now.</span><?php endif; ?>
        </div>
    </form>
    <p class="yp-note">Submitting a request reserves the amount from your available balance. The bank transfer is completed manually by YEEDIPAY Admin. Never share your bank password, OTP or PIN.</p>
</section>

<section class="yp-sheet">
    <div class="yp-sheet-head"><h1>Withdrawal Requests</h1></div>
    <div class="yp-table-wrap">
        <table class="yp-table">
            <thead>
                <tr><th>Date</th><th>Request ID</th><th>Amount</th><th>Bank</th><th>A/c</th><th>Status</th><th>UTR</th></tr>
            </thead>
            <tbody>
            <?php foreach ($withdrawalRows as $r): ?>
                <tr>
                    <td><?=e(Portal::when((string)$r['requested_at']))?></td>
                    <td class="mono"><?=e((string)$r['request_ref'])?></td>
                    <td>₹<?=number_format((float)$r['amount'], 2)?></td>
                    <td><?=e((string)$r['bank_name'])?><br><small><?=e((string)$r['ifsc'])?></small></td>
                    <td class="mono">****<?=e((string)$r['account_last4'])?></td>
                    <td><span class="yp-pill yp-pill-<?=e($statusClass((string)$r['status']))?>"><?=e($statusLabel((string)$r['status']))?></span><?php if (!empty($r['rejection_reason'])): ?><br><small><?=e((string)$r['rejection_reason'])?></small><?php endif; ?></td>
                    <td class="mono"><?=e((string)($r['bank_utr'] ?? ''))?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($withdrawalRows === []): ?>
                <tr><td colspan="7" class="yp-empty">No withdrawal requests yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
