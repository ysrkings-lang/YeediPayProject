<?php /** Required: $withdrawals, $csrfToken */ ?>
<div class="sa-card">
  <h2>Withdrawal Requests</h2>
  <p>Customer wallet requests for manual bank transfer. Do not store bank portal password or OTP here.</p>
  <table class="sa-table">
    <tr><th>Date</th><th>Request</th><th>Customer</th><th>Amount</th><th>Company</th><th>Bank Details</th><th>Status</th><th>Action</th></tr>
    <?php foreach($withdrawals as $r): ?>
    <tr>
      <td><?=e((string)$r['requested_at'])?></td>
      <td><?=e((string)$r['request_ref'])?></td>
      <td><?=e((string)$r['customer_code'])?><br><?=e((string)$r['customer_name'])?></td>
      <td><b>₹<?=number_format((float)$r['amount'],2)?></b><br><small>Before: ₹<?=number_format((float)$r['available_before'],2)?></small></td>
      <td><?=e((string)$r['company_name'])?><br><small><?=e((string)$r['account_holder_name'])?></small></td>
      <td>
        <b><?=e((string)$r['bank_name'])?></b><br>
        A/C: <?=e((string)$r['account_number'])?><br>
        IFSC: <?=e((string)$r['ifsc'])?><br>
        <?=e((string)$r['branch_name'])?><br>
        <small><?=e((string)$r['branch_address'])?></small>
      </td>
      <td><?=e((string)$r['status'])?><?php if(!empty($r['bank_utr'])): ?><br><small>UTR: <?=e((string)$r['bank_utr'])?></small><?php endif; ?></td>
      <td>
        <?php if($r['status']==='REQUESTED'): ?>
        <form method="post" action="<?=e(url('/super-admin/withdrawal-requests/'.$r['id'].'/processing'))?>"><input type="hidden" name="_csrf" value="<?=e($csrfToken)?>"><button>PROCESSING</button></form>
        <?php endif; ?>
        <?php if(in_array($r['status'],['REQUESTED','PROCESSING'],true)): ?>
        <form method="post" action="<?=e(url('/super-admin/withdrawal-requests/'.$r['id'].'/paid'))?>">
          <input type="hidden" name="_csrf" value="<?=e($csrfToken)?>">
          <input name="bank_utr" placeholder="Bank UTR / Ref" maxlength="120" required>
          <input name="admin_note" placeholder="Note (optional)" maxlength="500">
          <button>MARK PAID</button>
        </form>
        <form method="post" action="<?=e(url('/super-admin/withdrawal-requests/'.$r['id'].'/reject'))?>">
          <input type="hidden" name="_csrf" value="<?=e($csrfToken)?>">
          <input name="admin_note" placeholder="Reject reason" maxlength="500" required>
          <button>REJECT</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
