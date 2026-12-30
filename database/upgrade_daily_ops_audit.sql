-- JCC.LK - Daily Operations Historical Date, Soft-Delete & Complete Audit Trail Upgrade
-- Safe, additive migration preserving all existing records and relationships.

ALTER TABLE daily_operations
    ADD COLUMN IF NOT EXISTS is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER is_demo,
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL AFTER is_deleted,
    ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED NULL AFTER deleted_at,
    ADD COLUMN IF NOT EXISTS delete_reason VARCHAR(255) NULL AFTER deleted_by,
    ADD COLUMN IF NOT EXISTS modified_by INT UNSIGNED NULL AFTER approved_at,
    ADD COLUMN IF NOT EXISTS last_modified_at DATETIME NULL AFTER modified_by,
    ADD COLUMN IF NOT EXISTS last_modify_reason VARCHAR(255) NULL AFTER last_modified_at,
    ADD COLUMN IF NOT EXISTS terminal_id VARCHAR(80) NULL AFTER last_modify_reason;

ALTER TABLE daily_operations
    ADD INDEX IF NOT EXISTS idx_daily_ops_del_date (is_deleted, operation_date);

CREATE TABLE IF NOT EXISTS operation_audit_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operation_id BIGINT UNSIGNED NOT NULL,
    operation_ref VARCHAR(40) NOT NULL,
    action ENUM('create','edit','approve','reject','soft_delete','restore') NOT NULL,
    original_operating_date DATE NOT NULL,
    actor_user_id INT UNSIGNED NULL,
    actor_name VARCHAR(150) NOT NULL,
    authorized_by_user_id INT UNSIGNED NULL,
    authorized_by_name VARCHAR(150) NULL,
    reason VARCHAR(255) NULL,
    terminal_id VARCHAR(80) NULL,
    old_values_json LONGTEXT NULL,
    new_values_json LONGTEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_oah_op (operation_id),
    INDEX idx_oah_date (original_operating_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
