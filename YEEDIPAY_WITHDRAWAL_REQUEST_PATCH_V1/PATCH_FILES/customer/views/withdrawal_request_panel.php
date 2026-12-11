<?php
/** Required variables: $withdrawalAvailable, $withdrawalRows, $withdrawalRequestKey, $csrfToken, $customerCode */
?>
<div class="card" style="margin-bottom:18px">
  <h2>Request Withdrawal</h2>
  <p><b>Available Wallet Balance:</b> ₹<?=number_format((float)$withdrawalAvailable,2)?></p>
  <form method="post" action="<?=e(url('/c/'.$customerCode.'/withdrawals/request'))?>" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?=e($csrfToken)?>">
    <input type="hidden" name="request_key" value="<?=e($withdrawalRequestKey)?>">
    <div class="row">
      <label>Withdrawal Amount<input type="number" name="amount" min="0.01" max="<?=e(number_format((float)$withdrawalAvailable,2,'.',''))?>" step="0.01" required></label>
      <label>Company Name<input name="company_name" maxlength="190" required></label>
    </div>
    <div class="row">
      <label>Account Holder Name<input name="account_holder_name" maxlength="190" required></label>
      <label>Account Type<select name="account_type" required><option value="CURRENT">Current</option><option value="SAVINGS">Savings</option></select></label>
    </div>
    <div class="row">
      <label>Bank Account Number<input name="account_number" inputmode="numeric" minlength="6" maxlength="20" required></label>
      <label>Confirm Account Number<input name="confirm_account_number" inputmode="numeric" minlength="6" maxlength="20" required></label>
    </div>
    <div class="row">
      <label>Bank Name<input name="bank_name" maxlength="190" required></label>
      <label>IFSC Code<input name="ifsc" maxlength="11" style="text-transform:uppercase" required></label>
    </div>
    <div class="row">
      <label>Branch Name<input name="branch_name" maxlength="190" required></label>
      <label>Branch Address<input name="branch_address" maxlength="500" required></label>
    </div>
    <div class="row">
      <label>Mobile<input name="mobile" maxlength="20"></label>
      <label>Email<input type="email" name="email" maxlength="190"></label>
    </div>
    <button class="btn yellow" type="submit" <?=((float)$withdrawalAvailable<=0?'disabled':'')?>>SUBMIT WITHDRAWAL REQUEST</button>
  </form>
  <p class="note">Submitting a request reserves the amount from your available withdrawal balance. Bank transfer is completed manually by YEEDIPAY Admin.</p>
</div>

<div class="card">
  <h2>Withdrawal Requests</h2>
  <table>
    <tr><th>Date</th><th>Request ID</th><th>Amount</th><th>Bank</th><th>A/c</th><th>Status</th><th>UTR</th></tr>
    <?php foreach($withdrawalRows as $r): ?>
      <tr>
        <td><?=e((string)$r['requested_at'])?></td>
        <td><?=e((string)$r['request_ref'])?></td>
        <td>₹<?=number_format((float)$r['amount'],2)?></td>
        <td><?=e((string)$r['bank_name'])?><br><small><?=e((string)$r['ifsc'])?></small></td>
        <td>****<?=e((string)$r['account_last4'])?></td>
        <td><?=e((string)$r['status'])?></td>
        <td><?=e((string)($r['bank_utr'] ?? ''))?></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
