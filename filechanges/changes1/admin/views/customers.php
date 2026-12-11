<?php
include __DIR__.'/_head.php';
$edit = $edit ?? null;
$isEdit = is_array($edit);
$fmtLimit = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    return '₹'.amount_fmt($v);
};
$fmtCount = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    return (string)(int)$v;
};
?>
<div class="customers-page">
<h1 class="customers-title">Customers</h1>

<?php if ($isEdit): ?>
<div class="card customers-card">
    <h2>Edit customer — <?=e($edit['code'])?></h2>
    <form method="post" action="<?=e(url('/admin/customers/'.$edit['code'].'/update'))?>">
        <?=csrf_field()?>
        <input type="hidden" name="return_to" value="list">
        <div class="grid customers-form-grid customers-form-grid--labeled">
            <label>Code
                <input class="mono" value="<?=e($edit['code'])?>" readonly>
            </label>
            <label>Customer name
                <input name="name" value="<?=e($edit['name'])?>" required>
            </label>
            <label>Mobile
                <input name="phone" value="<?=e($edit['phone'])?>" inputmode="tel" maxlength="24" pattern="[0-9+()\s\-]{8,24}" title="Mobile number, e.g. +91 98765 43210" required>
            </label>
            <label>Email ID
                <input type="email" name="email" value="<?=e($edit['email'] ?? '')?>" maxlength="180" placeholder="name@example.com">
            </label>
            <label>Login ID
                <input name="login_id" value="<?=e($edit['login_id'] ?? '')?>" minlength="4" maxlength="64" autocomplete="username" required>
            </label>
            <label>New password <span class="muted">(leave blank to keep current)</span>
                <input type="password" name="password" minlength="8" autocomplete="new-password" placeholder="Optional">
            </label>
            <label>Per transaction ₹
                <input name="per_txn_limit" inputmode="decimal" value="<?=e($edit['per_txn_limit'] ?? '')?>" placeholder="Per transaction ₹">
            </label>
            <label>Daily ₹
                <input name="daily_limit" inputmode="decimal" value="<?=e($edit['daily_limit'] ?? '')?>" placeholder="Daily ₹">
            </label>
            <label>Weekly ₹
                <input name="weekly_limit" inputmode="decimal" value="<?=e($edit['weekly_limit'] ?? '')?>" placeholder="Weekly ₹">
            </label>
            <label>Monthly ₹
                <input name="monthly_limit" inputmode="decimal" value="<?=e($edit['monthly_limit'] ?? '')?>" placeholder="Monthly ₹">
            </label>
            <label>Daily attempt count
                <input name="daily_txn_count_limit" inputmode="numeric" value="<?=e($edit['daily_txn_count_limit'] ?? '')?>" placeholder="Daily attempt count">
            </label>
            <label>Max pending
                <input name="max_pending_attempts" inputmode="numeric" value="<?=e($edit['max_pending_attempts'] ?? '5')?>">
            </label>
        </div>
        <p class="row customers-form-actions customers-edit-actions">
            <button type="submit" class="br-save">Save changes</button>
            <a class="btn btn2" href="<?=e(url('/admin/customers'))?>">Cancel</a>
            <a class="btn btn2" href="<?=e(url('/admin/customers/'.$edit['code']))?>">Manage (API & transactions)</a>
        </p>
    </form>
    <form method="post" action="<?=e(url('/admin/customers/'.$edit['code'].'/toggle'))?>" style="margin-top:12px">
        <?=csrf_field()?>
        <input type="hidden" name="return_to" value="list">
        <button type="submit" class="btn2"><?=((int)$edit['active'] ? 'Disable customer pay link' : 'Enable customer pay link')?></button>
    </form>
</div>
<?php endif; ?>

<div class="card customers-card">
    <h2>Add Customer + ID Limits</h2>
    <form method="post">
        <?=csrf_field()?>
        <div class="customers-form-grid">
            <input name="name" placeholder="Customer name" required>
            <input name="phone" placeholder="Mobile" inputmode="tel" maxlength="24" pattern="[0-9+()\s\-]{8,24}" title="Mobile number, e.g. +91 98765 43210" required>
            <input type="email" name="email" placeholder="Email ID" maxlength="180">
            <input name="code" placeholder="Optional Customer ID">
            <input name="login_id" placeholder="Login ID" minlength="4" maxlength="64" autocomplete="username" required>
            <input type="password" name="password" placeholder="Password (8+ characters)" minlength="8" autocomplete="new-password" required>
            <input name="per_txn_limit" inputmode="decimal" placeholder="Per transaction ₹">
            <input name="daily_limit" inputmode="decimal" placeholder="Daily ₹">
            <input name="weekly_limit" inputmode="decimal" placeholder="Weekly ₹">
            <input name="monthly_limit" inputmode="decimal" placeholder="Monthly ₹">
            <input name="daily_txn_count_limit" inputmode="numeric" placeholder="Daily attempt count">
            <input name="max_pending_attempts" inputmode="numeric" value="5" placeholder="Max pending">
        </div>
        <p class="customers-form-actions"><button type="submit">Add Customer</button></p>
    </form>
    <p class="muted customers-footnote">Login credentials protect the customer dashboard. Limits are application controls. The bank-issued exact UPI payload is never modified.</p>
</div>

<div class="card customers-card customers-search-card">
    <form class="row customers-search" method="get" action="<?=e(url('/admin/customers'))?>">
        <input class="grow" name="q" value="<?=e($q ?? '')?>" placeholder="Search code/name/phone/login ID">
        <button type="submit">Search</button>
    </form>
</div>

<div class="card customers-card customers-table-card">
    <div class="table-wrap customers-table-wrap">
    <table class="br-table customers-table">
        <thead>
        <tr>
            <th>Code</th>
            <th>Login ID</th>
            <th>Name</th>
            <th>Phone</th>
            <th>Account</th>
            <th>Status</th>
            <th>Service</th>
            <th>Per Txn</th>
            <th>Daily</th>
            <th>Weekly</th>
            <th>Monthly</th>
            <th>Daily attempts</th>
            <th>Max pending</th>
            <th>Permanent Link</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($customers as $c):
            $payLink = pay_url('/p/'.$c['code']);
        ?>
        <tr>
            <td data-label="Code"><?=e($c['code'])?></td>
            <td data-label="Login ID"><?=e($c['login_id'] ?? '')?></td>
            <td data-label="Name"><?=e($c['name'])?></td>
            <td data-label="Phone"><?=e($c['phone'])?></td>
            <td data-label="Account" class="mono"><?=e($c['account_number'] ?? '')?></td>
            <td data-label="Status"><?=((int)$c['active'] ? 'ACTIVE' : 'DISABLED')?></td>
            <td data-label="Service"><?=!empty($c['service_activated']) ? 'ACTIVATED' : 'WAITING'?></td>
            <td data-label="Per Txn"><?=e($fmtLimit($c['per_txn_limit'] ?? null))?></td>
            <td data-label="Daily"><?=e($fmtLimit($c['daily_limit'] ?? null))?></td>
            <td data-label="Weekly"><?=e($fmtLimit($c['weekly_limit'] ?? null))?></td>
            <td data-label="Monthly"><?=e($fmtLimit($c['monthly_limit'] ?? null))?></td>
            <td data-label="Daily attempts"><?=e($fmtCount($c['daily_txn_count_limit'] ?? null))?></td>
            <td data-label="Max pending"><?=e($fmtCount($c['max_pending_attempts'] ?? null))?></td>
            <td data-label="Permanent Link" class="mono customers-pay-link"><a href="<?=e($payLink)?>" target="_blank" rel="noopener"><?=e($payLink)?></a></td>
            <td data-label="Actions">
                <div class="row customers-row-actions">
                    <a class="btn btn2" href="<?=e(url('/admin/customers?edit='.$c['code']))?>">Edit</a>
                    <a class="btn btn2" href="<?=e(url('/admin/customers/'.$c['code']))?>">Manage</a>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$customers): ?>
        <tr><td colspan="15" class="muted customers-empty">No customers yet.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
</div>
<?php include __DIR__.'/_foot.php'; ?>
