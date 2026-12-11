-- YEEDIPAY Withdrawal Request V1
-- ADDITIVE ONLY: does not alter payments, settlements, statements, QR or Bank SMS tables.
--
-- NAME CHANGE vs the original patch: the patch called this table `withdrawal_requests`, but the project
-- already has a table with that name (created by app/WalletService.php, with different columns), so this
-- table is `withdrawal_requests_v1`. Index and foreign-key names are renamed as well (foreign-key names
-- must be unique across the whole database).
--
-- Timestamps are written in UTC (UTC_TIMESTAMP()), like the rest of YEEDIPAY, and shown in local time.

CREATE TABLE IF NOT EXISTS withdrawal_requests_v1 (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_ref VARCHAR(40) NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    request_key VARCHAR(80) NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    available_before DECIMAL(14,2) NOT NULL,
    company_name VARCHAR(190) NOT NULL,
    account_holder_name VARCHAR(190) NOT NULL,
    account_number_enc TEXT NOT NULL,
    account_last4 CHAR(4) NOT NULL,
    bank_name VARCHAR(190) NOT NULL,
    ifsc VARCHAR(11) NOT NULL,
    branch_name VARCHAR(190) NOT NULL,
    branch_address VARCHAR(500) NOT NULL,
    account_type ENUM('SAVINGS','CURRENT') NOT NULL,
    mobile VARCHAR(20) NULL,
    email VARCHAR(190) NULL,
    status ENUM('REQUESTED','PROCESSING','PAID','REJECTED','CANCELLED') NOT NULL DEFAULT 'REQUESTED',
    bank_utr VARCHAR(120) NULL,
    admin_note VARCHAR(500) NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processing_at DATETIME NULL,
    paid_at DATETIME NULL,
    rejected_at DATETIME NULL,
    emailed_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_wdv1_ref (request_ref),
    UNIQUE KEY uq_wdv1_request_key (customer_id, request_key),
    KEY idx_wdv1_customer_status (customer_id, status, requested_at),
    KEY idx_wdv1_status_date (status, requested_at),
    CONSTRAINT fk_wdv1_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
