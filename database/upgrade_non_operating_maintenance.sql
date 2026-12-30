-- ============================================================================
-- JCC.LK - Non-Operating / Maintenance Expense Management Migration
-- Adds:
--   1. Expense category: "Non-Operating Day / Maintenance"
--   2. Settings: maint_item_photo_required (0 = optional, 1 = mandatory)
--   3. maintenance_expenses (offline-first sync idempotency via client_tx_id)
--   4. bank_ledger_entries (bank account outflow/inflow ledger)
--   5. supplier_payables (credit / loan payable ledger)
--   6. cheque_payments (cheque register with mandatory photo & status)
-- ============================================================================

INSERT IGNORE INTO `expense_categories` (`name`, `slug`, `description`, `is_system`)
VALUES (
    'Non-Operating Day / Maintenance',
    'non-operating-maintenance',
    'Expenses incurred on non-operating days: liner replacements, spare parts, servicing, and repairs',
    1
);

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`)
VALUES
    ('maint_item_photo_required', '0', 'maintenance'),
    ('maint_issued_by_default', 'Jayathissa Lanka Enterprises (Pvt) Ltd.', 'maintenance'),
    ('maint_authorized_by_default', 'N.A.P.C.M. Jayathissa', 'maintenance');

CREATE TABLE IF NOT EXISTS `maintenance_expenses` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `client_tx_id` VARCHAR(80) NOT NULL,
    `expense_ref` VARCHAR(40) NOT NULL,
    `bus_id` INT UNSIGNED NOT NULL,
    `vehicle_reg` VARCHAR(40) NOT NULL,
    `expense_category` VARCHAR(100) NOT NULL DEFAULT 'Non-Operating Day / Maintenance',
    `sub_category` VARCHAR(80) NOT NULL DEFAULT 'Repairs',
    `description` TEXT NULL,
    `supplier_payee` VARCHAR(150) NULL,
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `expense_date` DATE NOT NULL,
    `expense_time` TIME NOT NULL,
    `funding_source` ENUM('bank_account','previous_trip_revenue','credit_loan','cheque','cash_in_hand') NOT NULL,
    `bank_account_id` INT UNSIGNED NULL,
    `linked_operation_id` BIGINT UNSIGNED NULL,
    `linked_trip_label` VARCHAR(120) NULL,
    `due_date` DATE NULL,
    `item_photo_path` VARCHAR(255) NULL,
    `bill_photo_path` VARCHAR(255) NULL,
    `cheque_photo_path` VARCHAR(255) NULL,
    `cloud_expense_id` BIGINT UNSIGNED NULL,
    `maintenance_record_id` BIGINT UNSIGNED NULL,
    `cash_tx_id` BIGINT UNSIGNED NULL,
    `bank_ledger_id` BIGINT UNSIGNED NULL,
    `payable_id` BIGINT UNSIGNED NULL,
    `cheque_id` BIGINT UNSIGNED NULL,
    `sync_status` ENUM('synced','pending','failed') NOT NULL DEFAULT 'synced',
    `sync_attempts` INT UNSIGNED NOT NULL DEFAULT 1,
    `sync_error` VARCHAR(255) NULL,
    `synced_at` DATETIME NULL,
    `issued_by` VARCHAR(150) NOT NULL DEFAULT 'Jayathissa Lanka Enterprises (Pvt) Ltd.',
    `authorized_by` VARCHAR(150) NOT NULL DEFAULT 'N.A.P.C.M. Jayathissa',
    `terminal_id` VARCHAR(80) NOT NULL DEFAULT 'UNKNOWN-TERMINAL',
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maint_exp_client_tx` (`client_tx_id`),
    UNIQUE KEY `uq_maint_exp_ref` (`expense_ref`),
    KEY `idx_maint_exp_bus_date` (`bus_id`, `expense_date`),
    KEY `idx_maint_exp_funding` (`funding_source`),
    KEY `idx_maint_exp_sync` (`sync_status`),
    CONSTRAINT `fk_maint_exp_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_maint_exp_bank` FOREIGN KEY (`bank_account_id`) REFERENCES `bank_accounts` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_maint_exp_op` FOREIGN KEY (`linked_operation_id`) REFERENCES `daily_operations` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_maint_exp_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bank_ledger_entries` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `entry_ref` VARCHAR(50) NOT NULL,
    `bank_account_id` INT UNSIGNED NOT NULL,
    `entry_date` DATE NOT NULL,
    `direction` ENUM('in','out') NOT NULL DEFAULT 'out',
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `bus_id` INT UNSIGNED NULL,
    `source_module` VARCHAR(60) NOT NULL,
    `source_id` BIGINT UNSIGNED NOT NULL,
    `cheque_no` VARCHAR(60) NULL,
    `description` VARCHAR(255) NOT NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bank_ledger_ref` (`entry_ref`),
    UNIQUE KEY `uq_bank_ledger_source` (`source_module`, `source_id`, `direction`),
    KEY `idx_bank_ledger_acct_date` (`bank_account_id`, `entry_date`),
    CONSTRAINT `fk_bank_ledger_acct` FOREIGN KEY (`bank_account_id`) REFERENCES `bank_accounts` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `supplier_payables` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payable_ref` VARCHAR(50) NOT NULL,
    `supplier_name` VARCHAR(150) NOT NULL,
    `bus_id` INT UNSIGNED NULL,
    `source_module` VARCHAR(60) NOT NULL,
    `source_id` BIGINT UNSIGNED NOT NULL,
    `original_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `balance_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `due_date` DATE NULL,
    `status` ENUM('open','partial','settled') NOT NULL DEFAULT 'open',
    `notes` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_payable_ref` (`payable_ref`),
    UNIQUE KEY `uq_payable_source` (`source_module`, `source_id`),
    KEY `idx_payable_status` (`status`),
    KEY `idx_payable_supplier` (`supplier_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cheque_payments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cheque_number` VARCHAR(60) NOT NULL,
    `issue_date` DATE NOT NULL,
    `payee_name` VARCHAR(150) NOT NULL,
    `bank_branch` VARCHAR(180) NOT NULL,
    `bank_account_id` INT UNSIGNED NULL,
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `cheque_status` ENUM('issued','cleared','pending') NOT NULL DEFAULT 'issued',
    `cheque_photo_path` VARCHAR(255) NOT NULL,
    `bus_id` INT UNSIGNED NULL,
    `source_module` VARCHAR(60) NOT NULL,
    `source_id` BIGINT UNSIGNED NOT NULL,
    `cleared_at` DATETIME NULL,
    `notes` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cheque_source` (`source_module`, `source_id`),
    KEY `idx_cheque_number` (`cheque_number`),
    KEY `idx_cheque_status` (`cheque_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
