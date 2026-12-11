-- YEEDIPAY Priority-1 Multi-QR exact-amount routing
ALTER TABLE bank_profiles ADD COLUMN IF NOT EXISTS route_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER enabled;
ALTER TABLE bank_profiles ADD COLUMN IF NOT EXISTS sms_device_row_id BIGINT UNSIGNED NULL AFTER route_enabled;
ALTER TABLE bank_profiles ADD COLUMN IF NOT EXISTS route_account_last4 CHAR(4) NULL AFTER sms_device_row_id;
ALTER TABLE bank_profiles ADD COLUMN IF NOT EXISTS last_assigned_at DATETIME NULL AFTER route_account_last4;

ALTER TABLE transactions ADD COLUMN IF NOT EXISTS route_sms_device_row_id BIGINT UNSIGNED NULL AFTER bank_id;
ALTER TABLE transactions ADD COLUMN IF NOT EXISTS route_account_last4 CHAR(4) NULL AFTER route_sms_device_row_id;
ALTER TABLE transactions ADD COLUMN IF NOT EXISTS route_reserved_until DATETIME NULL AFTER route_account_last4;

-- Run only once if your MySQL/MariaDB version does not support IF NOT EXISTS for indexes.
-- CREATE INDEX idx_bank_payment_route ON bank_profiles(route_enabled, enabled, sms_device_row_id, rotation_order);
-- CREATE INDEX idx_txn_route_amount ON transactions(route_sms_device_row_id, status, requested_amount, route_reserved_until);
-- CREATE INDEX idx_txn_bank_amount ON transactions(bank_id, status, requested_amount, created_at);

CREATE TABLE IF NOT EXISTS gsm_gateway_port_map (
  port_key VARCHAR(32) PRIMARY KEY,
  device_row_id BIGINT UNSIGNED NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL,
  INDEX idx_gsm_port_device(device_row_id,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
