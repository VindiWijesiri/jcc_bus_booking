-- ============================================================================
-- JCC.LK - Garage & Repairs + Fuel Management Vendor, Credit & Attachment Upgrade
-- ============================================================================

ALTER TABLE `vendors`
  MODIFY COLUMN `vendor_type` ENUM('garage','fuel_station','tyre_shop','battery_shop','oil_kade','spare_parts','other') NOT NULL DEFAULT 'other';

ALTER TABLE `maintenance_records`
  ADD COLUMN `vendor_id` INT UNSIGNED NULL AFTER `bus_id`,
  ADD COLUMN `vendor_name` VARCHAR(150) NULL AFTER `vendor_id`,
  ADD COLUMN `payment_method` ENUM('cash','bank','cheque','credit','card') NOT NULL DEFAULT 'cash' AFTER `cost`,
  ADD COLUMN `payment_ref` VARCHAR(80) NULL AFTER `payment_method`,
  ADD COLUMN `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `payment_ref`,
  ADD COLUMN `balance_due` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `paid_amount`,
  ADD COLUMN `payment_status` ENUM('paid','partial','unpaid') NOT NULL DEFAULT 'paid' AFTER `balance_due`,
  ADD COLUMN `synced_to_expenses` TINYINT(1) NOT NULL DEFAULT 0 AFTER `payment_status`,
  ADD COLUMN `expense_id` BIGINT UNSIGNED NULL AFTER `synced_to_expenses`,
  ADD COLUMN `payable_id` BIGINT UNSIGNED NULL AFTER `expense_id`;

ALTER TABLE `fuel_records`
  ADD COLUMN `vendor_id` INT UNSIGNED NULL AFTER `bus_id`,
  ADD COLUMN `vendor_name` VARCHAR(150) NULL AFTER `vendor_id`,
  ADD COLUMN `payment_method` ENUM('cash','bank','cheque','credit','card') NOT NULL DEFAULT 'cash' AFTER `total_cost`,
  ADD COLUMN `payment_ref` VARCHAR(80) NULL AFTER `payment_method`,
  ADD COLUMN `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `payment_ref`,
  ADD COLUMN `balance_due` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `paid_amount`,
  ADD COLUMN `payment_status` ENUM('paid','partial','unpaid') NOT NULL DEFAULT 'paid' AFTER `balance_due`,
  ADD COLUMN `synced_to_expenses` TINYINT(1) NOT NULL DEFAULT 0 AFTER `payment_status`,
  ADD COLUMN `expense_id` BIGINT UNSIGNED NULL AFTER `synced_to_expenses`,
  ADD COLUMN `payable_id` BIGINT UNSIGNED NULL AFTER `expense_id`;
