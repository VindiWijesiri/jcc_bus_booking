-- ============================================================================
-- JCC.LK - Daily Operations -> Fuel Management Auto-Sync Schema
-- ============================================================================

ALTER TABLE `fuel_records`
  ADD COLUMN `operation_id` BIGINT UNSIGNED NULL AFTER `bus_id`,
  ADD KEY `idx_fuel_op` (`operation_id`);

ALTER TABLE `daily_operations`
  ADD COLUMN `fuel_type` VARCHAR(40) NULL AFTER `fuel_expense`,
  ADD COLUMN `fuel_litres` DECIMAL(10,2) NULL AFTER `fuel_type`,
  ADD COLUMN `fuel_unit_price` DECIMAL(15,2) NULL AFTER `fuel_litres`,
  ADD COLUMN `fuel_vendor_id` INT UNSIGNED NULL AFTER `fuel_unit_price`,
  ADD COLUMN `fuel_payment_method` ENUM('cash','bank','cheque','credit','card') NOT NULL DEFAULT 'cash' AFTER `fuel_vendor_id`,
  ADD COLUMN `fuel_slip_path` VARCHAR(255) NULL AFTER `expense_attachment_path`;
