<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use InvalidArgumentException;

final class WithdrawalRequestService
{
    /** Amount already requested/paid through this module and therefore unavailable for a new request. */
    public static function reservedTotal(PDO $db, int $customerId): float
    {
        $st = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM withdrawal_requests WHERE customer_id=? AND status IN ('REQUESTED','PROCESSING','PAID')");
        $st->execute([$customerId]);
        return round((float)$st->fetchColumn(), 2);
    }

    /** Existing YEEDIPAY ledger balance minus withdrawal requests. Existing ledger logic stays untouched. */
    public static function availableBalance(PDO $db, int $customerId): float
    {
        $totals = TransactionService::collectionTotals($db, $customerId);
        $ledger = round((float)($totals['ledger_balance'] ?? 0), 2);
        return max(0.0, round($ledger - self::reservedTotal($db, $customerId), 2));
    }

    /** @return array<string,mixed> */
    public static function create(PDO $db, int $customerId, array $in, string $appKey): array
    {
        $amount = round((float)($in['amount'] ?? 0), 2);
        $company = trim((string)($in['company_name'] ?? ''));
        $holder = trim((string)($in['account_holder_name'] ?? ''));
        $account = preg_replace('/\s+/', '', trim((string)($in['account_number'] ?? '')));
        $confirm = preg_replace('/\s+/', '', trim((string)($in['confirm_account_number'] ?? '')));
        $bank = trim((string)($in['bank_name'] ?? ''));
        $ifsc = strtoupper(trim((string)($in['ifsc'] ?? '')));
        $branch = trim((string)($in['branch_name'] ?? ''));
        $address = trim((string)($in['branch_address'] ?? ''));
        $type = strtoupper(trim((string)($in['account_type'] ?? '')));
        $mobile = trim((string)($in['mobile'] ?? ''));
        $email = trim((string)($in['email'] ?? ''));
        $requestKey = trim((string)($in['request_key'] ?? ''));

        if ($company === '' || mb_strlen($company) > 190) throw new InvalidArgumentException('Company name is required');
        if ($holder === '' || mb_strlen($holder) > 190) throw new InvalidArgumentException('Account holder name is required');
        if (!WithdrawalRequestValidator::validAccountNumber($account)) throw new InvalidArgumentException('Bank account number is invalid');
        if (!hash_equals($account, $confirm)) throw new InvalidArgumentException('Account numbers do not match');
        if ($bank === '' || mb_strlen($bank) > 190) throw new InvalidArgumentException('Bank name is required');
        if (!WithdrawalRequestValidator::validIfsc($ifsc)) throw new InvalidArgumentException('IFSC is invalid');
        if ($branch === '' || mb_strlen($branch) > 190) throw new InvalidArgumentException('Branch name is required');
        if ($address === '' || mb_strlen($address) > 500) throw new InvalidArgumentException('Branch address is required');
        if (!in_array($type, ['SAVINGS','CURRENT'], true)) throw new InvalidArgumentException('Account type is invalid');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Email is invalid');
        if (!preg_match('/^[A-Za-z0-9_-]{16,80}$/', $requestKey)) throw new InvalidArgumentException('Request token is invalid');

        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT id FROM customers WHERE id=? FOR UPDATE');
            $lock->execute([$customerId]);
            if (!$lock->fetchColumn()) throw new RuntimeException('Customer not found');

            $dupe = $db->prepare('SELECT * FROM withdrawal_requests WHERE customer_id=? AND request_key=? LIMIT 1');
            $dupe->execute([$customerId, $requestKey]);
            $existing = $dupe->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $db->commit();
                return $existing;
            }

            $available = self::availableBalance($db, $customerId);
            if (!WithdrawalRequestValidator::validAmount($amount, $available)) {
                throw new InvalidArgumentException('Withdrawal amount exceeds available wallet balance');
            }

            $ref = 'WDR'.date('YmdHis').strtoupper(bin2hex(random_bytes(4)));
            $last4 = substr($account, -4);
            $enc = Crypto::encrypt($account, $appKey);

            $st = $db->prepare("INSERT INTO withdrawal_requests
                (request_ref,customer_id,request_key,amount,available_before,company_name,account_holder_name,account_number_enc,account_last4,bank_name,ifsc,branch_name,branch_address,account_type,mobile,email,status,requested_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'REQUESTED',NOW())");
            $st->execute([$ref,$customerId,$requestKey,$amount,$available,$company,$holder,$enc,$last4,$bank,$ifsc,$branch,$address,$type,$mobile,$email]);
            $id = (int)$db->lastInsertId();
            $db->commit();

            $get = $db->prepare('SELECT * FROM withdrawal_requests WHERE id=?');
            $get->execute([$id]);
            return $get->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public static function customerRows(PDO $db, int $customerId): array
    {
        $st = $db->prepare('SELECT id,request_ref,amount,account_last4,bank_name,ifsc,status,bank_utr,requested_at,processing_at,paid_at,rejected_at FROM withdrawal_requests WHERE customer_id=? ORDER BY id DESC LIMIT 200');
        $st->execute([$customerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public static function adminRows(PDO $db, string $appKey): array
    {
        $rows = $db->query("SELECT w.*,c.code customer_code,c.name customer_name,c.email customer_email FROM withdrawal_requests w JOIN customers c ON c.id=w.customer_id ORDER BY FIELD(w.status,'REQUESTED','PROCESSING','PAID','REJECTED','CANCELLED'),w.id DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            try { $r['account_number'] = Crypto::decrypt((string)$r['account_number_enc'], $appKey); }
            catch (\Throwable $e) { $r['account_number'] = '[DECRYPT ERROR]'; }
        }
        unset($r);
        return $rows;
    }

    public static function markProcessing(PDO $db, int $id): void
    {
        $st = $db->prepare("UPDATE withdrawal_requests SET status='PROCESSING',processing_at=COALESCE(processing_at,NOW()),updated_at=NOW() WHERE id=? AND status='REQUESTED'");
        $st->execute([$id]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Request is not in REQUESTED status');
    }

    public static function markPaid(PDO $db, int $id, string $utr, string $note=''): void
    {
        $utr = trim($utr);
        if ($utr === '' || mb_strlen($utr) > 120) throw new InvalidArgumentException('Bank UTR / reference is required');
        $st = $db->prepare("UPDATE withdrawal_requests SET status='PAID',bank_utr=?,admin_note=?,paid_at=NOW(),updated_at=NOW() WHERE id=? AND status IN ('REQUESTED','PROCESSING')");
        $st->execute([$utr, mb_substr(trim($note),0,500), $id]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Request cannot be marked PAID from its current status');
    }

    public static function reject(PDO $db, int $id, string $note=''): void
    {
        $st = $db->prepare("UPDATE withdrawal_requests SET status='REJECTED',admin_note=?,rejected_at=NOW(),updated_at=NOW() WHERE id=? AND status IN ('REQUESTED','PROCESSING')");
        $st->execute([mb_substr(trim($note),0,500), $id]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Request cannot be rejected from its current status');
    }

    /** @return array{subject:string,html:string} */
    public static function adminEmailPayload(array $customer, array $request, string $plainAccount): array
    {
        $e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $subject = 'YEEDIPAY Withdrawal Request - '.(string)($request['request_ref'] ?? '');
        $html = '<h2>New Withdrawal Request</h2><table cellpadding="6" cellspacing="0" border="1">'
            .'<tr><td>Request ID</td><td>'.$e($request['request_ref'] ?? '').'</td></tr>'
            .'<tr><td>Customer</td><td>'.$e(($customer['code'] ?? '').' - '.($customer['name'] ?? '')).'</td></tr>'
            .'<tr><td>Requested Amount</td><td>₹'.number_format((float)($request['amount'] ?? 0),2).'</td></tr>'
            .'<tr><td>Available Before</td><td>₹'.number_format((float)($request['available_before'] ?? 0),2).'</td></tr>'
            .'<tr><td>Company</td><td>'.$e($request['company_name'] ?? '').'</td></tr>'
            .'<tr><td>Account Holder</td><td>'.$e($request['account_holder_name'] ?? '').'</td></tr>'
            .'<tr><td>Account Number</td><td>'.$e($plainAccount).'</td></tr>'
            .'<tr><td>Bank</td><td>'.$e($request['bank_name'] ?? '').'</td></tr>'
            .'<tr><td>IFSC</td><td>'.$e($request['ifsc'] ?? '').'</td></tr>'
            .'<tr><td>Branch</td><td>'.$e($request['branch_name'] ?? '').'</td></tr>'
            .'<tr><td>Branch Address</td><td>'.$e($request['branch_address'] ?? '').'</td></tr>'
            .'<tr><td>Account Type</td><td>'.$e($request['account_type'] ?? '').'</td></tr>'
            .'<tr><td>Mobile</td><td>'.$e($request['mobile'] ?? '').'</td></tr>'
            .'<tr><td>Email</td><td>'.$e($request['email'] ?? '').'</td></tr>'
            .'</table><p><b>Manual action:</b> Add beneficiary in the bank portal, transfer funds, then enter the bank UTR in Super Admin and mark PAID.</p>';
        return ['subject'=>$subject,'html'=>$html];
    }
}
