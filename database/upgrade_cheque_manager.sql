-- JCC.LK - Cheque Payment Manager Upgrade
-- Safe, additive migration extending `cheque_payments` for full Excel ledger & 1-31 day tracking.

ALTER TABLE cheque_payments
    MODIFY COLUMN cheque_status ENUM('issued','pending','cleared','bounced','cancelled') NOT NULL DEFAULT 'issued',
    MODIFY COLUMN cheque_photo_path VARCHAR(255) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS due_date DATE NULL AFTER issue_date,
    ADD COLUMN IF NOT EXISTS purpose VARCHAR(180) NULL AFTER bank_branch;
