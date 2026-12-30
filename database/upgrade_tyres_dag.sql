-- ============================================================================
-- JCC.LK - Upgraded Tyre Management & Dag (Retread / Re-cap) History Schema
-- ============================================================================

CREATE TABLE IF NOT EXISTS `tyre_attachments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tyre_id` BIGINT UNSIGNED NOT NULL,
    `label` VARCHAR(120) NOT NULL DEFAULT 'Attachment',
    `file_path` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tyre_att_tyre` (`tyre_id`),
    CONSTRAINT `fk_tyre_att_tyre` FOREIGN KEY (`tyre_id`) REFERENCES `tyre_records` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tyre_dag_history` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tyre_id` BIGINT UNSIGNED NOT NULL,
    `dag_number` INT UNSIGNED NOT NULL DEFAULT 1,
    `vendor_id` INT UNSIGNED NULL,
    `vendor_name` VARCHAR(150) NULL,
    `dag_cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `handover_date` DATE NOT NULL,
    `received_date` DATE NULL,
    `expected_return_date` DATE NULL,
    `tread_pattern` VARCHAR(120) NULL,
    `payment_method` ENUM('cash','bank','cheque','credit','card') NOT NULL DEFAULT 'cash',
    `payment_ref` VARCHAR(80) NULL,
    `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `balance_due` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `payment_status` ENUM('paid','partial','unpaid') NOT NULL DEFAULT 'paid',
    `bill_attachment_path` VARCHAR(255) NULL,
    `expense_id` BIGINT UNSIGNED NULL,
    `payable_id` BIGINT UNSIGNED NULL,
    `notes` TEXT NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_dag_tyre` (`tyre_id`),
    KEY `idx_dag_expected` (`expected_return_date`),
    CONSTRAINT `fk_dag_tyre` FOREIGN KEY (`tyre_id`) REFERENCES `tyre_records` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
