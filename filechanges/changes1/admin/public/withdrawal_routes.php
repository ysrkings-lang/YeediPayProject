<?php
declare(strict_types=1);

/**
 * Admin dashboard: Wallet Management (accountant-level verification of customer withdrawal requests).
 * Reads and updates the same withdrawal_requests_v1 record the Customer and Super Admin screens use.
 * @var PDO $db
 * @var string $path
 * @var string $method
 * @var string $actor
 */
if ($path === '/admin/withdrawal-requests' || preg_match('#^/admin/withdrawal-requests/(\d+)(?:/(approve|reject))?$#', $path, $wdm)) {
    require_once __DIR__.'/../../app/WithdrawalRequestValidator.php';
    require_once __DIR__.'/../../app/WithdrawalRequestService.php';
    $wdReady = \App\WithdrawalRequestService::isInstalled($db);

    if ($path === '/admin/withdrawal-requests' && $method === 'GET') {
        $tabs = [
            'overview' => 'Wallet Overview',
            'requests' => 'Withdrawal Requests',
            'pending' => 'Pending Approvals',
            'approved' => 'Approved Withdrawals',
            'rejected' => 'Rejected Withdrawals',
            'completed' => 'Completed Withdrawals',
            'history' => 'Withdrawal History',
            'reports' => 'Withdrawal Reports',
        ];
        $tab = (string)($_GET['tab'] ?? 'requests');
        if (!isset($tabs[$tab])) $tab = 'requests';
        $S = \App\WithdrawalRequestService::class;
        $filter = match ($tab) {
            'pending' => [$S::PENDING_ADMIN],
            'approved' => [$S::ADMIN_APPROVED, $S::PENDING_SUPER, $S::SUPER_APPROVED, $S::PROCESSING, $S::PAYOUT_FAILED],
            'rejected' => [$S::REJECTED_ADMIN, $S::REJECTED_SUPER, $S::REFUND_PENDING, $S::REFUNDED],
            'completed' => [$S::COMPLETED],
            'history' => [$S::COMPLETED, $S::REJECTED_ADMIN, $S::REJECTED_SUPER, $S::REFUND_PENDING, $S::REFUNDED, $S::CANCELLED],
            default => null,
        };
        view(__DIR__.'/../views/withdrawal_requests.php', [
            'title' => 'Wallet Management',
            'wdReady' => $wdReady,
            'tabs' => $tabs,
            'tab' => $tab,
            'rows' => ($wdReady && !in_array($tab, ['overview', 'reports'], true)) ? $S::listRows($db, $filter) : [],
            'totals' => $wdReady ? $S::statusTotals($db) : [],
            'daily' => ($wdReady && $tab === 'reports') ? $S::dailyTotals($db) : [],
            'detail' => null,
        ]);
    }

    if (isset($wdm[1]) && $method === 'GET' && !isset($wdm[2])) {
        $d = $wdReady ? \App\WithdrawalRequestService::detail($db, (int)$wdm[1], false) : null;
        if (!$d) throw new RuntimeException('Withdrawal request not found');
        view(__DIR__.'/../views/withdrawal_requests.php', [
            'title' => 'Withdrawal '.$d['request_ref'],
            'wdReady' => true, 'tabs' => [], 'tab' => '', 'rows' => [], 'totals' => [], 'daily' => [], 'detail' => $d,
        ]);
    }

    if (isset($wdm[1], $wdm[2]) && $method === 'POST') {
        require_csrf();
        if (!$wdReady) throw new RuntimeException('Withdrawal workflow is not set up yet (run bin/migrate_withdrawal_workflow.php)');
        $wdId = (int)$wdm[1];
        try {
            if ($wdm[2] === 'approve') {
                \App\WithdrawalRequestService::adminApprove($db, $wdId, $actor, (string)($_POST['remarks'] ?? ''));
                Audit::add($db, $actor, 'WITHDRAWAL_ADMIN_APPROVED', 'id='.$wdId);
                flash('ok', 'Approved and forwarded to Super Admin.');
            } else {
                \App\WithdrawalRequestService::adminReject($db, $wdId, $actor, (string)($_POST['reason'] ?? ''));
                Audit::add($db, $actor, 'WITHDRAWAL_ADMIN_REJECTED', 'id='.$wdId);
                flash('ok', 'Request rejected and the amount was returned to the customer wallet.');
            }
        } catch (InvalidArgumentException | RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/admin/withdrawal-requests/'.$wdId);
    }
}
