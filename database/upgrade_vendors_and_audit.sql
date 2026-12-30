-- ============================================================================
-- JCC.LK - Vendors & Supplier Mini Ledger + Sensitive Export Audit Log
-- Safe, idempotent migration (preserves all existing data & relationships)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `vendors` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `vendor_code` VARCHAR(30) NOT NULL,
    `name` VARCHAR(160) NOT NULL,
    `vendor_type` ENUM('garage','fuel_station','battery_shop','oil_kade','spare_parts','other') NOT NULL DEFAULT 'other',
    `contact_person` VARCHAR(120) NULL,
    `phone` VARCHAR(40) NULL,
    `email` VARCHAR(150) NULL,
    `address` VARCHAR(255) NULL,
    `notes` TEXT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_vendor_code` (`vendor_code`),
    KEY `idx_vendor_type` (`vendor_type`),
    KEY `idx_vendor_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_export_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL,
    `user_name` VARCHAR(150) NULL,
    `report_type` VARCHAR(100) NOT NULL,
    `report_ref` VARCHAR(60) NOT NULL,
    `export_format` VARCHAR(20) NOT NULL DEFAULT 'csv',
    `filters_json` TEXT NULL,
    `terminal_id` VARCHAR(80) NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_export_user_date` (`user_id`, `created_at`),
    KEY `idx_export_type` (`report_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
