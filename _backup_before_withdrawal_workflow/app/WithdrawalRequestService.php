<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use InvalidArgumentException;

/**
 * Customer withdrawal REQUESTS (manual bank transfer by Super Admin).
 *
 * Adapted from YEEDIPAY_WITHDRAWAL_REQUEST_PATCH_V1 for this project:
 *  - table is `withdrawal_requests_v1` (the patch's original name clashed with WalletService's own
 *    `withdrawal_requests` table, which is a different feature and is left untouched);
 *  - the project has no namespaces, so global classes are referenced as \TransactionService, \Crypto, \Env, \EmailService;
 *  - \Crypto already uses APP_KEY from .env, so no key is passed around;
 *  - timestamps are UTC (UTC_TIMESTAMP()) like the rest of YEEDIPAY;
 *  - the admin e-mail goes through the project's mail() path (EmailService::sendNow), as plain text.
 */
final class WithdrawalRequestService
{
    private static ?bool $installed = null;

    /** True once database/migrate_withdrawal_requests_v1.sql has been run. Lets pages degrade gracefully before that. */
    public static function isInstalled(PDO $db): bool
    {
        if (self::$installed === null) {
            try {
                $st = $db->query("SHOW TABLES LIKE 'withdrawal_requests_v1'");
                self::$installed = (bool)($st && $st->fetchColumn());
            } catch (\Throwable $e) {
                self::$installed = false;
            }
        }
        return self::$installed;
    }

    /** Amount already requested/paid through this module and therefore unavailable for a new request. */
    public static function reservedTotal(PDO $db, int $customerId): float
    {
        $st = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM withdrawal_requests_v1 WHERE customer_id=? AND status IN ('REQUESTED','PROCESSING','PAID')");
        $st->execute([$customerId]);
        return round((float)$st->fetchColumn(), 2);
    }

    /**
     * Ledger balance (confirmed SUCCESS payments not yet SETTLED) minus withdrawal requests.
     * The ledger comes from TransactionService::collectionTotals(), the same source the Super Admin
     * dashboard and Customer Accounts pages use. Existing ledger logic stays untouched.
     */
    public static function availableBalance(PDO $db, int $customerId): float
    {
        $totals = \TransactionService::collectionTotals($db, $customerId);
        $ledger = round((float)($totals['ledger_balance'] ?? 0), 2);
        return max(0.0, round($ledger - self::reservedTotal($db, $customerId), 2));
    }

    /** @return array<string,mixed> */
    public static function create(PDO $db, int $customerId, array $in): array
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

        if ($company === '' || self::len($company) > 190) throw new InvalidArgumentException('Company name is required');
        if ($holder === '' || self::len($holder) > 190) throw new InvalidArgumentException('Account holder name is required');
        if (!WithdrawalRequestValidator::validAccountNumber($account)) throw new InvalidArgumentException('Bank account number is invalid');
        if (!hash_equals($account, $confirm)) throw new InvalidArgumentException('Account numbers do not match');
        if ($bank === '' || self::len($bank) > 190) throw new InvalidArgumentException('Bank name is required');
        if (!WithdrawalRequestValidator::validIfsc($ifsc)) throw new InvalidArgumentException('IFSC is invalid');
        if ($branch === '' || self::len($branch) > 190) throw new InvalidArgumentException('Branch name is required');
        if ($address === '' || self::len($address) > 500) throw new InvalidArgumentException('Branch address is required');
        if (!in_array($type, ['SAVINGS', 'CURRENT'], true)) throw new InvalidArgumentException('Account type is invalid');
        if (self::len($mobile) > 20) throw new InvalidArgumentException('Mobile number is too long');
        if ($email !== '' && (self::len($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) throw new InvalidArgumentException('Email is invalid');
        if (!preg_match('/^[A-Za-z0-9_-]{16,80}$/', $requestKey)) throw new InvalidArgumentException('Request token is invalid');

        $db->beginTransaction();
        try {
            // Lock the customer row so two simultaneous requests cannot both spend the same balance.
            $lock = $db->prepare('SELECT id FROM customers WHERE id=? FOR UPDATE');
            $lock->execute([$customerId]);
            if (!$lock->fetchColumn()) throw new RuntimeException('Customer not found');

            // Double-click / refresh safety: the same request_key returns the request that already exists.
            $dupe = $db->prepare('SELECT * FROM withdrawal_requests_v1 WHERE customer_id=? AND request_key=? LIMIT 1');
            $dupe->execute([$customerId, $requestKey]);
            $existing = $dupe->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $db->commit();
                return $existing;
            }

            $available = self::availableBalance($db, $customerId);
            if (!WithdrawalRequestValidator::validAmount($amount, $available)) {
                throw new InvalidArgumentException('Withdrawal amount exceeds your available balance');
            }

            $ref = 'WDR'.gmdate('YmdHis').strtoupper(bin2hex(random_bytes(4)));
            $last4 = substr($account, -4);
            $enc = \Crypto::encrypt($account);
            if ($enc === '') throw new RuntimeException('Could not securely store the account number');

            $st = $db->prepare("INSERT INTO withdrawal_requests_v1
                (request_ref,customer_id,request_key,amount,available_before,company_name,account_holder_name,account_number_enc,account_last4,bank_name,ifsc,branch_name,branch_address,account_type,mobile,email,status,requested_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'REQUESTED',UTC_TIMESTAMP())");
            $st->execute([$ref, $customerId, $requestKey, $amount, $available, $company, $holder, $enc, $last4, $bank, $ifsc, $branch, $address, $type, $mobile !== '' ? $mobile : null, $email !== '' ? $email : null]);
            $id = (int)$db->lastInsertId();
            $db->commit();

            $get = $db->prepare('SELECT * FROM withdrawal_requests_v1 WHERE id=?');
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
        $st = $db->prepare('SELECT id,request_ref,amount,account_last4,bank_name,ifsc,status,bank_utr,requested_at,processing_at,paid_at,rejected_at FROM withdrawal_requests_v1 WHERE customer_id=? ORDER BY id DESC LIMIT 200');
        $st->execute([$customerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> Full account number is decrypted here, for the protected Super Admin screen only. */
    public static function adminRows(PDO $db): array
    {
        $rows = $db->query("SELECT w.*,c.code customer_code,c.name customer_name,c.email customer_email FROM withdrawal_requests_v1 w JOIN customers c ON c.id=w.customer_id ORDER BY FIELD(w.status,'REQUESTED','PROCESSING','PAID','REJECTED','CANCELLED'),w.id DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $plain = \Crypto::decrypt((string)$r['account_number_enc']);   // returns '' on failure (it does not throw)
            $r['account_number'] = $plain !== '' ? $plain : '[DECRYPT ERROR]';
        }
        unset($r);
        return $rows;
    }

    public static function markProcessing(PDO $db, int $id): void
    {
        $st = $db->prepare("UPDATE withdrawal_requests_v1 SET status='PROCESSING',processing_at=COALESCE(processing_at,UTC_TIMESTAMP()),updated_at=UTC_TIMESTAMP() WHERE id=? AND status='REQUESTED'");
        $st->execute([$id]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Request is not in REQUESTED status');
    }

    public static function markPaid(PDO $db, int $id, string $utr, string $note = ''): void
    {
        $utr = trim($utr);
        if ($utr === '' || self::len($utr) > 120) throw new InvalidArgumentException('Bank UTR / reference is required');
        $st = $db->prepare("UPDATE withdrawal_requests_v1 SET status='PAID',bank_utr=?,admin_note=?,paid_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE id=? AND status IN ('REQUESTED','PROCESSING')");
        $st->execute([$utr, self::cut(trim($note), 500), $id]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Request cannot be marked PAID from its current status');
    }

    public static function reject(PDO $db, int $id, string $note = ''): void
    {
        $st = $db->prepare("UPDATE withdrawal_requests_v1 SET status='REJECTED',admin_note=?,rejected_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE id=? AND status IN ('REQUESTED','PROCESSING')");
        $st->execute([self::cut(trim($note), 500), $id]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Request cannot be rejected from its current status');
    }

    /**
     * Plain-text admin notification (the project's mail path sends text/plain).
     * @return array{subject:string,text:string}
     */
    public static function adminEmailPayload(array $customer, array $request, string $plainAccount): array
    {
        $clean = static fn($v): string => trim((string)preg_replace('/[\r\n]+/', ' ', (string)$v));
        $subject = 'YEEDIPAY Withdrawal Request - '.$clean($request['request_ref'] ?? '');
        $lines = [
            'New Withdrawal Request',
            '',
            'Request ID:         '.$clean($request['request_ref'] ?? ''),
            'Customer:           '.$clean(($customer['code'] ?? '').' - '.($customer['name'] ?? '')),
            'Requested Amount:   Rs.'.number_format((float)($request['amount'] ?? 0), 2),
            'Available Before:   Rs.'.number_format((float)($request['available_before'] ?? 0), 2),
            'Company:            '.$clean($request['company_name'] ?? ''),
            'Account Holder:     '.$clean($request['account_holder_name'] ?? ''),
            'Account Number:     '.$clean($plainAccount),
            'Bank:               '.$clean($request['bank_name'] ?? ''),
            'IFSC:               '.$clean($request['ifsc'] ?? ''),
            'Branch:             '.$clean($request['branch_name'] ?? ''),
            'Branch Address:     '.$clean($request['branch_address'] ?? ''),
            'Account Type:       '.$clean($request['account_type'] ?? ''),
            'Mobile:             '.$clean($request['mobile'] ?? ''),
            'Email:              '.$clean($request['email'] ?? ''),
            '',
            'Manual action: add the beneficiary in the bank portal, transfer the funds, then enter the bank UTR in Super Admin > Withdrawal Requests and mark PAID.',
        ];
        return ['subject' => $subject, 'text' => implode("\n", $lines)."\n"];
    }

    /**
     * E-mail the request to WITHDRAWAL_ADMIN_EMAIL (if set) through the project's mail() path.
     * The body carries the full account number, so it is NOT written to the email_outbox table.
     * Never throws: a mail problem must not undo a saved request.
     */
    public static function notifyAdmin(PDO $db, array $customer, array $request, string $plainAccount): bool
    {
        $to = trim((string)\Env::get('WITHDRAWAL_ADMIN_EMAIL', ''));
        if ($to === '') return false;
        try {
            $mail = self::adminEmailPayload($customer, $request, $plainAccount);
            if (!\EmailService::sendNow($to, $mail['subject'], $mail['text'])) return false;
            $st = $db->prepare('UPDATE withdrawal_requests_v1 SET emailed_at=UTC_TIMESTAMP() WHERE id=?');
            $st->execute([(int)($request['id'] ?? 0)]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ---- string helpers that work without the optional mbstring extension --------------------------------
    private static function len(string $s): int
    {
        return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
    }

    private static function cut(string $s, int $max): string
    {
        return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
    }
}
