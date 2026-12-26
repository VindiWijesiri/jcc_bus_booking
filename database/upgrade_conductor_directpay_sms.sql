-- =====================================================================
-- JCC.LK - Upgrade Migration:
--   1. Separate Conductor Logins & Bus Assignments
--   2. Passenger Boarding Check-in Columns on booking_seats
--   3. Text.lk SMS Integration Settings & sms_logs
--   4. DirectPay Card Payment Gateway Settings & payment_gateway_logs
-- Safe to run multiple times (idempotent).
-- =====================================================================

USE `jcc_enterprise_db`;
SET NAMES utf8mb4;

-- 1. Conductor role & permission
INSERT IGNORE INTO `roles` (`name`, `slug`, `description`, `is_system`)
VALUES ('Conductor', 'conductor', 'Dedicated mobile portal access to view assigned bus bookings, seat map and real-time updates', 1);

INSERT IGNORE INTO `permissions` (`module`, `name`, `slug`, `description`)
VALUES ('conductor', 'Access Conductor Portal', 'conductor.portal', 'View real-time seat map and passenger manifest for assigned buses only');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM roles r, permissions p
WHERE r.slug = 'conductor' AND p.slug = 'conductor.portal';

-- Also grant conductor.portal to Super Admin
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM roles r, permissions p
WHERE r.slug = 'super_admin' AND p.slug = 'conductor.portal';

-- 2. Conductor <-> Bus assignments table (many-to-many)
CREATE TABLE IF NOT EXISTS `conductor_bus_assignments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `bus_id` INT UNSIGNED NOT NULL,
  `assigned_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_conductor_bus` (`user_id`, `bus_id`),
  KEY `idx_cba_bus` (`bus_id`),
  CONSTRAINT `fk_cba_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cba_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Add boarding check-in tracking to booking_seats
ALTER TABLE `booking_seats`
  ADD COLUMN IF NOT EXISTS `is_boarded` TINYINT(1) NOT NULL DEFAULT 0 AFTER `lock_expires_at`,
  ADD COLUMN IF NOT EXISTS `boarded_at` DATETIME DEFAULT NULL AFTER `is_boarded`,
  ADD COLUMN IF NOT EXISTS `boarded_by` INT UNSIGNED DEFAULT NULL AFTER `boarded_at`;

-- 4. Text.lk SMS logs table
CREATE TABLE IF NOT EXISTS `sms_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` BIGINT UNSIGNED DEFAULT NULL,
  `recipient` VARCHAR(30) NOT NULL,
  `sender_id` VARCHAR(30) DEFAULT NULL,
  `trigger_event` VARCHAR(60) NOT NULL DEFAULT 'manual',
  `message` TEXT NOT NULL,
  `http_code` INT DEFAULT NULL,
  `status` ENUM('sent','failed','skipped') NOT NULL DEFAULT 'skipped',
  `api_response` TEXT DEFAULT NULL,
  `error_message` VARCHAR(255) DEFAULT NULL,
  `sent_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sms_booking` (`booking_id`),
  KEY `idx_sms_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Payment Gateway Webhook / Callback Logs (DirectPay reconciliation)
CREATE TABLE IF NOT EXISTS `payment_gateway_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `gateway` VARCHAR(40) NOT NULL DEFAULT 'directpay',
  `booking_ref` VARCHAR(60) DEFAULT NULL,
  `transaction_id` VARCHAR(120) DEFAULT NULL,
  `event_type` VARCHAR(60) NOT NULL DEFAULT 'callback',
  `signature_valid` TINYINT(1) DEFAULT NULL,
  `status` VARCHAR(40) DEFAULT NULL,
  `payload` LONGTEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pgl_ref` (`booking_ref`),
  KEY `idx_pgl_tx` (`transaction_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. DirectPay & Text.lk Default Settings
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('directpay_mode', 'disabled', 'directpay'),
('directpay_merchant_id', '', 'directpay'),
('directpay_api_key', '', 'directpay'),
('directpay_secret_key', '', 'directpay'),
('directpay_currency', 'LKR', 'directpay'),
('directpay_sandbox_url', 'https://dev.directpay.lk/v1/mpg/api/external', 'directpay'),
('directpay_live_url', 'https://pay.directpay.lk/v1/mpg/api/external', 'directpay'),
('directpay_sandbox_sdk', 'https://cdn.directpay.lk/dev/v1/directpayCardPayment.js', 'directpay'),
('directpay_live_sdk', 'https://cdn.directpay.lk/v1/directpayCardPayment.js', 'directpay'),
('sms_enabled', '0', 'sms'),
('sms_provider', 'text.lk', 'sms'),
('sms_api_url', 'https://app.text.lk/api/v3/sms/send', 'sms'),
('sms_api_token', '', 'sms'),
('sms_sender_id', 'JCCExpress', 'sms'),
('sms_tpl_pending', 'Dear {name}, your seat booking {ref} on {bus} ({reg}) for {date} {time} ({from} to {to}, Seats: {seats}) is RESERVED (Cash Pending: LKR {total}). Pay at boarding/counter. Ticket: {ticket_url} - JCC Express', 'sms'),
('sms_tpl_confirmed', 'Dear {name}, your booking {ref} on {bus} ({reg}) is CONFIRMED & PAID (LKR {total}). Date: {date} {time}, {from} to {to}, Seats: {seats}. E-Ticket: {ticket_url} - Thank you! JCC Express', 'sms');
