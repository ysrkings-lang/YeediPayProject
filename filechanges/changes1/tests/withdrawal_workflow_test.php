<?php
declare(strict_types=1);
/**
 * Integration test for the withdrawal workflow. Uses the REAL local database from .env, creates one throwaway
 * customer (code WDTESTxxxx) with a confirmed collection, and deletes everything it created at the end.
 * Run with a PHP that has pdo_mysql, e.g.:  php tests/withdrawal_workflow_test.php
 * Never run it against the live database.
 */
require_once __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/WithdrawalRequestValidator.php';
require_once __DIR__.'/../app/WithdrawalRequestService.php';

use App\WithdrawalRequestService as W;

$db = Database::pdo();

// ---- child mode: one concurrent request, used by the concurrency test ---------------------------------------------
if (($argv[1] ?? '') === '--child') {
    [, , $cid, $amount, $n] = $argv;
    try {
        W::create($db, (int)$cid, form((float)$amount, 'CHILDKEY'.$n.bin2hex(random_bytes(6)), '5000000000'.$n));
        echo "OK\n";
    } catch (Throwable $e) {
        echo 'ERR '.$e->getMessage()."\n";
    }
    exit(0);
}

function form(float $amount, string $key, string $account = '123456789012', array $over = []): array
{
    return $over + [
        'amount' => (string)$amount, 'company_name' => 'WD Test Co', 'account_holder_name' => 'WD Test', 'account_number' => $account,
        'confirm_account_number' => $account, 'bank_name' => 'Test Bank', 'ifsc' => 'ICIC0001234', 'branch_name' => 'Main',
        'branch_address' => '1 Test Road', 'account_type' => 'CURRENT', 'mobile' => '9999999999', 'email' => 'wdtest@example.com', 'request_key' => $key,
    ];
}

$results = [];
function check(string $name, bool $cond, string $detail = ''): void
{
    global $results;
    $results[] = [$name, $cond, $detail];
    echo ($cond ? 'PASS' : 'FAIL').'  '.$name.($cond || $detail === '' ? '' : '  -> '.$detail)."\n";
}
function throws(callable $fn): ?string
{
    try { $fn(); } catch (Throwable $e) { return $e->getMessage(); }
    return null;
}

$code = 'WDTEST'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
$cid = 0;
$txnIds = [];
try {
    \TransactionService::ensureSchema($db);
    W::ensureSchema($db);
    $db->prepare("INSERT INTO customers(code,name,phone,email,active) VALUES(?,?,?,?,1)")->execute([$code, 'WD Test Customer', '9000000000', 'wdtest-customer@example.com']);
    $cid = (int)$db->lastInsertId();
    $bankId = (int)($db->query('SELECT id FROM bank_profiles ORDER BY id LIMIT 1')->fetchColumn() ?: 1);
    $addCollection = function (float $amt) use ($db, $cid, $bankId, &$txnIds): void {
        $db->prepare("INSERT INTO transactions(customer_id,bank_id,reference,status,requested_amount,confirmed_amount,intent_uri,limit_note,settlement_status,created_at,updated_at) VALUES(?,?,?,?,?,?,'','', 'UNSETTLED',UTC_TIMESTAMP(),UTC_TIMESTAMP())")
            ->execute([$cid, $bankId, 'WDTESTTXN'.bin2hex(random_bytes(6)), 'SUCCESS', $amt, $amt]);
        $txnIds[] = (int)$db->lastInsertId();
    };
    $addCollection(10000.00);
    $avail = fn() => W::availableBalance($db, $cid);
    $actorAdmin = 'test-admin';
    $actorSuper = 'test-super';

    echo "== wallet starts at Rs.10,000\n";
    check('starting available balance is 10000', abs($avail() - 10000) < 0.001, (string)$avail());

    echo "== 1. valid request + immediate deduction\n";
    $r1 = W::create($db, $cid, form(3000, 'KEY-valid-0000000001'));
    $s = W::customerSummary($db, $cid);
    check('request saved with PENDING_ADMIN_APPROVAL', $r1['status'] === W::PENDING_ADMIN, (string)$r1['status']);
    check('unique request id generated', str_starts_with((string)$r1['request_ref'], 'WDR'));
    check('available drops to 7000 immediately', abs($s['available'] - 7000) < 0.001, (string)$s['available']);
    check('3000 shown as pending withdrawal', abs($s['pending'] - 3000) < 0.001, (string)$s['pending']);
    $led = $db->prepare('SELECT entry_type,amount FROM withdrawal_wallet_ledger WHERE request_id=?');
    $led->execute([$r1['id']]);
    check('RESERVE ledger entry created', ($led->fetchAll()[0]['entry_type'] ?? '') === 'RESERVE');

    echo "== 2. insufficient balance / limits / inactive\n";
    check('amount above available is rejected', throws(fn() => W::create($db, $cid, form(8000, 'KEY-toomuch-000000002'))) !== null);
    check('below minimum is rejected', str_contains((string)throws(fn() => W::create($db, $cid, form(10, 'KEY-minimum-000000003'))), 'Minimum'));
    $db->prepare('UPDATE customers SET active=0 WHERE id=?')->execute([$cid]);
    check('inactive account cannot withdraw', throws(fn() => W::create($db, $cid, form(500, 'KEY-inactive-00000004', '111122223333'))) !== null);
    $db->prepare('UPDATE customers SET active=1 WHERE id=?')->execute([$cid]);

    echo "== 3. invalid bank details\n";
    check('bad IFSC rejected', throws(fn() => W::create($db, $cid, form(500, 'KEY-badifsc-000000005', '222233334444', ['ifsc' => 'BAD']))) !== null);
    check('account numbers must match', throws(fn() => W::create($db, $cid, form(500, 'KEY-mismatch-00000006', '333344445555', ['confirm_account_number' => '999999999999']))) !== null);
    check('non-numeric account rejected', throws(fn() => W::create($db, $cid, form(500, 'KEY-alpha-0000000007', 'ABC123'))) !== null);

    echo "== 4. duplicate submission\n";
    $again = W::create($db, $cid, form(3000, 'KEY-valid-0000000001'));
    check('same request key returns the same request', (int)$again['id'] === (int)$r1['id']);
    check('duplicate did not deduct again', abs($avail() - 7000) < 0.001, (string)$avail());
    check('same amount to same account within 2 min is blocked', throws(fn() => W::create($db, $cid, form(3000, 'KEY-twin-00000000008'))) !== null);

    echo "== 5. Admin dashboard sees the same record; Admin approval forwards to Super Admin\n";
    $adminList = array_column(W::listRows($db, [W::PENDING_ADMIN]), 'id');
    check('request appears in Admin pending list', in_array((string)$r1['id'], array_map('strval', $adminList), true));
    $detail = W::detail($db, (int)$r1['id'], false);
    check('Admin detail never carries the full account number', !isset($detail['account_number']) && str_ends_with((string)$detail['account_masked'], '9012') && !str_contains((string)$detail['account_masked'], '12345678'), (string)($detail['account_masked'] ?? ''));
    $a = W::adminApprove($db, (int)$r1['id'], $actorAdmin, 'looks fine');
    check('Admin approval -> PENDING_SUPER_ADMIN_APPROVAL', $a['status'] === W::PENDING_SUPER, (string)$a['status']);
    check('admin id, time and remarks recorded', $a['admin_user'] === $actorAdmin && !empty($a['admin_approved_at']) && $a['admin_remarks'] === 'looks fine');
    $superList = array_map('strval', array_column(W::listRows($db, [W::PENDING_SUPER]), 'id'));
    check('same request now appears for Super Admin', in_array((string)$r1['id'], $superList, true));
    check('Admin approval alone does not complete it', $a['status'] !== W::COMPLETED);
    check('duplicate Admin approval is blocked', throws(fn() => W::adminApprove($db, (int)$r1['id'], $actorAdmin)) !== null);
    check('Admin cannot reject after approving', throws(fn() => W::adminReject($db, (int)$r1['id'], $actorAdmin, 'x')) !== null);
    check('wallet still reserved after Admin approval', abs($avail() - 7000) < 0.001);

    echo "== 6. Admin rejection refunds exactly once\n";
    $r2 = W::create($db, $cid, form(2000, 'KEY-adminrej-00000009', '444455556666'));
    check('available is 5000 after second request', abs($avail() - 5000) < 0.001, (string)$avail());
    check('rejection needs a reason', throws(fn() => W::adminReject($db, (int)$r2['id'], $actorAdmin, '  ')) !== null);
    $rej = W::adminReject($db, (int)$r2['id'], $actorAdmin, 'name mismatch');
    check('status REJECTED_BY_ADMIN', $rej['status'] === W::REJECTED_ADMIN);
    check('amount refunded to available (7000)', abs($avail() - 7000) < 0.001, (string)$avail());
    check('duplicate rejection blocked (no double refund)', throws(fn() => W::adminReject($db, (int)$r2['id'], $actorAdmin, 'again')) !== null);
    $cnt = $db->prepare("SELECT COUNT(*) FROM withdrawal_wallet_ledger WHERE request_id=? AND entry_type='REFUND'");
    $cnt->execute([$r2['id']]);
    check('exactly one REFUND ledger entry', (int)$cnt->fetchColumn() === 1);
    check('balance did not move after the blocked second refund', abs($avail() - 7000) < 0.001, (string)$avail());

    echo "== 7. Super Admin final approval, payout and UTR\n";
    $sa = W::superApprove($db, (int)$r1['id'], $actorSuper, 'ok to pay');
    check('Super Admin approval -> PROCESSING', $sa['status'] === W::PROCESSING, (string)$sa['status']);
    check('super admin id/time/remarks recorded', $sa['super_admin_user'] === $actorSuper && !empty($sa['super_approved_at']));
    check('UTR is required to complete', throws(fn() => W::markCompleted($db, (int)$r1['id'], $actorSuper, '')) !== null);
    $done = W::markCompleted($db, (int)$r1['id'], $actorSuper, 'UTR123456789012', 'paid via NEFT');
    check('COMPLETED only after UTR entered', $done['status'] === W::COMPLETED && $done['bank_utr'] === 'UTR123456789012');
    $s = W::customerSummary($db, $cid);
    check('withdrawn total is 3000 and pending is 0', abs($s['withdrawn'] - 3000) < 0.001 && abs($s['pending']) < 0.001, json_encode($s));
    check('available stays 7000 after payout (no double deduction)', abs($avail() - 7000) < 0.001, (string)$avail());
    check('cannot complete twice', throws(fn() => W::markCompleted($db, (int)$r1['id'], $actorSuper, 'UTR999')) !== null);
    check('cannot reject a completed withdrawal', throws(fn() => W::superReject($db, (int)$r1['id'], $actorSuper, 'x')) !== null);

    echo "== 8. Super Admin rejection refunds\n";
    $r3 = W::create($db, $cid, form(1500, 'KEY-superrej-0000000010', '555566667777'));
    W::adminApprove($db, (int)$r3['id'], $actorAdmin);
    check('available 5500 while pending', abs($avail() - 5500) < 0.001, (string)$avail());
    $sr = W::superReject($db, (int)$r3['id'], $actorSuper, 'compliance hold');
    check('status REJECTED_BY_SUPER_ADMIN', $sr['status'] === W::REJECTED_SUPER);
    check('amount returned (7000)', abs($avail() - 7000) < 0.001, (string)$avail());
    check('Super Admin cannot act on a request Admin has not approved', throws(function () use ($db, $cid, $actorSuper) {
        $x = W::create($db, $cid, form(900, 'KEY-notyet-00000000011', '666677778888'));
        W::superApprove($db, (int)$x['id'], $actorSuper);
    }) !== null);
    $pendingAdminOnly = $db->query("SELECT id FROM withdrawal_requests_v1 WHERE customer_id=$cid AND status='PENDING_ADMIN_APPROVAL'")->fetchColumn();
    if ($pendingAdminOnly) W::adminReject($db, (int)$pendingAdminOnly, $actorAdmin, 'test cleanup');

    echo "== 8b. Maker-checker: the Admin approver cannot also give the final approval\n";
    $mc = W::create($db, $cid, form(700, 'KEY-makerchecker-000013', '888899990000'));
    W::adminApprove($db, (int)$mc['id'], 'same-person');
    check('same user (any letter case) is refused for final approval', str_contains((string)throws(fn() => W::superApprove($db, (int)$mc['id'], 'Same-Person')), 'same user'));
    check('request is still waiting after the refused attempt', W::get($db, (int)$mc['id'])['status'] === W::PENDING_SUPER);
    W::superReject($db, (int)$mc['id'], $actorSuper, 'maker-checker test cleanup');
    check('a different user can still act on it', abs($avail() - 7000) < 0.001, (string)$avail());

    echo "== 9. Failed payout and refund handling\n";
    $r4 = W::create($db, $cid, form(2500, 'KEY-payfail-0000000012', '777788889999'));
    W::adminApprove($db, (int)$r4['id'], $actorAdmin);
    W::superApprove($db, (int)$r4['id'], $actorSuper);
    $f = W::markPayoutFailed($db, (int)$r4['id'], $actorSuper, 'bank returned the transfer');
    check('status PAYOUT_FAILED (not completed)', $f['status'] === W::PAYOUT_FAILED);
    check('money still held while under review', abs($avail() - 4500) < 0.001, (string)$avail());
    check('refund refused without confirmation', throws(fn() => W::refundFailedPayout($db, (int)$r4['id'], $actorSuper, 'x', false)) !== null);
    $rf = W::refundFailedPayout($db, (int)$r4['id'], $actorSuper, 'confirmed not credited', true);
    check('status REFUNDED', $rf['status'] === W::REFUNDED);
    check('refund restored 7000', abs($avail() - 7000) < 0.001, (string)$avail());
    check('second refund blocked', throws(fn() => W::refundFailedPayout($db, (int)$r4['id'], $actorSuper, 'again', true)) !== null);
    check('balance unchanged after blocked refund', abs($avail() - 7000) < 0.001);
    $h = $db->prepare('SELECT COUNT(*) FROM withdrawal_request_history WHERE request_id=?');
    $h->execute([$r4['id']]);
    $hn = (int)$h->fetchColumn();
    check('every transition is in the approval history (8 rows)', $hn === 8, (string)$hn);

    echo "== 10. E-mail queue (delivery needs a working mail()/SMTP, which this machine may not have)\n";
    $ob = $db->prepare("SELECT recipient,status,attempts FROM withdrawal_email_outbox WHERE request_id=? AND event='SUBMITTED'");
    $ob->execute([$r1['id']]);
    // create() does not send mail itself; the route calls notify(). Do that here, twice.
    W::notify($db, W::get($db, (int)$r1['id']), 'SUBMITTED');
    W::notify($db, W::get($db, (int)$r1['id']), 'SUBMITTED');
    $ob->execute([$r1['id']]);
    $rows = $ob->fetchAll();
    $ops = trim((string)Env::get('WITHDRAWAL_ADMIN_EMAIL', ''));
    check('ops e-mail address is configured', $ops === 'jlkc.accmadhapur@gmail.com', $ops);
    check('one queued message per recipient (no duplicate on repeat)', count($rows) === 2, (string)count($rows));
    $body = $db->prepare("SELECT body,subject FROM withdrawal_email_outbox WHERE request_id=? AND event='SUBMITTED' LIMIT 1");
    $body->execute([$r1['id']]);
    $m = $body->fetch();
    check('e-mail body has masked account only', str_contains($m['body'], '****9012') && !str_contains($m['body'], '123456789012'));
    check('subject is "YEEDIPAY - New Customer Wallet Withdrawal Request" for the ops mail', str_contains(implode('|', array_column($db->query("SELECT subject FROM withdrawal_email_outbox WHERE request_id={$r1['id']} AND event='SUBMITTED'")->fetchAll(), 'subject')), 'New Customer Wallet Withdrawal Request'));
    $sentOrFailed = array_column($rows, 'status');
    echo '      outbox statuses: '.implode(',', $sentOrFailed).' (SENT = mail() accepted it; FAILED = no mail transport here, retried by bin/withdrawal_email_retry.php)'."\n";
    $before = (int)$db->query("SELECT COUNT(*) FROM withdrawal_email_outbox WHERE request_id={$r1['id']}")->fetchColumn();
    W::retryOutbox($db, (int)$r1['id']);
    $after = (int)$db->query("SELECT COUNT(*) FROM withdrawal_email_outbox WHERE request_id={$r1['id']}")->fetchColumn();
    check('retry never creates extra messages or requests', $before === $after);

    echo "== 11. Concurrent requests (6 processes x Rs.3000 against Rs.7000 available)\n";
    $procs = [];
    for ($i = 1; $i <= 6; $i++) {
        $cmd = '"'.PHP_BINARY.'" '.escapeshellarg(__FILE__).' --child '.$cid.' 3000 '.$i;
        $procs[] = popen($cmd, 'r');
    }
    $out = [];
    foreach ($procs as $p) { $out[] = trim((string)stream_get_contents($p)); pclose($p); }
    $okN = count(array_filter($out, fn($o) => str_contains($o, 'OK')));
    echo '      child results: '.implode(' | ', array_map(fn($o) => substr(preg_replace('/\s+/', ' ', $o), -48), $out))."\n";
    check('only 2 of 6 succeed (2 x 3000 <= 7000)', $okN === 2, (string)$okN);
    check('available never negative and equals 1000', abs($avail() - 1000) < 0.001, (string)$avail());
} catch (Throwable $e) {
    check('test run completed without an unexpected error', false, $e::class.': '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine());
} finally {
    if ($cid > 0) {
        $db->exec("DELETE FROM withdrawal_email_outbox WHERE request_id IN (SELECT id FROM withdrawal_requests_v1 WHERE customer_id=$cid)");
        $db->exec("DELETE FROM withdrawal_wallet_ledger WHERE customer_id=$cid");
        $db->exec("DELETE FROM withdrawal_request_history WHERE request_id IN (SELECT id FROM withdrawal_requests_v1 WHERE customer_id=$cid)");
        $db->exec("DELETE FROM withdrawal_requests_v1 WHERE customer_id=$cid");
        $db->exec("DELETE FROM transactions WHERE customer_id=$cid");
        $db->exec("DELETE FROM customers WHERE id=$cid");
        echo "cleanup: test customer $code and all its rows removed\n";
    }
}

$fail = array_filter($results, fn($r) => !$r[1]);
echo "\n".count($results).' checks, '.count($fail)." failed\n";
exit($fail ? 1 : 0);
