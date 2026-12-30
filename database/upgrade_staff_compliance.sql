-- ============================================================================
-- JCC.LK - Staff / Driver / Conductor Extended Compliance & Payroll Fields
-- Adds: ntc_number, epf_number, etf_number, salary_method (monthly/daily),
--       driver_license_photo, conductor_license_photo, conductor_licence_expiry
-- (Note: staff.photo_path, staff.address, staff.licence_number, staff.licence_expiry already exist)
-- ============================================================================

ALTER TABLE `staff`
  ADD COLUMN `ntc_number` VARCHAR(60) NULL AFTER `licence_expiry`,
  ADD COLUMN `epf_number` VARCHAR(60) NULL AFTER `ntc_number`,
  ADD COLUMN `etf_number` VARCHAR(60) NULL AFTER `epf_number`,
  ADD COLUMN `salary_method` ENUM('monthly','daily') NOT NULL DEFAULT 'monthly' AFTER `basic_salary`,
  ADD COLUMN `conductor_licence_expiry` DATE NULL AFTER `licence_expiry`,
  ADD COLUMN `driver_license_photo` VARCHAR(255) NULL AFTER `photo_path`,
  ADD COLUMN `conductor_license_photo` VARCHAR(255) NULL AFTER `driver_license_photo`;
