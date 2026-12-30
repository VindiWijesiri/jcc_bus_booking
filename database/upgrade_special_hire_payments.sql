-- ============================================================================
-- JCC.LK - Trip / Special Hire Quotations: Advance, Balance, Payment Method, Confirm/Cancel/Full Payment
-- ============================================================================

ALTER TABLE `special_hire_enquiries`
  MODIFY COLUMN `quotation_status` ENUM('new','quoted','approved','confirmed','completed','rejected','converted','cancelled') NOT NULL DEFAULT 'new',
  ADD COLUMN `advance_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `quoted_amount`,
  ADD COLUMN `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `advance_amount`,
  ADD COLUMN `balance_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `paid_amount`,
  ADD COLUMN `payment_method` ENUM('cash','bank','cheque','card') NOT NULL DEFAULT 'cash' AFTER `balance_amount`,
  ADD COLUMN `payment_ref` VARCHAR(80) NULL AFTER `payment_method`,
  ADD COLUMN `payment_status` ENUM('unpaid','advance_paid','paid_full') NOT NULL DEFAULT 'unpaid' AFTER `payment_ref`,
  ADD COLUMN `confirmed_at` DATETIME NULL AFTER `converted_operation_id`,
  ADD COLUMN `completed_at` DATETIME NULL AFTER `confirmed_at`;
