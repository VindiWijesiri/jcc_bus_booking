-- ============================================================================
-- JCC.LK - Detailed Quotation PDF Fields (Meters, Rates, Parking, Expressway Tolls)
-- ============================================================================

ALTER TABLE `special_hire_enquiries`
  ADD COLUMN `via_route` VARCHAR(150) NULL AFTER `destination`,
  ADD COLUMN `purpose` VARCHAR(180) NULL AFTER `via_route`,
  ADD COLUMN `start_meter_km` DECIMAL(10,2) NULL AFTER `required_vehicle`,
  ADD COLUMN `end_meter_km` DECIMAL(10,2) NULL AFTER `start_meter_km`,
  ADD COLUMN `journey_total_km` DECIMAL(10,2) NULL AFTER `end_meter_km`,
  ADD COLUMN `standard_rate_km` DECIMAL(12,2) NULL AFTER `journey_total_km`,
  ADD COLUMN `special_rate_km` DECIMAL(12,2) NULL AFTER `standard_rate_km`,
  ADD COLUMN `parking_days` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `special_rate_km`,
  ADD COLUMN `parking_rate` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `parking_days`,
  ADD COLUMN `expressway_json` LONGTEXT NULL AFTER `parking_rate`;

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
  ('quote_bank_name', 'Seylan Bank', 'quotation'),
  ('quote_bank_holder', 'N.A.P.C.M Jayathissa', 'quotation'),
  ('quote_bank_branch', 'Dehiattakandiya', 'quotation'),
  ('quote_bank_account', '029013278860120', 'quotation'),
  ('quote_hotline', '0774370039 / 0784370039', 'quotation'),
  ('quote_address', 'No. 367, Muruthagaspitiya, Dehiattakandiya, Sri Lanka 32150', 'quotation');
