<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use InvalidArgumentException;

/**
 * Customer wallet withdrawal workflow:
 *   customer request -> Admin (accountant-level) approval -> Super Admin final approval -> manual bank payout -> COMPLETED.
 *
 * One record (`withdrawal_requests_v1`) is read and updated by the Customer, Admin and Super Admin screens.
 *
 * Money rules
 *  - The balance comes from TransactionService::collectionTotals()['ledger_balance'] (unchanged ledger logic).
 *  - Available balance = ledger balance - every request that still holds the money (see RELEASED).
 *    So the amount leaves "available" the moment a request is saved and moves to "pending withdrawal".
 *  - REJECTED_BY_ADMIN / REJECTED_BY_SUPER_ADMIN / REFUNDED / CANCELLED release the money. A release is written once
 *    to withdrawal_wallet_ledger (unique per request + entry type), so it can never be refunded twice.
 *  - Every status change runs inside a transaction on a locked row and writes withdrawal_request_history.
 *  - COMPLETED is only set by a person entering the real bank UTR. Nothing here talks to a bank.
 *
 * Timestamps are UTC (UTC_TIMESTAMP()) like the rest of YEEDIPAY. Global classes are referenced with a leading backslash.
 */
final class WithdrawalRequestService
{
    public const PENDING_ADMIN = 'PENDING_ADMIN_APPROVAL';
    public const ADMIN_APPROVED = 'ADMIN_APPROVED';
    public const REJECTED_ADMIN = 'REJECTED_BY_ADMIN';
    public const PENDING_SUPER = 'PENDING_SUPER_ADMIN_APPROVAL';
    public const SUPER_APPROVED = 'SUPER_ADMIN_APPROVED';
    public const REJECTED_SUPER = 'REJECTED_BY_SUPER_ADMIN';
    public const PROCESSING = 'PROCESSING';
    public const COMPLETED = 'COMPLETED';
    public const PAYOUT_FAILED = 'PAYOUT_FAILED';
    public const REFUND_PENDING = 'REFUND_PENDING';
    public const REFUNDED = 'REFUNDED';
    public const CANCELLED = 'CANCELLED';

    public const ALL_STATUSES = [
        self::PENDING_ADMIN, self::ADMIN_APPROVED, self::REJECTED_ADMIN, self::PENDING_SUPER, self::SUPER_APPROVED,
        self::REJECTED_SUPER, self::PROCESSING, self::COMPLETED, self::PAYOUT_FAILED, self::REFUND_PENDING,
        self::REFUNDED, self::CANCELLED,
    ];

    /** Statuses whose money is back with the customer. Everything else still holds (or has used) the amount. */
    public const RELEASED = [self::REJECTED_ADMIN, self::REJECTED_SUPER, self::REFUNDED, self::CANCELLED];

    private static ?bool $installed = null;

    // ------------------------------------------------------------------ schema ------------------------------------

    /** Idempotent: creates/extends the tables. Run by bin/migrate_withdrawal_workflow.php, never by a web request. */
    public static function ensureSchema(PDO $db): void
    {
        $sql = @file_get_contents(__DIR__.'/../database/migrate_withdrawal_requests_v1.sql');
        if (is_string($sql) && $sql !== '') $db->exec($sql);

        $cols = [];
        foreach ($db->query('SHOW COLUMNS FROM withdrawal_requests_v1') as $c) $cols[$c['Field']] = $c;
        if (isset($cols['status']) && stripos((string)$cols['status']['Type'], 'enum') === 0) {
            $db->exec("ALTER TABLE withdrawal_requests_v1 MODIFY status VARCHAR(40) NOT NULL DEFAULT 'PENDING_ADMIN_APPROVAL'");
            // Map the V1 statuses onto the new workflow.
            $db->exec("UPDATE withdrawal_requests_v1 SET status='PENDING_ADMIN_APPROVAL' WHERE status='REQUESTED'");
            $db->exec("UPDATE withdrawal_requests_v1 SET status='COMPLETED' WHERE status='PAID'");
            $db->exec("UPDATE withdrawal_requests_v1 SET status='REJECTED_BY_SUPER_ADMIN' WHERE status='REJECTED'");
        }
        $add = [
            'admin_user' => 'VARCHAR(80) NULL',
            'admin_approved_at' => 'DATETIME NULL',
            'admin_remarks' => 'VARCHAR(500) NULL',
            'super_admin_user' => 'VARCHAR(80) NULL',
            'super_approved_at' => 'DATETIME NULL',
            'super_remarks' => 'VARCHAR(500) NULL',
            'rejection_reason' => 'VARCHAR(500) NULL',
            'payout_at' => 'DATETIME NULL',
            'refunded_at' => 'DATETIME NULL',
        ];
        foreach ($add as $name => $def) {
            if (!isset($cols[$name])) $db->exec("ALTER TABLE withdrawal_requests_v1 ADD COLUMN $name $def");
        }

        $db->exec("CREATE TABLE IF NOT EXISTS withdrawal_request_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_id BIGINT UNSIGNED NOT NULL,
            from_status VARCHAR(40) NULL,
            to_status VARCHAR(40) NOT NULL,
            actor_role VARCHAR(20) NOT NULL,
            actor VARCHAR(80) NOT NULL DEFAULT '',
            remarks VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_wdh_request (request_id, id),
            CONSTRAINT fk_wdh_request FOREIGN KEY (request_id) REFERENCES withdrawal_requests_v1(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // One RESERVE / REFUND / PAYOUT_COMPLETE entry per request: the unique key is the double-refund guard.
        $db->exec("CREATE TABLE IF NOT EXISTS withdrawal_wallet_ledger (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_id BIGINT UNSIGNED NOT NULL,
            customer_id BIGINT UNSIGNED NOT NULL,
            entry_type VARCHAR(20) NOT NULL,
            amount DECIMAL(14,2) NOT NULL,
            available_after DECIMAL(14,2) NOT NULL,
            note VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_wdl_request_entry (request_id, entry_type),
            KEY idx_wdl_customer (customer_id, id),
            CONSTRAINT fk_wdl_request FOREIGN KEY (request_id) REFERENCES withdrawal_requests_v1(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // E-mail outbox: unique per request + event + recipient, so a retry can never send the same message twice.
        $db->exec("CREATE TABLE IF NOT EXISTS withdrawal_email_outbox (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_id BIGINT UNSIGNED NOT NULL,
            event VARCHAR(40) NOT NULL,
            recipient VARCHAR(190) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            body TEXT NOT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'PENDING',
            attempts INT NOT NULL DEFAULT 0,
            last_error VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sent_at DATETIME NULL,
            UNIQUE KEY uq_wde_event (request_id, event, recipient),
            KEY idx_wde_status (status, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$installed = null;
    }

    /** True once the migration has run (new columns present). Lets pages degrade gracefully before that. */
    public static function isInstalled(PDO $db): bool
    {
        if (self::$installed === null) {
            try {
                $ok = (bool)$db->query("SHOW TABLES LIKE 'withdrawal_requests_v1'")->fetchColumn();
                if ($ok) $ok = (bool)$db->query("SHOW COLUMNS FROM withdrawal_requests_v1 LIKE 'rejection_reason'")->fetchColumn();
                if ($ok) $ok = (bool)$db->query("SHOW TABLES LIKE 'withdrawal_wallet_ledger'")->fetchColumn();
                self::$installed = $ok;
            } catch (\Throwable $e) {
                self::$installed = false;
            }
        }
        return self::$installed;
    }

    // ------------------------------------------------------------------ balances -----------------------------------

    /**
     * TransactionService::collectionTotals() runs ensureSchema() the first time it is used in a PHP process, and that issues
     * CREATE TABLE IF NOT EXISTS. DDL commits implicitly in MySQL, which would end our transaction and drop the row lock.
     * So the schema check is done here, before any transaction of ours starts.
     */
    private static function warmLedgerSchema(PDO $db): void
    {
        \TransactionService::collectionTotals($db, 0);
    }

    private static function in(array $list): string
    {
        return "'".implode("','", $list)."'";
    }

    /** Amount held by requests that are not released: pending, in payout, or already paid out. */
    public static function reservedTotal(PDO $db, int $customerId): float
    {
        $st = $db->prepare('SELECT COALESCE(SUM(amount),0) FROM withdrawal_requests_v1 WHERE customer_id=? AND status NOT IN ('.self::in(self::RELEASED).')');
        $st->execute([$customerId]);
        return round((float)$st->fetchColumn(), 2);
    }

    /** Ledger balance (TransactionService::collectionTotals ledger_balance) minus reserved withdrawals. Never below 0. */
    public static function availableBalance(PDO $db, int $customerId): float
    {
        $totals = \TransactionService::collectionTotals($db, $customerId);
        $ledger = round((float)($totals['ledger_balance'] ?? 0), 2);
        return max(0.0, round($ledger - self::reservedTotal($db, $customerId), 2));
    }

    /** @return array{available:float,pending:float,withdrawn:float} */
    public static function customerSummary(PDO $db, int $customerId): array
    {
        $st = $db->prepare('SELECT
            COALESCE(SUM(CASE WHEN status NOT IN ('.self::in(self::RELEASED).") AND status<>'COMPLETED' THEN amount END),0) pending,
            COALESCE(SUM(CASE WHEN status='COMPLETED' THEN amount END),0) withdrawn
            FROM withdrawal_requests_v1 WHERE customer_id=?");
        $st->execute([$customerId]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'available' => self::availableBalance($db, $customerId),
            'pending' => round((float)($r['pending'] ?? 0), 2),
            'withdrawn' => round((float)($r['withdrawn'] ?? 0), 2),
        ];
    }

    public static function minAmount(): float
    {
        return max(0.01, (float)\Env::get('WITHDRAWAL_MIN_AMOUNT', '100'));
    }

    /** 0 means no upper limit. */
    public static function maxAmount(): float
    {
        return max(0.0, (float)\Env::get('WITHDRAWAL_MAX_AMOUNT', '200000'));
    }

    // ------------------------------------------------------------------ customer ----------------------------------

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
        if ($mobile === '' && $email === '') throw new InvalidArgumentException('Mobile number or email is required');
        if ($mobile !== '' && !preg_match('/^[0-9+() -]{7,20}$/', $mobile)) throw new InvalidArgumentException('Mobile number is invalid');
        if ($email !== '' && (self::len($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) throw new InvalidArgumentException('Email is invalid');
        if (!preg_match('/^[A-Za-z0-9_-]{16,80}$/', $requestKey)) throw new InvalidArgumentException('Request token is invalid');
        $min = self::minAmount();
        $max = self::maxAmount();
        if ($amount < $min) throw new InvalidArgumentException('Minimum withdrawal is ₹'.number_format($min, 2));
        if ($max > 0 && $amount > $max) throw new InvalidArgumentException('Maximum withdrawal per request is ₹'.number_format($max, 2));

        self::warmLedgerSchema($db);
        $db->beginTransaction();
        try {
            // Lock the customer row so two simultaneous requests cannot both spend the same balance.
            $lock = $db->prepare('SELECT id,active FROM customers WHERE id=? FOR UPDATE');
            $lock->execute([$customerId]);
            $cust = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$cust) throw new RuntimeException('Customer not found');
            if ((int)($cust['active'] ?? 0) !== 1) throw new RuntimeException('Withdrawals are not available for an inactive or restricted account');

            // Double-click / refresh safety: the same request_key returns the request that already exists.
            $dupe = $db->prepare('SELECT * FROM withdrawal_requests_v1 WHERE customer_id=? AND request_key=? LIMIT 1');
            $dupe->execute([$customerId, $requestKey]);
            $existing = $dupe->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $db->commit();
                return $existing;
            }
            // Same amount to the same account within 2 minutes (e.g. a second tab) is treated as a duplicate.
            $twin = $db->prepare("SELECT request_ref FROM withdrawal_requests_v1 WHERE customer_id=? AND amount=? AND account_last4=? AND status='PENDING_ADMIN_APPROVAL' AND requested_at>=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 MINUTE) LIMIT 1");
            $twin->execute([$customerId, $amount, substr($account, -4)]);
            if ($twin->fetchColumn()) throw new InvalidArgumentException('A similar withdrawal request was just submitted. Please check your request list.');

            $available = self::availableBalance($db, $customerId);
            if (!WithdrawalRequestValidator::validAmount($amount, $available)) {
                throw new InvalidArgumentException('Withdrawal amount exceeds your available balance');
            }

            $ref = 'WDR'.gmdate('YmdHis').strtoupper(bin2hex(random_bytes(4)));
            $enc = \Crypto::encrypt($account);
            if ($enc === '') throw new RuntimeException('Could not securely store the account number');

            $st = $db->prepare("INSERT INTO withdrawal_requests_v1
                (request_ref,customer_id,request_key,amount,available_before,company_name,account_holder_name,account_number_enc,account_last4,bank_name,ifsc,branch_name,branch_address,account_type,mobile,email,status,requested_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'PENDING_ADMIN_APPROVAL',UTC_TIMESTAMP())");
            $st->execute([$ref, $customerId, $requestKey, $amount, $available, $company, $holder, $enc, substr($account, -4), $bank, $ifsc, $branch, $address, $type, $mobile !== '' ? $mobile : null, $email !== '' ? $email : null]);
            $id = (int)$db->lastInsertId();
            self::history($db, $id, null, self::PENDING_ADMIN, 'CUSTOMER', (string)$customerId, 'Request submitted');
            self::ledger($db, $id, $customerId, 'RESERVE', $amount, 'Amount reserved when the request was submitted');
            $db->commit();
            return self::get($db, $id) ?: [];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public static function customerRows(PDO $db, int $customerId): array
    {
        $st = $db->prepare('SELECT id,request_ref,amount,account_last4,bank_name,ifsc,status,bank_utr,rejection_reason,requested_at,payout_at,refunded_at FROM withdrawal_requests_v1 WHERE customer_id=? ORDER BY id DESC LIMIT 200');
        $st->execute([$customerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ------------------------------------------------------------------ admin / super admin reads -----------------

    /** @return array<string,mixed>|null Raw request row (account number still encrypted). */
    public static function get(PDO $db, int $id): ?array
    {
        $st = $db->prepare('SELECT * FROM withdrawal_requests_v1 WHERE id=?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Request list for the Admin and Super Admin screens. The account number is masked here; use detail() to reveal it.
     * @param list<string>|null $statuses
     * @return array<int,array<string,mixed>>
     */
    public static function listRows(PDO $db, ?array $statuses = null, int $limit = 300): array
    {
        $statuses = $statuses === null ? null : array_values(array_intersect($statuses, self::ALL_STATUSES));
        $where = ($statuses !== null && $statuses !== []) ? 'WHERE w.status IN ('.self::in($statuses).')' : '';
        $rows = $db->query("SELECT w.id,w.request_ref,w.customer_id,w.amount,w.company_name,w.account_holder_name,w.account_last4,w.bank_name,w.ifsc,w.status,w.bank_utr,w.requested_at,w.admin_user,w.admin_approved_at,w.admin_remarks,w.super_admin_user,w.super_approved_at,w.super_remarks,w.rejection_reason,c.code customer_code,c.name customer_name
            FROM withdrawal_requests_v1 w JOIN customers c ON c.id=w.customer_id $where ORDER BY w.id DESC LIMIT ".max(1, min(1000, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) $r['account_masked'] = '****'.(string)$r['account_last4'];
        unset($r);
        return $rows;
    }

    /**
     * Full request for the detail screens. The complete account number is included ONLY when $reveal is true.
     * @return array<string,mixed>|null
     */
    public static function detail(PDO $db, int $id, bool $reveal = false): ?array
    {
        $st = $db->prepare('SELECT w.*,c.code customer_code,c.name customer_name,c.email customer_email,c.phone customer_phone FROM withdrawal_requests_v1 w JOIN customers c ON c.id=w.customer_id WHERE w.id=?');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        $plain = \Crypto::decrypt((string)$r['account_number_enc']);
        unset($r['account_number_enc']);
        $r['account_masked'] = $plain !== '' ? WithdrawalRequestValidator::maskAccount($plain) : '****'.(string)$r['account_last4'];
        if ($reveal) $r['account_number'] = $plain !== '' ? $plain : '[DECRYPT ERROR]';
        $summary = self::customerSummary($db, (int)$r['customer_id']);
        $r['wallet_available'] = $summary['available'];
        $r['wallet_pending'] = $summary['pending'];
        $r['wallet_withdrawn'] = $summary['withdrawn'];
        $r['wallet_original'] = round($summary['available'] + $summary['pending'] + $summary['withdrawn'], 2);
        $h = $db->prepare('SELECT from_status,to_status,actor_role,actor,remarks,created_at FROM withdrawal_request_history WHERE request_id=? ORDER BY id');
        $h->execute([$id]);
        $r['history'] = $h->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $l = $db->prepare('SELECT entry_type,amount,available_after,note,created_at FROM withdrawal_wallet_ledger WHERE request_id=? ORDER BY id');
        $l->execute([$id]);
        $r['ledger'] = $l->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return $r;
    }

    /** @return array<string,array{count:int,total:float}> keyed by status (every status present) */
    public static function statusTotals(PDO $db): array
    {
        $out = [];
        foreach (self::ALL_STATUSES as $s) $out[$s] = ['count' => 0, 'total' => 0.0];
        foreach ($db->query('SELECT status,COUNT(*) n,COALESCE(SUM(amount),0) t FROM withdrawal_requests_v1 GROUP BY status') as $r) {
            if (isset($out[$r['status']])) $out[$r['status']] = ['count' => (int)$r['n'], 'total' => round((float)$r['t'], 2)];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> last 30 days, newest first */
    public static function dailyTotals(PDO $db): array
    {
        return $db->query('SELECT DATE(requested_at) d,COUNT(*) n,COALESCE(SUM(amount),0) t,
            COALESCE(SUM(CASE WHEN status=\'COMPLETED\' THEN amount END),0) paid
            FROM withdrawal_requests_v1 WHERE requested_at>=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY) GROUP BY DATE(requested_at) ORDER BY d DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ------------------------------------------------------------------ workflow actions --------------------------

    /** Admin (accountant level) approves: ADMIN_APPROVED, then forwarded to Super Admin as PENDING_SUPER_ADMIN_APPROVAL. */
    public static function adminApprove(PDO $db, int $id, string $adminUser, string $remarks = ''): array
    {
        return self::move($db, $id, [self::PENDING_ADMIN], [self::ADMIN_APPROVED, self::PENDING_SUPER], 'ADMIN', $adminUser, $remarks, [
            'admin_user' => $adminUser, 'admin_approved_at' => true, 'admin_remarks' => self::cut(trim($remarks), 500),
        ], null, 'ADMIN_APPROVED');
    }

    public static function adminReject(PDO $db, int $id, string $adminUser, string $reason): array
    {
        $reason = self::needReason($reason);
        return self::move($db, $id, [self::PENDING_ADMIN], [self::REJECTED_ADMIN], 'ADMIN', $adminUser, $reason, [
            'admin_user' => $adminUser, 'admin_remarks' => $reason, 'rejection_reason' => $reason, 'refunded_at' => true,
        ], 'REFUND', 'ADMIN_REJECTED');
    }

    /** Super Admin final approval: SUPER_ADMIN_APPROVED, then PROCESSING (payout is done by hand). */
    public static function superApprove(PDO $db, int $id, string $superUser, string $remarks = ''): array
    {
        // Maker-checker: the person who gave the Admin approval cannot also give the final approval.
        $row = self::get($db, $id);
        if ($row && trim((string)($row['admin_user'] ?? '')) !== '' && strcasecmp(trim((string)$row['admin_user']), trim($superUser)) === 0) {
            throw new RuntimeException('The same user cannot give both the Admin approval and the final Super Admin approval');
        }
        return self::move($db, $id, [self::PENDING_SUPER], [self::SUPER_APPROVED, self::PROCESSING], 'SUPER_ADMIN', $superUser, $remarks, [
            'super_admin_user' => $superUser, 'super_approved_at' => true, 'super_remarks' => self::cut(trim($remarks), 500),
        ], null, 'SUPER_APPROVED');
    }

    public static function superReject(PDO $db, int $id, string $superUser, string $reason): array
    {
        $reason = self::needReason($reason);
        return self::move($db, $id, [self::PENDING_SUPER], [self::REJECTED_SUPER], 'SUPER_ADMIN', $superUser, $reason, [
            'super_admin_user' => $superUser, 'super_remarks' => $reason, 'rejection_reason' => $reason, 'refunded_at' => true,
        ], 'REFUND', 'SUPER_REJECTED');
    }

    /** The operator has transferred the money and enters the real bank UTR / RRN: COMPLETED. */
    public static function markCompleted(PDO $db, int $id, string $actor, string $utr, string $note = ''): array
    {
        $utr = trim($utr);
        if ($utr === '' || self::len($utr) > 120 || !preg_match('/^[A-Za-z0-9\/_-]+$/', $utr)) {
            throw new InvalidArgumentException('Enter the bank UTR / RRN of the completed transfer (letters and numbers only)');
        }
        return self::move($db, $id, [self::PROCESSING], [self::COMPLETED], 'SUPER_ADMIN', $actor, 'UTR '.$utr.($note !== '' ? ' - '.$note : ''), [
            'bank_utr' => $utr, 'payout_at' => true, 'admin_note' => self::cut(trim($note), 500),
        ], 'PAYOUT_COMPLETE', 'COMPLETED');
    }

    public static function markPayoutFailed(PDO $db, int $id, string $actor, string $reason): array
    {
        $reason = self::needReason($reason);
        return self::move($db, $id, [self::PROCESSING], [self::PAYOUT_FAILED], 'SUPER_ADMIN', $actor, $reason, ['admin_note' => $reason], null, 'PAYOUT_FAILED');
    }

    public static function retryPayout(PDO $db, int $id, string $actor, string $note = ''): array
    {
        return self::move($db, $id, [self::PAYOUT_FAILED], [self::PROCESSING], 'SUPER_ADMIN', $actor, $note !== '' ? $note : 'Payout retried', [], null, null);
    }

    /** Only after a person has confirmed that the bank transfer did NOT go through. Refunds exactly once. */
    public static function refundFailedPayout(PDO $db, int $id, string $actor, string $reason, bool $confirmedNotPaid): array
    {
        if (!$confirmedNotPaid) throw new InvalidArgumentException('Confirm that the payout did not reach the bank account before refunding');
        $reason = self::needReason($reason);
        return self::move($db, $id, [self::PAYOUT_FAILED], [self::REFUND_PENDING, self::REFUNDED], 'SUPER_ADMIN', $actor, $reason, [
            'rejection_reason' => $reason, 'refunded_at' => true,
        ], 'REFUND', 'REFUNDED');
    }

    // ------------------------------------------------------------------ internals ---------------------------------

    private static function needReason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || self::len($reason) > 500) throw new InvalidArgumentException('A reason is required (max 500 characters)');
        return $reason;
    }

    /**
     * The one place a status changes. Locks the row, checks the current status, walks through $steps writing a history row
     * for each, applies $set, writes the ledger entry once, commits, then queues the e-mails.
     * @param list<string> $from allowed current statuses
     * @param list<string> $steps statuses to pass through (the last one is the new status)
     * @param array<string,mixed> $set column => value (true = UTC_TIMESTAMP())
     */
    private static function move(PDO $db, int $id, array $from, array $steps, string $role, string $actor, string $remarks, array $set, ?string $ledgerType, ?string $event): array
    {
        $allowed = ['admin_user', 'admin_approved_at', 'admin_remarks', 'super_admin_user', 'super_approved_at', 'super_remarks', 'rejection_reason', 'payout_at', 'refunded_at', 'bank_utr', 'admin_note'];
        self::warmLedgerSchema($db);
        $db->beginTransaction();
        try {
            $st = $db->prepare('SELECT * FROM withdrawal_requests_v1 WHERE id=? FOR UPDATE');
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Withdrawal request not found');
            $current = (string)$row['status'];
            if (!in_array($current, $from, true)) {
                throw new RuntimeException('This request is no longer waiting for that action (current status: '.$current.')');
            }
            $remarks = self::cut(trim($remarks), 500);
            $prev = $current;
            foreach ($steps as $to) {
                self::history($db, $id, $prev, $to, $role, $actor, $remarks);
                $prev = $to;
            }
            $sets = ['status=?', 'updated_at=UTC_TIMESTAMP()'];
            $vals = [$prev];
            foreach ($set as $col => $val) {
                if (!in_array($col, $allowed, true)) continue;
                if ($val === true) { $sets[] = "$col=UTC_TIMESTAMP()"; } else { $sets[] = "$col=?"; $vals[] = $val; }
            }
            $vals[] = $id;
            $db->prepare('UPDATE withdrawal_requests_v1 SET '.implode(',', $sets).' WHERE id=?')->execute($vals);
            if ($ledgerType !== null) {
                self::ledger($db, $id, (int)$row['customer_id'], $ledgerType, (float)$row['amount'], $remarks !== '' ? $remarks : $ledgerType);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $fresh = self::get($db, $id) ?: [];
        if ($event !== null && $fresh !== []) self::notify($db, $fresh, $event);
        return $fresh;
    }

    private static function history(PDO $db, int $id, ?string $from, string $to, string $role, string $actor, string $remarks): void
    {
        $db->prepare('INSERT INTO withdrawal_request_history(request_id,from_status,to_status,actor_role,actor,remarks,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$id, $from, $to, $role, self::cut($actor, 80), $remarks !== '' ? self::cut($remarks, 500) : null]);
    }

    /** INSERT IGNORE on a unique (request, entry type): a repeated REFUND / COMPLETE cannot create a second entry. */
    private static function ledger(PDO $db, int $id, int $customerId, string $type, float $amount, string $note): void
    {
        $after = self::availableBalance($db, $customerId);
        if ($type === 'RESERVE') $after = max(0.0, round($after, 2));
        $st = $db->prepare('INSERT IGNORE INTO withdrawal_wallet_ledger(request_id,customer_id,entry_type,amount,available_after,note,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())');
        $st->execute([$id, $customerId, $type, number_format($amount, 2, '.', ''), number_format($after, 2, '.', ''), self::cut($note, 255)]);
        if ($type === 'REFUND' && $st->rowCount() === 0) {
            throw new RuntimeException('This withdrawal has already been refunded');
        }
    }

    // ------------------------------------------------------------------ e-mail ------------------------------------

    /** @return array<string,array{ops:string,customer:string}> event => subject text for ops / customer */
    private static function eventText(): array
    {
        return [
            'SUBMITTED' => ['ops' => 'New Customer Wallet Withdrawal Request', 'customer' => 'Your withdrawal request has been received'],
            'ADMIN_APPROVED' => ['ops' => 'Withdrawal approved by Admin - awaiting Super Admin', 'customer' => 'Your withdrawal request passed the first approval'],
            'ADMIN_REJECTED' => ['ops' => 'Withdrawal rejected by Admin', 'customer' => 'Your withdrawal request was rejected'],
            'SUPER_APPROVED' => ['ops' => 'Withdrawal approved by Super Admin - payout processing', 'customer' => 'Your withdrawal is approved and being processed'],
            'SUPER_REJECTED' => ['ops' => 'Withdrawal rejected by Super Admin', 'customer' => 'Your withdrawal request was rejected'],
            'COMPLETED' => ['ops' => 'Withdrawal completed', 'customer' => 'Your withdrawal is complete'],
            'PAYOUT_FAILED' => ['ops' => 'Withdrawal payout failed', 'customer' => 'Your withdrawal payout is under review'],
            'REFUNDED' => ['ops' => 'Withdrawal refunded to wallet', 'customer' => 'Your withdrawal amount was returned to your wallet'],
        ];
    }

    /**
     * Queue (once) and try to send the e-mails for an event: one to WITHDRAWAL_ADMIN_EMAIL and one to the customer.
     * Bodies carry only the masked account number. Never throws; a failure stays in the outbox for retryOutbox().
     * Subject lines start with "YEEDIPAY - ".
     */
    public static function notify(PDO $db, array $request, string $event): void
    {
        try {
            $texts = self::eventText();
            if (!isset($texts[$event])) return;
            $c = $db->prepare('SELECT code,name,email FROM customers WHERE id=?');
            $c->execute([(int)$request['customer_id']]);
            $cust = $c->fetch(PDO::FETCH_ASSOC) ?: [];
            $clean = static fn($v): string => trim((string)preg_replace('/[\r\n]+/', ' ', (string)$v));
            $when = \BankSmsService::formatLocal((string)($request['requested_at'] ?? ''));
            $lines = [
                'Withdrawal Request ID: '.$clean($request['request_ref'] ?? ''),
                'Customer Name:         '.$clean($cust['name'] ?? ''),
                'Customer ID:           '.$clean($cust['code'] ?? ''),
                'Company Name:          '.$clean($request['company_name'] ?? ''),
                'Requested Amount:      Rs.'.number_format((float)($request['amount'] ?? 0), 2),
                'Bank Name:             '.$clean($request['bank_name'] ?? ''),
                'Account Holder Name:   '.$clean($request['account_holder_name'] ?? ''),
                'Account Number:        ****'.$clean($request['account_last4'] ?? ''),
                'IFSC Code:             '.$clean($request['ifsc'] ?? ''),
                'Request Date and Time: '.$when,
                'Current Status:        '.$clean($request['status'] ?? ''),
            ];
            if ($event === 'COMPLETED' && !empty($request['bank_utr'])) $lines[] = 'Bank UTR / RRN:        '.$clean($request['bank_utr']);
            if (in_array($event, ['ADMIN_REJECTED', 'SUPER_REJECTED', 'PAYOUT_FAILED', 'REFUNDED'], true) && !empty($request['rejection_reason'] ?? $request['admin_note'] ?? '')) {
                $lines[] = 'Reason:                '.$clean($request['rejection_reason'] ?: $request['admin_note']);
            }
            $body = implode("\n", $lines)."\n\nFor your security the full account number is never sent by e-mail.\n";
            $ops = trim((string)\Env::get('WITHDRAWAL_ADMIN_EMAIL', ''));
            $to = [];
            if ($ops !== '') $to[$ops] = 'YEEDIPAY - '.$texts[$event]['ops'];
            $cm = trim((string)($request['email'] ?? '')) !== '' ? trim((string)$request['email']) : trim((string)($cust['email'] ?? ''));
            if ($cm !== '' && strcasecmp($cm, $ops) !== 0) $to[$cm] = 'YEEDIPAY - '.$texts[$event]['customer'];
            $ins = $db->prepare('INSERT IGNORE INTO withdrawal_email_outbox(request_id,event,recipient,subject,body,status,created_at) VALUES(?,?,?,?,?,\'PENDING\',UTC_TIMESTAMP())');
            foreach ($to as $addr => $subject) $ins->execute([(int)$request['id'], $event, $addr, $subject, $body]);
            self::retryOutbox($db, (int)$request['id']);
            if ($event === 'SUBMITTED') {
                $db->prepare('UPDATE withdrawal_requests_v1 SET emailed_at=UTC_TIMESTAMP() WHERE id=? AND emailed_at IS NULL')->execute([(int)$request['id']]);
            }
        } catch (\Throwable $e) {
            try { \Log::warning('payment', 'withdrawal e-mail queue failed', ['request_id' => (int)($request['id'] ?? 0), 'event' => $event, 'error' => substr($e->getMessage(), 0, 160)]); } catch (\Throwable $e2) {}
        }
    }

    /** Send PENDING / FAILED outbox rows (max 5 attempts each). Safe to run repeatedly, e.g. from cron. Returns messages sent. */
    public static function retryOutbox(PDO $db, ?int $requestId = null): int
    {
        $sql = "SELECT id,recipient,subject,body,attempts FROM withdrawal_email_outbox WHERE status IN ('PENDING','FAILED') AND attempts<5".($requestId !== null ? ' AND request_id='.(int)$requestId : '').' ORDER BY id LIMIT 50';
        $sent = 0;
        foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $m) {
            // Claim the row first so two runners cannot send the same message.
            $claim = $db->prepare("UPDATE withdrawal_email_outbox SET attempts=attempts+1 WHERE id=? AND status IN ('PENDING','FAILED') AND attempts=?");
            $claim->execute([(int)$m['id'], (int)$m['attempts']]);
            if ($claim->rowCount() !== 1) continue;
            $ok = false;
            try { $ok = \EmailService::sendNow((string)$m['recipient'], (string)$m['subject'], (string)$m['body']); } catch (\Throwable $e) { $ok = false; }
            if ($ok) {
                $db->prepare("UPDATE withdrawal_email_outbox SET status='SENT',sent_at=UTC_TIMESTAMP(),last_error=NULL WHERE id=?")->execute([(int)$m['id']]);
                $sent++;
            } else {
                $db->prepare("UPDATE withdrawal_email_outbox SET status='FAILED',last_error='mail() returned false or SMTP is not configured' WHERE id=?")->execute([(int)$m['id']]);
                try { \Log::warning('payment', 'withdrawal e-mail not sent', ['outbox_id' => (int)$m['id'], 'attempt' => (int)$m['attempts'] + 1]); } catch (\Throwable $e) {}
            }
        }
        return $sent;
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
