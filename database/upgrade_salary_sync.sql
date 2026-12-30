-- ============================================================================
-- JCC.LK - Daily Operations -> Staff Advances Auto-Sync & Monthly Salary Limit
-- ============================================================================

ALTER TABLE `staff`
  ADD COLUMN `monthly_salary_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `salary_method`;

ALTER TABLE `staff_advances`
  ADD COLUMN `operation_id` BIGINT UNSIGNED NULL AFTER `staff_id`,
  ADD COLUMN `source_type` ENUM('manual','daily_operation_driver','daily_operation_conductor') NOT NULL DEFAULT 'manual' AFTER `operation_id`,
  ADD KEY `idx_staff_adv_op` (`operation_id`, `source_type`);
