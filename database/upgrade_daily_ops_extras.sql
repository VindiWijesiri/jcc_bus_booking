-- ============================================================================
-- JCC.LK - Daily Operations Extended Expenses & Multi-Attachment Migration
-- Adds:
--   - runner_fee, log_sheet_fee, foods_expense on daily_operations
--   - income_sheet_path, bank_slip_path, expense_attachment_path on daily_operations
--   - operation_attachments table for unlimited extra attachments
-- ============================================================================

CREATE TABLE IF NOT EXISTS `operation_attachments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `operation_id` BIGINT UNSIGNED NOT NULL,
    `label` VARCHAR(120) NOT NULL DEFAULT 'Attachment',
    `file_path` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_op_att_op` (`operation_id`),
    CONSTRAINT `fk_op_att_operation` FOREIGN KEY (`operation_id`) REFERENCES `daily_operations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
