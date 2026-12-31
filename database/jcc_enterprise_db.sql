-- =====================================================================
-- JCC.LK - JAYATHISSA LANKA ENTERPRISES (PVT) LTD.
-- Enterprise Resource Management & Online Bus Booking Database
-- Database: jcc_enterprise_db
-- Compatible with MySQL 5.7+ / MySQL 8.0+ / MariaDB 10.4+ (XAMPP & Bluehost)
-- Charset: utf8mb4 (Full Sinhala & English Unicode support)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `jcc_enterprise_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `jcc_enterprise_db`;

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+05:30";
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. ROLES, PERMISSIONS & USERS
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module` VARCHAR(60) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_permissions_slug` (`slug`),
  KEY `idx_permissions_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`role_id`, `permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_code` VARCHAR(30) NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `nic` VARCHAR(30) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `position` VARCHAR(80) NOT NULL,
  `staff_type` ENUM('super_admin','admin','manager','accountant','driver','conductor','mechanic','operational_staff','customer_support') NOT NULL DEFAULT 'operational_staff',
  `joining_date` DATE DEFAULT NULL,
  `basic_salary` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `licence_number` VARCHAR(60) DEFAULT NULL,
  `licence_expiry` DATE DEFAULT NULL,
  `employment_status` ENUM('active','on_leave','suspended','resigned') NOT NULL DEFAULT 'active',
  `photo_path` VARCHAR(255) DEFAULT NULL,
  `emergency_contact` VARCHAR(100) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_staff_code` (`employee_code`),
  KEY `idx_staff_type` (`staff_type`),
  KEY `idx_staff_status` (`employment_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT UNSIGNED NOT NULL,
  `staff_id` INT UNSIGNED DEFAULT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `avatar_path` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `last_login_ip` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`),
  KEY `idx_users_role` (`role_id`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_users_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(150) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_la_lookup` (`email`, `ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(150) NOT NULL,
  `token_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pr_email` (`email`),
  KEY `idx_pr_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. FLEET, ROUTES, STOPS, SCHEDULES & FARES
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `buses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bus_code` VARCHAR(30) NOT NULL,
  `service_name` VARCHAR(150) NOT NULL,
  `registration_no` VARCHAR(40) NOT NULL,
  `ntc_permit_no` VARCHAR(60) DEFAULT NULL,
  `vehicle_type` VARCHAR(120) NOT NULL,
  `seat_capacity` INT UNSIGNED NOT NULL DEFAULT 54,
  `seat_layout_type` VARCHAR(40) NOT NULL DEFAULT '2x3_normal',
  `main_route_label` VARCHAR(255) NOT NULL,
  `is_ac` TINYINT(1) NOT NULL DEFAULT 0,
  `default_driver_id` INT UNSIGNED DEFAULT NULL,
  `default_conductor_id` INT UNSIGNED DEFAULT NULL,
  `insurance_expiry` DATE DEFAULT NULL,
  `fitness_expiry` DATE DEFAULT NULL,
  `revenue_licence_expiry` DATE DEFAULT NULL,
  `permit_expiry` DATE DEFAULT NULL,
  `odometer_km` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active','coming_soon','maintenance','inactive') NOT NULL DEFAULT 'active',
  `photo_path` VARCHAR(255) DEFAULT NULL,
  `amenities` TEXT DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `gps_device_id` VARCHAR(80) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_buses_code` (`bus_code`),
  UNIQUE KEY `uk_buses_reg` (`registration_no`),
  KEY `idx_buses_status` (`status`),
  CONSTRAINT `fk_buses_driver` FOREIGN KEY (`default_driver_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_buses_conductor` FOREIGN KEY (`default_conductor_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bus_seats` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bus_id` INT UNSIGNED NOT NULL,
  `seat_number` VARCHAR(15) NOT NULL,
  `row_number` INT UNSIGNED NOT NULL,
  `col_position` TINYINT UNSIGNED NOT NULL,
  `seat_type` ENUM('standard','window','aisle','front','back','driver','door') NOT NULL DEFAULT 'standard',
  `is_bookable` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bus_seat` (`bus_id`, `seat_number`),
  CONSTRAINT `fk_seats_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `routes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bus_id` INT UNSIGNED DEFAULT NULL,
  `route_code` VARCHAR(40) NOT NULL,
  `route_name` VARCHAR(180) NOT NULL,
  `origin` VARCHAR(100) NOT NULL,
  `destination` VARCHAR(100) NOT NULL,
  `distance_km` DECIMAL(8,2) DEFAULT NULL,
  `direction_label` VARCHAR(120) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_routes_code` (`route_code`),
  KEY `idx_routes_bus` (`bus_id`),
  CONSTRAINT `fk_routes_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `route_stops` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `route_id` INT UNSIGNED NOT NULL,
  `stop_order` INT UNSIGNED NOT NULL,
  `stop_name_en` VARCHAR(150) NOT NULL,
  `stop_name_si` VARCHAR(150) DEFAULT NULL,
  `is_timing_point` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_stops_route_order` (`route_id`, `stop_order`),
  CONSTRAINT `fk_stops_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bus_schedules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bus_id` INT UNSIGNED NOT NULL,
  `route_id` INT UNSIGNED NOT NULL,
  `schedule_name` VARCHAR(150) NOT NULL,
  `direction` ENUM('outbound','inbound') NOT NULL DEFAULT 'outbound',
  `origin` VARCHAR(100) NOT NULL,
  `destination` VARCHAR(100) NOT NULL,
  `departure_time` TIME NOT NULL,
  `arrival_time` TIME DEFAULT NULL,
  `operating_days` VARCHAR(80) NOT NULL DEFAULT 'Daily',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sched_bus` (`bus_id`),
  KEY `idx_sched_route` (`route_id`),
  CONSTRAINT `fk_sched_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sched_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `schedule_stop_times` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `schedule_id` INT UNSIGNED NOT NULL,
  `stop_order` INT UNSIGNED NOT NULL,
  `stop_name` VARCHAR(150) NOT NULL,
  `stop_name_si` VARCHAR(150) DEFAULT NULL,
  `stop_time` TIME NOT NULL,
  `time_note` VARCHAR(120) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sst_sched` (`schedule_id`, `stop_order`),
  CONSTRAINT `fk_sst_sched` FOREIGN KEY (`schedule_id`) REFERENCES `bus_schedules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fare_stages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bus_id` INT UNSIGNED NOT NULL,
  `route_id` INT UNSIGNED NOT NULL,
  `stage_order` INT UNSIGNED NOT NULL,
  `stop_name_en` VARCHAR(150) NOT NULL,
  `stop_name_si` VARCHAR(150) DEFAULT NULL,
  `fare_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fare_bus_route` (`bus_id`, `route_id`, `stage_order`),
  CONSTRAINT `fk_fare_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fare_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fare_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `fare_stage_id` INT UNSIGNED DEFAULT NULL,
  `bus_id` INT UNSIGNED NOT NULL,
  `route_id` INT UNSIGNED NOT NULL,
  `stop_name_en` VARCHAR(150) NOT NULL,
  `old_fare` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `new_fare` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `changed_by` INT UNSIGNED DEFAULT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `changed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fh_bus` (`bus_id`),
  CONSTRAINT `fk_fh_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. ONLINE BOOKINGS, PAYMENTS & SPECIAL HIRE
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `bookings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_ref` VARCHAR(30) NOT NULL,
  `bus_id` INT UNSIGNED NOT NULL,
  `route_id` INT UNSIGNED NOT NULL,
  `schedule_id` INT UNSIGNED DEFAULT NULL,
  `travel_date` DATE NOT NULL,
  `boarding_stage_id` INT UNSIGNED DEFAULT NULL,
  `destination_stage_id` INT UNSIGNED DEFAULT NULL,
  `boarding_stop` VARCHAR(150) NOT NULL,
  `destination_stop` VARCHAR(150) NOT NULL,
  `departure_time` TIME DEFAULT NULL,
  `passenger_count` INT UNSIGNED NOT NULL DEFAULT 1,
  `fare_per_seat` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_fare` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `contact_name` VARCHAR(150) NOT NULL,
  `contact_phone` VARCHAR(30) NOT NULL,
  `contact_email` VARCHAR(150) DEFAULT NULL,
  `nic_passport` VARCHAR(40) DEFAULT NULL,
  `emergency_contact` VARCHAR(60) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `booking_status` ENUM('pending','locked','reserved','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending',
  `payment_status` ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `lock_expires_at` DATETIME DEFAULT NULL,
  `qr_token` VARCHAR(80) NOT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_booking_ref` (`booking_ref`),
  UNIQUE KEY `uk_booking_qr` (`qr_token`),
  KEY `idx_bookings_lookup` (`bus_id`, `travel_date`, `booking_status`),
  KEY `idx_bookings_phone` (`contact_phone`),
  CONSTRAINT `fk_bookings_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_bookings_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_bookings_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `bus_schedules` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `booking_passengers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` BIGINT UNSIGNED NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `nic_passport` VARCHAR(40) DEFAULT NULL,
  `seat_number` VARCHAR(15) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bp_booking` (`booking_id`),
  CONSTRAINT `fk_bp_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `booking_seats` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` BIGINT UNSIGNED NOT NULL,
  `bus_id` INT UNSIGNED NOT NULL,
  `schedule_id` INT UNSIGNED DEFAULT NULL,
  `travel_date` DATE NOT NULL,
  `seat_number` VARCHAR(15) NOT NULL,
  `seat_status` ENUM('locked','reserved','confirmed','cancelled') NOT NULL DEFAULT 'locked',
  `lock_key` VARCHAR(120) DEFAULT NULL,
  `lock_expires_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_active_seat_lock` (`lock_key`),
  KEY `idx_bs_booking` (`booking_id`),
  KEY `idx_bs_lookup` (`bus_id`, `schedule_id`, `travel_date`, `seat_number`, `seat_status`),
  CONSTRAINT `fk_bs_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bs_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` BIGINT UNSIGNED NOT NULL,
  `payment_ref` VARCHAR(60) NOT NULL,
  `gateway` VARCHAR(50) NOT NULL DEFAULT 'manual_pending',
  `gateway_tx_id` VARCHAR(120) DEFAULT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `currency` VARCHAR(10) NOT NULL DEFAULT 'LKR',
  `payment_method` ENUM('card','bank_transfer','qr_pay','cash','gateway') NOT NULL DEFAULT 'bank_transfer',
  `status` ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `gateway_payload` TEXT DEFAULT NULL,
  `verified_by` INT UNSIGNED DEFAULT NULL,
  `verified_at` DATETIME DEFAULT NULL,
  `paid_at` DATETIME DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payment_ref` (`payment_ref`),
  KEY `idx_pay_booking` (`booking_id`),
  CONSTRAINT `fk_pay_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pay_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `booking_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` BIGINT UNSIGNED NOT NULL,
  `request_type` ENUM('cancellation','date_change','seat_change') NOT NULL,
  `requested_details` TEXT NOT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `admin_response` TEXT DEFAULT NULL,
  `handled_by` INT UNSIGNED DEFAULT NULL,
  `handled_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_br_booking` (`booking_id`),
  CONSTRAINT `fk_br_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `special_hire_enquiries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enquiry_ref` VARCHAR(30) NOT NULL,
  `customer_name` VARCHAR(150) NOT NULL,
  `mobile` VARCHAR(30) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `journey_date` DATE NOT NULL,
  `return_date` DATE DEFAULT NULL,
  `pickup_location` VARCHAR(180) NOT NULL,
  `destination` VARCHAR(180) NOT NULL,
  `passenger_count` INT UNSIGNED NOT NULL DEFAULT 1,
  `required_vehicle` VARCHAR(120) DEFAULT NULL,
  `bus_id` INT UNSIGNED DEFAULT NULL,
  `journey_description` TEXT DEFAULT NULL,
  `additional_requirements` TEXT DEFAULT NULL,
  `assigned_staff_id` INT UNSIGNED DEFAULT NULL,
  `quoted_amount` DECIMAL(15,2) DEFAULT NULL,
  `quotation_status` ENUM('new','quoted','approved','rejected','converted','cancelled') NOT NULL DEFAULT 'new',
  `admin_notes` TEXT DEFAULT NULL,
  `converted_operation_id` BIGINT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_she_ref` (`enquiry_ref`),
  KEY `idx_she_status` (`quotation_status`),
  CONSTRAINT `fk_she_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_she_staff` FOREIGN KEY (`assigned_staff_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contact_enquiries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `subject` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('new','in_progress','resolved') NOT NULL DEFAULT 'new',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. DAILY OPERATIONS & FINANCE
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `daily_operations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `operation_ref` VARCHAR(40) NOT NULL,
  `operation_date` DATE NOT NULL,
  `bus_id` INT UNSIGNED NOT NULL,
  `route_id` INT UNSIGNED DEFAULT NULL,
  `driver_id` INT UNSIGNED DEFAULT NULL,
  `conductor_id` INT UNSIGNED DEFAULT NULL,
  `trip_number` VARCHAR(30) NOT NULL DEFAULT 'Trip 1',
  `ticket_income` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `other_income` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_income` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `fuel_expense` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `driver_expense` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `conductor_expense` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `terminal_fee` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `maintenance_expense` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `other_expense` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_expense` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `net_profit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `banked_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `cash_remaining` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `notes` TEXT DEFAULT NULL,
  `attachment_path` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
  `submitted_by` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_op_ref` (`operation_ref`),
  KEY `idx_op_date_bus` (`operation_date`, `bus_id`),
  KEY `idx_op_status` (`status`),
  CONSTRAINT `fk_op_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_op_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_op_driver` FOREIGN KEY (`driver_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_op_conductor` FOREIGN KEY (`conductor_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `operation_income` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `operation_id` BIGINT UNSIGNED NOT NULL,
  `income_type` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_oi_op` (`operation_id`),
  CONSTRAINT `fk_oi_op` FOREIGN KEY (`operation_id`) REFERENCES `daily_operations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `operation_expenses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `operation_id` BIGINT UNSIGNED NOT NULL,
  `expense_type` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_oe_op` (`operation_id`),
  CONSTRAINT `fk_oe_op` FOREIGN KEY (`operation_id`) REFERENCES `daily_operations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bank_accounts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bank_name` VARCHAR(120) NOT NULL,
  `branch` VARCHAR(120) DEFAULT NULL,
  `account_name` VARCHAR(150) NOT NULL,
  `account_number` VARCHAR(60) NOT NULL,
  `opening_balance` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bank_acc_no` (`account_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bank_deposits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `deposit_ref` VARCHAR(40) NOT NULL,
  `deposit_date` DATE NOT NULL,
  `bank_account_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `slip_number` VARCHAR(80) DEFAULT NULL,
  `bus_id` INT UNSIGNED DEFAULT NULL,
  `operation_id` BIGINT UNSIGNED DEFAULT NULL,
  `reference_note` VARCHAR(180) DEFAULT NULL,
  `attachment_path` VARCHAR(255) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `reconciliation_status` ENUM('pending','verified','discrepancy') NOT NULL DEFAULT 'pending',
  `verified_by` INT UNSIGNED DEFAULT NULL,
  `verified_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bd_ref` (`deposit_ref`),
  KEY `idx_bd_date` (`deposit_date`),
  CONSTRAINT `fk_bd_bank` FOREIGN KEY (`bank_account_id`) REFERENCES `bank_accounts` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_bd_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_bd_op` FOREIGN KEY (`operation_id`) REFERENCES `daily_operations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expense_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_exp_cat_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expenses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `expense_ref` VARCHAR(40) NOT NULL,
  `expense_date` DATE NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `bus_id` INT UNSIGNED DEFAULT NULL,
  `operation_id` BIGINT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash','bank','cheque','card') NOT NULL DEFAULT 'cash',
  `vendor` VARCHAR(150) DEFAULT NULL,
  `receipt_path` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_expense_ref` (`expense_ref`),
  KEY `idx_exp_date_cat` (`expense_date`, `category_id`),
  KEY `idx_exp_bus` (`bus_id`),
  CONSTRAINT `fk_exp_cat` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_exp_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_exp_op` FOREIGN KEY (`operation_id`) REFERENCES `daily_operations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cash_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tx_ref` VARCHAR(60) NOT NULL,
  `tx_date` DATE NOT NULL,
  `tx_type` ENUM('opening_balance','cash_income','cash_expense','bank_deposit','cash_withdrawal','cash_transfer') NOT NULL,
  `direction` ENUM('in','out') NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `bus_id` INT UNSIGNED DEFAULT NULL,
  `source_module` VARCHAR(60) DEFAULT NULL,
  `source_id` BIGINT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL,
  `attachment_path` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cash_ref` (`tx_ref`),
  KEY `idx_cash_date_type` (`tx_date`, `tx_type`),
  KEY `idx_cash_source` (`source_module`, `source_id`),
  CONSTRAINT `fk_cash_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. SALARIES, ADVANCES & LOANS
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `salaries` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_id` INT UNSIGNED NOT NULL,
  `salary_month` CHAR(7) NOT NULL COMMENT 'YYYY-MM',
  `basic_salary` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `allowances` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `advance_deduction` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `other_deductions` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `net_salary` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('pending','partial','paid') NOT NULL DEFAULT 'pending',
  `notes` TEXT DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_staff_month` (`staff_id`, `salary_month`),
  CONSTRAINT `fk_sal_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `salary_payments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `salary_id` BIGINT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash','bank','cheque') NOT NULL DEFAULT 'cash',
  `reference` VARCHAR(100) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sp_salary` (`salary_id`),
  CONSTRAINT `fk_sp_salary` FOREIGN KEY (`salary_id`) REFERENCES `salaries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff_advances` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_id` INT UNSIGNED NOT NULL,
  `advance_date` DATE NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `repaid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `reason` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('outstanding','partial','settled') NOT NULL DEFAULT 'outstanding',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sa_staff` (`staff_id`),
  CONSTRAINT `fk_sa_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `advance_repayments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `advance_id` BIGINT UNSIGNED NOT NULL,
  `salary_id` BIGINT UNSIGNED DEFAULT NULL,
  `repayment_date` DATE NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `method` ENUM('salary_deduction','cash','bank') NOT NULL DEFAULT 'salary_deduction',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ar_adv` (`advance_id`),
  CONSTRAINT `fk_ar_adv` FOREIGN KEY (`advance_id`) REFERENCES `staff_advances` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ar_sal` FOREIGN KEY (`salary_id`) REFERENCES `salaries` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `loans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_code` VARCHAR(40) NOT NULL,
  `lender` VARCHAR(150) NOT NULL,
  `purpose` VARCHAR(255) NOT NULL,
  `bus_id` INT UNSIGNED DEFAULT NULL,
  `principal_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `interest_rate` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `start_date` DATE NOT NULL,
  `installment_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `payment_frequency` ENUM('monthly','weekly','quarterly','yearly') NOT NULL DEFAULT 'monthly',
  `next_due_date` DATE DEFAULT NULL,
  `remaining_principal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active','settled','overdue','defaulted') NOT NULL DEFAULT 'active',
  `notes` TEXT DEFAULT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_loan_code` (`loan_code`),
  CONSTRAINT `fk_loans_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `loan_installments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_id` INT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `total_paid` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `principal_portion` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `interest_portion` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash','bank','cheque') NOT NULL DEFAULT 'bank',
  `reference` VARCHAR(100) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_li_loan` (`loan_id`),
  CONSTRAINT `fk_li_loan` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. MAINTENANCE, TYRES, FUEL & DOCUMENTS
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `maintenance_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bus_id` INT UNSIGNED NOT NULL,
  `repair_date` DATE NOT NULL,
  `repair_type` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL,
  `garage_name` VARCHAR(150) DEFAULT NULL,
  `mechanic_name` VARCHAR(150) DEFAULT NULL,
  `cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `invoice_no` VARCHAR(80) DEFAULT NULL,
  `invoice_path` VARCHAR(255) DEFAULT NULL,
  `next_service_date` DATE DEFAULT NULL,
  `odometer_km` DECIMAL(12,2) DEFAULT NULL,
  `status` ENUM('scheduled','in_progress','completed') NOT NULL DEFAULT 'completed',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mr_bus_date` (`bus_id`, `repair_date`),
  CONSTRAINT `fk_mr_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tyre_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tyre_code` VARCHAR(40) NOT NULL,
  `bus_id` INT UNSIGNED NOT NULL,
  `position` VARCHAR(60) NOT NULL,
  `brand` VARCHAR(100) NOT NULL,
  `serial_number` VARCHAR(80) DEFAULT NULL,
  `purchase_date` DATE DEFAULT NULL,
  `cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `installation_date` DATE DEFAULT NULL,
  `removal_date` DATE DEFAULT NULL,
  `mileage_km` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `condition_status` ENUM('new','good','fair','worn','replaced','scrapped') NOT NULL DEFAULT 'good',
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_tyre_code` (`tyre_code`),
  KEY `idx_tyre_bus` (`bus_id`),
  CONSTRAINT `fk_tyre_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fuel_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bus_id` INT UNSIGNED NOT NULL,
  `fuel_date` DATE NOT NULL,
  `fuel_type` ENUM('Auto Diesel','Super Diesel','Petrol 92','Petrol 95','Other') NOT NULL DEFAULT 'Auto Diesel',
  `litres` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `unit_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `odometer_km` DECIMAL(12,2) DEFAULT NULL,
  `fuel_station` VARCHAR(150) DEFAULT NULL,
  `receipt_path` VARCHAR(255) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fuel_bus_date` (`bus_id`, `fuel_date`),
  CONSTRAINT `fk_fuel_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `documents` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category` ENUM('bus_registration','ntc_permit','revenue_licence','insurance','fitness','driver_licence','conductor_licence','employee_doc','financial_doc','other') NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `entity_type` ENUM('bus','staff','company','finance') NOT NULL DEFAULT 'company',
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `document_no` VARCHAR(100) DEFAULT NULL,
  `issue_date` DATE DEFAULT NULL,
  `expiry_date` DATE DEFAULT NULL,
  `file_path` VARCHAR(255) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `uploaded_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_doc_expiry` (`expiry_date`),
  KEY `idx_doc_entity` (`entity_type`, `entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. GPS, NOTIFICATIONS, AUDIT, CMS & SETTINGS
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `gps_positions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bus_id` INT UNSIGNED NOT NULL,
  `device_id` VARCHAR(80) DEFAULT NULL,
  `latitude` DECIMAL(10,7) NOT NULL,
  `longitude` DECIMAL(10,7) NOT NULL,
  `speed_kmh` DECIMAL(6,2) DEFAULT NULL,
  `heading` DECIMAL(6,2) DEFAULT NULL,
  `journey_status` VARCHAR(60) DEFAULT 'moving',
  `recorded_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gps_bus_time` (`bus_id`, `recorded_at`),
  CONSTRAINT `fk_gps_bus` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `type` VARCHAR(50) NOT NULL DEFAULT 'info',
  `title` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_read` (`is_read`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `user_name` VARCHAR(150) DEFAULT NULL,
  `action` VARCHAR(60) NOT NULL,
  `module` VARCHAR(80) NOT NULL,
  `record_id` VARCHAR(60) DEFAULT NULL,
  `old_value` LONGTEXT DEFAULT NULL,
  `new_value` LONGTEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_module` (`module`, `record_id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_time` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `website_content` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `content_key` VARCHAR(100) NOT NULL,
  `section` VARCHAR(60) NOT NULL DEFAULT 'general',
  `title` VARCHAR(255) DEFAULT NULL,
  `content` LONGTEXT DEFAULT NULL,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_wc_key` (`content_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `testimonials` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `author_name` VARCHAR(80) NOT NULL,
  `author_place` VARCHAR(80) NOT NULL DEFAULT '',
  `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `review_text` VARCHAR(600) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `testimonials` (`author_name`, `author_place`, `rating`, `review_text`)
SELECT * FROM (
    SELECT 'Nimal Perera' AS author_name, 'Dehiattakandiya' AS author_place, 5 AS rating, 'The coach was clean and left on time. Booking my seat online and showing the QR ticket was simple.' AS review_text
    UNION ALL SELECT 'Sanduni Jayasuriya', 'Mahiyanganaya', 5, 'Comfortable ride to Kandy. The driver was careful and the staff answered my call quickly.'
    UNION ALL SELECT 'Ruwan Silva', 'Colombo', 4, 'Good express service from Colombo. Seats were comfortable and the fare matched what I saw online.'
    UNION ALL SELECT 'Fathima Rizvi', 'Kandy', 5, 'I travel with my family and the reserved seats made the trip easy. Would book Jayathissa Lanka Express again.'
    UNION ALL SELECT 'Kasun Bandara', 'Nuwaragala', 5, 'Clear timetable and a smooth journey. The bus was on time and the conductor was polite.'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `testimonials` LIMIT 1);

CREATE TABLE IF NOT EXISTS `homepage_banners` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(150) NOT NULL DEFAULT '',
  `video_path` VARCHAR(255) NOT NULL,
  `poster_path` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_banner_active` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `business_divisions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `tagline` VARCHAR(180) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `icon_class` VARCHAR(80) NOT NULL DEFAULT 'fa-solid fa-building',
  `link_url` VARCHAR(255) DEFAULT NULL,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `faqs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category` VARCHAR(100) NOT NULL,
  `question` VARCHAR(500) NOT NULL,
  `answer` TEXT NOT NULL,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_faq_cat` (`category`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` LONGTEXT DEFAULT NULL,
  `setting_group` VARCHAR(60) NOT NULL DEFAULT 'general',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- SEED DATA
-- =====================================================================

-- Roles
INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `is_system`) VALUES
(1, 'Super Admin', 'super_admin', 'Complete unrestricted system access including roles, audit logs and settings', 1),
(2, 'Admin', 'admin', 'General administration across website, fleet, bookings and operations', 1),
(3, 'Manager', 'manager', 'Fleet, bookings, daily operations and employee management', 1),
(4, 'Accountant', 'accountant', 'Finance, cash book, expenses, bank deposits, salaries, loans and reports', 1),
(5, 'Operation Staff', 'operation_staff', 'Daily operations entry and passenger booking management', 1),
(6, 'Customer Support', 'customer_support', 'Passenger enquiries, special hire and booking assistance', 1);

-- Permissions
INSERT INTO `permissions` (`id`, `module`, `name`, `slug`) VALUES
(1, 'dashboard', 'View Dashboard', 'dashboard.view'),
(2, 'operations', 'View Operations', 'operations.view'),
(3, 'operations', 'Manage Operations', 'operations.manage'),
(4, 'operations', 'Approve Operations', 'operations.approve'),
(5, 'buses', 'View Fleet & Routes', 'buses.view'),
(6, 'buses', 'Manage Fleet, Routes & Fares', 'buses.manage'),
(7, 'bookings', 'View Bookings', 'bookings.view'),
(8, 'bookings', 'Manage Bookings', 'bookings.manage'),
(9, 'maintenance', 'Manage Maintenance & Fuel', 'maintenance.manage'),
(10, 'finance', 'View Finance', 'finance.view'),
(11, 'finance', 'Manage Finance', 'finance.manage'),
(12, 'employees', 'View Staff', 'employees.view'),
(13, 'employees', 'Manage Staff & Salaries', 'employees.manage'),
(14, 'documents', 'Manage Documents', 'documents.manage'),
(15, 'reports', 'View & Export Reports', 'reports.view'),
(16, 'settings', 'Manage Settings', 'settings.manage'),
(17, 'roles', 'Manage Roles & Permissions', 'roles.manage'),
(18, 'audit', 'View Audit Logs', 'audit.view'),
(19, 'gps', 'View GPS Tracking', 'gps.view'),
(20, 'website', 'Manage Website Content', 'website.manage');

-- Grant all permissions to Super Admin (1)
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, `id` FROM `permissions`;

-- Admin (2)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(2,1),(2,2),(2,3),(2,4),(2,5),(2,6),(2,7),(2,8),(2,9),(2,10),(2,11),(2,12),(2,13),(2,14),(2,15),(2,16),(2,18),(2,19),(2,20);

-- Manager (3)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(3,1),(3,2),(3,3),(3,4),(3,5),(3,6),(3,7),(3,8),(3,9),(3,12),(3,14),(3,15),(3,19);

-- Accountant (4)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(4,1),(4,2),(4,5),(4,7),(4,10),(4,11),(4,12),(4,13),(4,14),(4,15);

-- Operation Staff (5)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(5,1),(5,2),(5,3),(5,5),(5,7),(5,8),(5,19);

-- Customer Support (6)
INSERT INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(6,1),(6,5),(6,7),(6,8);

-- Staff (including Super Admin profile & sample crew marked clearly)
INSERT INTO `staff` (`id`, `employee_code`, `full_name`, `nic`, `address`, `phone`, `email`, `position`, `staff_type`, `joining_date`, `basic_salary`, `employment_status`, `is_demo`) VALUES
(1, 'JCC-EMP-001', 'System Administrator', NULL, '367, Muruthagaspitiya, Dehiattakandiya', '078 39 700 39', 'admin@jcc.lk', 'Managing Director', 'super_admin', '2024-01-01', 0.00, 'active', 0),
(2, 'JCC-EMP-002', 'Demo Driver - Bus 01', '851234567V', 'Dehiattakandiya', '071 000 0001', NULL, 'Senior Driver', 'driver', '2024-03-01', 95000.00, 'active', 1),
(3, 'JCC-EMP-003', 'Demo Conductor - Bus 01', '901234567V', 'Siripura', '071 000 0002', NULL, 'Conductor', 'conductor', '2024-03-01', 68000.00, 'active', 1),
(4, 'JCC-EMP-004', 'Demo Driver - Bus 02', '871234567V', 'Mahiyanganaya', '071 000 0003', NULL, 'Driver', 'driver', '2024-05-01', 88000.00, 'active', 1),
(5, 'JCC-EMP-005', 'Demo Conductor - Bus 02', '921234567V', 'Dehiattakandiya', '071 000 0004', NULL, 'Conductor', 'conductor', '2024-05-01', 62800.00, 'active', 1),
(6, 'JCC-EMP-006', 'Demo Driver - Bus 03', '881234567V', 'Siripura', '071 000 0005', NULL, 'Driver', 'driver', '2024-06-01', 78000.00, 'active', 1),
(7, 'JCC-EMP-007', 'Demo Conductor - Bus 03', '941234567V', 'Girandurukotte', '071 000 0006', NULL, 'Conductor', 'conductor', '2024-06-01', 58000.00, 'active', 1);

-- Default Super Admin User (Password: Admin@JCC2026 - CHANGE IMMEDIATELY AFTER FIRST LOGIN)
INSERT INTO `users` (`id`, `role_id`, `staff_id`, `full_name`, `email`, `phone`, `password_hash`, `is_active`) VALUES
(1, 1, 1, 'JCC Super Admin', 'admin@jcc.lk', '078 39 700 39', '$2y$10$wYhaBZIlS/RMDgSoZAJjG.UOnIO4Xr.qn0FSCfqZxAqvenxQTSE0u', 1);

-- ---------------------------------------------------------------------
-- 4 INDEPENDENT BUS PROFILES
-- ---------------------------------------------------------------------
INSERT INTO `buses` (`id`, `bus_code`, `service_name`, `registration_no`, `ntc_permit_no`, `vehicle_type`, `seat_capacity`, `seat_layout_type`, `main_route_label`, `is_ac`, `default_driver_id`, `default_conductor_id`, `status`, `amenities`, `description`) VALUES
(1, 'NC 7431', 'JAYATHISSA LANKA EXPRESS – NC 7431', 'EP – NC 7431', 'A11307', 'Lanka Ashok Leyland DS', 59, '2x3_59', 'Nuwaragala → Siripura → Dehiaththakandiya → Mahiyanganaya → Kandy', 0, 2, 3, 'active', 'Reclining Comfort Seats, Luggage Rack, USB Charging Ready, Reading Lights, Experienced Crew', 'Daily long-distance inter-provincial service connecting Nuwaragala, Siripura, Dehiaththakandiya and Mahiyanganaya directly to Kandy.'),
(2, 'ND 3774', 'JAYATHISSA LANKA EXPRESS – ND 3774', 'EP – ND 3774', NULL, 'Lanka Ashok Leyland DS', 54, '2x3_54', 'Ihala Yakkure → Siripura → Dehiaththakandiya → Mahiyanganaya', 0, 4, 5, 'active', 'Comfortable Seating, Spacious Baggage Storage, On-Time Departures, Trusted Local Crew', 'Dedicated daily regional service running morning and afternoon trips between Ihala Yakkure, Siripura, Dehiaththakandiya and Mahiyanganaya.'),
(3, 'HW 9897', 'JAYATHISSA LANKA EXPRESS – HW 9897', 'EP – HW 9897', NULL, 'Lanka Ashok Leyland DS', 54, '2x3_54', 'Ihala Yakkure → Siripura → Dehiaththakandiya → Mahiyanganaya', 0, 6, 7, 'active', 'Comfortable Seating, Spacious Baggage Storage, Reliable Regional Schedule, Experienced Crew', 'Independent regional service serving commuters between Ihala Yakkure, Siripura, Dehiaththakandiya and Mahiyanganaya on dedicated timings.'),
(4, 'NF 1881', 'JAYATHISSA LANKA EXPRESS – NF 1881', 'EP – NF 1881', NULL, 'Full Air-Conditioned Coach', 49, '2x2_49', 'Dehiaththakandiya → Dambulla → Kurunegala → Mirigama Expressway → Colombo', 1, NULL, NULL, 'coming_soon', 'Full Air-Conditioning, Luxury Reclining Coach Seats, Expressway Express Service, Dedicated Luggage Compartment', 'Upcoming luxury air-conditioned expressway coach connecting Dehiaththakandiya to Colombo via Dambulla, Kurunegala and the Mirigama Expressway. Official fares and launch timetable will be published upon approval.');

-- Generate Seat Layouts for ALL 4 Buses via Stored Procedure-free INSERTs
-- BUS 01: 59 seats (10 rows x 5 [2+3] = 50 + 4 rows? Wait: 11 rows x 5 = 55, row 12? Actually standard Leyland 59: 10 rows of 5 (50) + row 11 of 3 + back row 6 = 59)
INSERT INTO `bus_seats` (`bus_id`, `seat_number`, `row_number`, `col_position`, `seat_type`, `is_bookable`) VALUES
(1,'1',1,1,'window',1),(1,'2',1,2,'aisle',1),(1,'3',1,3,'aisle',1),(1,'4',1,4,'standard',1),(1,'5',1,5,'window',1),
(1,'6',2,1,'window',1),(1,'7',2,2,'aisle',1),(1,'8',2,3,'aisle',1),(1,'9',2,4,'standard',1),(1,'10',2,5,'window',1),
(1,'11',3,1,'window',1),(1,'12',3,2,'aisle',1),(1,'13',3,3,'aisle',1),(1,'14',3,4,'standard',1),(1,'15',3,5,'window',1),
(1,'16',4,1,'window',1),(1,'17',4,2,'aisle',1),(1,'18',4,3,'aisle',1),(1,'19',4,4,'standard',1),(1,'20',4,5,'window',1),
(1,'21',5,1,'window',1),(1,'22',5,2,'aisle',1),(1,'23',5,3,'aisle',1),(1,'24',5,4,'standard',1),(1,'25',5,5,'window',1),
(1,'26',6,1,'window',1),(1,'27',6,2,'aisle',1),(1,'28',6,3,'aisle',1),(1,'29',6,4,'standard',1),(1,'30',6,5,'window',1),
(1,'31',7,1,'window',1),(1,'32',7,2,'aisle',1),(1,'33',7,3,'aisle',1),(1,'34',7,4,'standard',1),(1,'35',7,5,'window',1),
(1,'36',8,1,'window',1),(1,'37',8,2,'aisle',1),(1,'38',8,3,'aisle',1),(1,'39',8,4,'standard',1),(1,'40',8,5,'window',1),
(1,'41',9,1,'window',1),(1,'42',9,2,'aisle',1),(1,'43',9,3,'aisle',1),(1,'44',9,4,'standard',1),(1,'45',9,5,'window',1),
(1,'46',10,1,'window',1),(1,'47',10,2,'aisle',1),(1,'48',10,3,'aisle',1),(1,'49',10,4,'standard',1),(1,'50',10,5,'window',1),
(1,'51',11,1,'window',1),(1,'52',11,2,'aisle',1),(1,'53',11,3,'aisle',1),
(1,'54',12,1,'back',1),(1,'55',12,2,'back',1),(1,'56',12,3,'back',1),(1,'57',12,4,'back',1),(1,'58',12,5,'back',1),(1,'59',12,6,'back',1);

-- BUS 02: 54 seats (9 rows x 5 = 45 + row 10 x 3 = 48 + back row 6 = 54)
INSERT INTO `bus_seats` (`bus_id`, `seat_number`, `row_number`, `col_position`, `seat_type`, `is_bookable`) VALUES
(2,'1',1,1,'window',1),(2,'2',1,2,'aisle',1),(2,'3',1,3,'aisle',1),(2,'4',1,4,'standard',1),(2,'5',1,5,'window',1),
(2,'6',2,1,'window',1),(2,'7',2,2,'aisle',1),(2,'8',2,3,'aisle',1),(2,'9',2,4,'standard',1),(2,'10',2,5,'window',1),
(2,'11',3,1,'window',1),(2,'12',3,2,'aisle',1),(2,'13',3,3,'aisle',1),(2,'14',3,4,'standard',1),(2,'15',3,5,'window',1),
(2,'16',4,1,'window',1),(2,'17',4,2,'aisle',1),(2,'18',4,3,'aisle',1),(2,'19',4,4,'standard',1),(2,'20',4,5,'window',1),
(2,'21',5,1,'window',1),(2,'22',5,2,'aisle',1),(2,'23',5,3,'aisle',1),(2,'24',5,4,'standard',1),(2,'25',5,5,'window',1),
(2,'26',6,1,'window',1),(2,'27',6,2,'aisle',1),(2,'28',6,3,'aisle',1),(2,'29',6,4,'standard',1),(2,'30',6,5,'window',1),
(2,'31',7,1,'window',1),(2,'32',7,2,'aisle',1),(2,'33',7,3,'aisle',1),(2,'34',7,4,'standard',1),(2,'35',7,5,'window',1),
(2,'36',8,1,'window',1),(2,'37',8,2,'aisle',1),(2,'38',8,3,'aisle',1),(2,'39',8,4,'standard',1),(2,'40',8,5,'window',1),
(2,'41',9,1,'window',1),(2,'42',9,2,'aisle',1),(2,'43',9,3,'aisle',1),(2,'44',9,4,'standard',1),(2,'45',9,5,'window',1),
(2,'46',10,1,'window',1),(2,'47',10,2,'aisle',1),(2,'48',10,3,'aisle',1),
(2,'49',11,1,'back',1),(2,'50',11,2,'back',1),(2,'51',11,3,'back',1),(2,'52',11,4,'back',1),(2,'53',11,5,'back',1),(2,'54',11,6,'back',1);

-- BUS 03: 54 seats (independent copy)
INSERT INTO `bus_seats` (`bus_id`, `seat_number`, `row_number`, `col_position`, `seat_type`, `is_bookable`) VALUES
(3,'1',1,1,'window',1),(3,'2',1,2,'aisle',1),(3,'3',1,3,'aisle',1),(3,'4',1,4,'standard',1),(3,'5',1,5,'window',1),
(3,'6',2,1,'window',1),(3,'7',2,2,'aisle',1),(3,'8',2,3,'aisle',1),(3,'9',2,4,'standard',1),(3,'10',2,5,'window',1),
(3,'11',3,1,'window',1),(3,'12',3,2,'aisle',1),(3,'13',3,3,'aisle',1),(3,'14',3,4,'standard',1),(3,'15',3,5,'window',1),
(3,'16',4,1,'window',1),(3,'17',4,2,'aisle',1),(3,'18',4,3,'aisle',1),(3,'19',4,4,'standard',1),(3,'20',4,5,'window',1),
(3,'21',5,1,'window',1),(3,'22',5,2,'aisle',1),(3,'23',5,3,'aisle',1),(3,'24',5,4,'standard',1),(3,'25',5,5,'window',1),
(3,'26',6,1,'window',1),(3,'27',6,2,'aisle',1),(3,'28',6,3,'aisle',1),(3,'29',6,4,'standard',1),(3,'30',6,5,'window',1),
(3,'31',7,1,'window',1),(3,'32',7,2,'aisle',1),(3,'33',7,3,'aisle',1),(3,'34',7,4,'standard',1),(3,'35',7,5,'window',1),
(3,'36',8,1,'window',1),(3,'37',8,2,'aisle',1),(3,'38',8,3,'aisle',1),(3,'39',8,4,'standard',1),(3,'40',8,5,'window',1),
(3,'41',9,1,'window',1),(3,'42',9,2,'aisle',1),(3,'43',9,3,'aisle',1),(3,'44',9,4,'standard',1),(3,'45',9,5,'window',1),
(3,'46',10,1,'window',1),(3,'47',10,2,'aisle',1),(3,'48',10,3,'aisle',1),
(3,'49',11,1,'back',1),(3,'50',11,2,'back',1),(3,'51',11,3,'back',1),(3,'52',11,4,'back',1),(3,'53',11,5,'back',1),(3,'54',11,6,'back',1);

-- BUS 04: 49 seats (AC Coach: 11 rows x 4 [2+2] = 44 + back row 5 = 49)
INSERT INTO `bus_seats` (`bus_id`, `seat_number`, `row_number`, `col_position`, `seat_type`, `is_bookable`) VALUES
(4,'1',1,1,'window',1),(4,'2',1,2,'aisle',1),(4,'3',1,3,'aisle',1),(4,'4',1,4,'window',1),
(4,'5',2,1,'window',1),(4,'6',2,2,'aisle',1),(4,'7',2,3,'aisle',1),(4,'8',2,4,'window',1),
(4,'9',3,1,'window',1),(4,'10',3,2,'aisle',1),(4,'11',3,3,'aisle',1),(4,'12',3,4,'window',1),
(4,'13',4,1,'window',1),(4,'14',4,2,'aisle',1),(4,'15',4,3,'aisle',1),(4,'16',4,4,'window',1),
(4,'17',5,1,'window',1),(4,'18',5,2,'aisle',1),(4,'19',5,3,'aisle',1),(4,'20',5,4,'window',1),
(4,'21',6,1,'window',1),(4,'22',6,2,'aisle',1),(4,'23',6,3,'aisle',1),(4,'24',6,4,'window',1),
(4,'25',7,1,'window',1),(4,'26',7,2,'aisle',1),(4,'27',7,3,'aisle',1),(4,'28',7,4,'window',1),
(4,'29',8,1,'window',1),(4,'30',8,2,'aisle',1),(4,'31',8,3,'aisle',1),(4,'32',8,4,'window',1),
(4,'33',9,1,'window',1),(4,'34',9,2,'aisle',1),(4,'35',9,3,'aisle',1),(4,'36',9,4,'window',1),
(4,'37',10,1,'window',1),(4,'38',10,2,'aisle',1),(4,'39',10,3,'aisle',1),(4,'40',10,4,'window',1),
(4,'41',11,1,'window',1),(4,'42',11,2,'aisle',1),(4,'43',11,3,'aisle',1),(4,'44',11,4,'window',1),
(4,'45',12,1,'back',1),(4,'46',12,2,'back',1),(4,'47',12,3,'back',1),(4,'48',12,4,'back',1),(4,'49',12,5,'back',1);

-- ---------------------------------------------------------------------
-- 4 INDEPENDENT ROUTES
-- ---------------------------------------------------------------------
INSERT INTO `routes` (`id`, `bus_id`, `route_code`, `route_name`, `origin`, `destination`, `distance_km`, `direction_label`, `is_active`, `notes`) VALUES
(1, 1, 'RT-BUS01-KDY', 'Kandy – Nuwaragala (Bus 01)', 'Kandy', 'Nuwaragala', 128.00, 'Nuwaragala ↔ Kandy', 1, 'NTC Permit A11307 route serving 77 fare stages between Mahanuwara (Kandy) and Nuwaragala.'),
(2, 2, 'RT-BUS02-MHY', 'Ihala Yakkure – Mahiyanganaya (ND 3774)', 'Ihala Yakkure', 'Mahiyanganaya', 54.00, 'Ihala Yakkure ↔ Mahiyanganaya', 1, 'Independent 28-stop route sequence for JAYATHISSA LANKA EXPRESS – ND 3774 (EP – ND 3774).'),
(3, 3, 'RT-BUS03-MHY', 'Ihala Yakkure – Mahiyanganaya (HW 9897)', 'Ihala Yakkure', 'Mahiyanganaya', 54.00, 'Ihala Yakkure ↔ Mahiyanganaya', 1, 'Independent 28-stop route sequence for JAYATHISSA LANKA EXPRESS – HW 9897 (EP – HW 9897).'),
(4, 4, 'RT-BUS04-CMB', 'Dehiaththakandiya – Colombo Expressway (Bus 04)', 'Dehiaththakandiya', 'Colombo', NULL, 'Dehiaththakandiya ↔ Colombo (Coming Soon)', 1, 'Upcoming Full A/C Coach expressway service via Dambulla, Kurunegala and Mirigama Expressway.');

-- BUS 02 Route Stops (EXACT 28 stops)
INSERT INTO `route_stops` (`route_id`, `stop_order`, `stop_name_en`, `stop_name_si`, `is_timing_point`) VALUES
(2,1,'Ihala Yakkure','ඉහළ යක්කුරේ',1),
(2,2,'Nawagahaela','නවගහඇළ',0),
(2,3,'Medagampitiya','මැදගම්පිටිය',0),
(2,4,'Meewathpura','මීවත්පුර',0),
(2,5,'Paludeniya','පළුදෙණිය',0),
(2,6,'Siripura','සිරිපුර',1),
(2,7,'Rathmalkandura','රත්මල්කඳුර',0),
(2,8,'Hungamalagama','හුංගමාලගම',0),
(2,9,'Bakmeedeniya','බක්මීදෙණිය',0),
(2,10,'Dehiaththakandiya','දෙහිඅත්තකණ්ඩිය',1),
(2,11,'Muwagammana','මුවගම්මන',0),
(2,12,'Damunuruwa','දමුණුරුව',0),
(2,13,'Sandunpura','සඳුන්පුර',1),
(2,14,'33rd Milepost','33 සැතපුම් කණුව',0),
(2,15,'Kudagama','කුඩාගම',0),
(2,16,'New Medagama','නව මැදගම',1),
(2,17,'Diyawiddagama','දියවිද්දගම',0),
(2,18,'Theldeniya','තෙල්දෙණිය',0),
(2,19,'Belaganwewa','බෙලගන්වැව',0),
(2,20,'Hobarawa','හොබරාව',0),
(2,21,'Girandurukotte','ගිරාඳුරුකෝට්ටේ',1),
(2,22,'Millattawa','මිල්ලත්තාව',0),
(2,23,'Giralagolla','ගිරලගොල්ල',0),
(2,24,'Bathalayaya','බතලයාය',1),
(2,25,'Aluththarama','අලුත්තරම',0),
(2,26,'Nidahangala','නිදහන්ගල',0),
(2,27,'Thalangamuwa','තලංගමුව',0),
(2,28,'Mahiyanganaya','මහියංගණය',1);

-- BUS 03 Route Stops (EXACT 28 stops - maintained independently!)
INSERT INTO `route_stops` (`route_id`, `stop_order`, `stop_name_en`, `stop_name_si`, `is_timing_point`) VALUES
(3,1,'Ihala Yakkure','ඉහළ යක්කුරේ',1),
(3,2,'Nawagahaela','නවගහඇළ',0),
(3,3,'Medagampitiya','මැදගම්පිටිය',0),
(3,4,'Meewathpura','මීවත්පුර',0),
(3,5,'Paludeniya','පළුදෙණිය',0),
(3,6,'Siripura','සිරිපුර',1),
(3,7,'Rathmalkandura','රත්මල්කඳුර',0),
(3,8,'Hungamalagama','හුංගමාලගම',0),
(3,9,'Bakmeedeniya','බක්මීදෙණිය',0),
(3,10,'Dehiaththakandiya','දෙහිඅත්තකණ්ඩිය',1),
(3,11,'Muwagammana','මුවගම්මන',0),
(3,12,'Damunuruwa','දමුණුරුව',0),
(3,13,'Sandunpura','සඳුන්පුර',1),
(3,14,'33rd Milepost','33 සැතපුම් කණුව',0),
(3,15,'Kudagama','කුඩාගම',0),
(3,16,'New Medagama','නව මැදගම',1),
(3,17,'Diyawiddagama','දියවිද්දගම',0),
(3,18,'Theldeniya','තෙල්දෙණිය',0),
(3,19,'Belaganwewa','බෙලගන්වැව',0),
(3,20,'Hobarawa','හොබරාව',0),
(3,21,'Girandurukotte','ගිරාඳුරුකෝට්ටේ',1),
(3,22,'Millattawa','මිල්ලත්තාව',0),
(3,23,'Giralagolla','ගිරලගොල්ල',0),
(3,24,'Bathalayaya','බතලයාය',1),
(3,25,'Aluththarama','අලුත්තරම',0),
(3,26,'Nidahangala','නිදහන්ගල',0),
(3,27,'Thalangamuwa','තලංගමුව',0),
(3,28,'Mahiyanganaya','මහියංගණය',1);

-- BUS 01 Key Route Stops (summary points matching route)
INSERT INTO `route_stops` (`route_id`, `stop_order`, `stop_name_en`, `stop_name_si`, `is_timing_point`) VALUES
(1,1,'Nuwaragala','නුවරගල',1),
(1,2,'Siripura','සිරිපුර',1),
(1,3,'Dehiaththakandiya','දෙහිඅත්තකණ්ඩිය',1),
(1,4,'Sandunpura','සඳුන්පුර',0),
(1,5,'Girandurukotte','ගිරාඳුරුකෝට්ටේ',0),
(1,6,'Mahiyanganaya','මහියංගණය',1),
(1,7,'Hasalaka','හසලක',0),
(1,8,'Hunnasgiriya','හුන්නස්ගිරිය',0),
(1,9,'Theldeniya','තෙල්දෙණිය',0),
(1,10,'Digana','දිගන',0),
(1,11,'Kandy (Mahanuwara)','මහනුවර',1);

-- BUS 04 Planned Route Stops (Coming Soon)
INSERT INTO `route_stops` (`route_id`, `stop_order`, `stop_name_en`, `stop_name_si`, `is_timing_point`) VALUES
(4,1,'Dehiaththakandiya','දෙහිඅත්තකණ්ඩිය',1),
(4,2,'Dambulla','දඹුල්ල',1),
(4,3,'Kurunegala','කුරුණෑගල',1),
(4,4,'Mirigama Expressway','මීරිගම අධිවේගී මාර්ගය',1),
(4,5,'Colombo','කොළඹ',1);

-- ---------------------------------------------------------------------
-- BUS SCHEDULES & EXACT STOP TIMES
-- ---------------------------------------------------------------------
INSERT INTO `bus_schedules` (`id`, `bus_id`, `route_id`, `schedule_name`, `direction`, `origin`, `destination`, `departure_time`, `arrival_time`, `operating_days`, `is_active`) VALUES
(1, 1, 1, 'Morning Journey – To Kandy', 'outbound', 'Nuwaragala', 'Kandy', '10:20:00', '15:00:00', 'Daily', 1),
(2, 1, 1, 'Return Journey – From Kandy', 'inbound', 'Kandy', 'Nuwaragala', '18:10:00', '22:00:00', 'Daily', 1),
(3, 2, 2, 'Morning Journey – To Mahiyanganaya', 'outbound', 'Siripura', 'Mahiyanganaya', '06:35:00', '09:30:00', 'Daily', 1),
(4, 2, 2, 'Afternoon Journey – To Siripura', 'inbound', 'Mahiyanganaya', 'Siripura', '13:00:00', '15:00:00', 'Daily', 1),
(5, 3, 3, 'Morning Journey – To Mahiyanganaya', 'outbound', 'Siripura', 'Mahiyanganaya', '09:35:00', '11:00:00', 'Daily', 1),
(6, 3, 3, 'Afternoon Journey – To Siripura', 'inbound', 'Mahiyanganaya', 'Siripura', '14:20:00', '16:20:00', 'Daily', 1);

-- BUS 01 Schedule Stop Times
INSERT INTO `schedule_stop_times` (`schedule_id`, `stop_order`, `stop_name`, `stop_time`, `time_note`) VALUES
(1,1,'Nuwaragala','10:20:00','Departure'),
(1,2,'Siripura','10:35:00',NULL),
(1,3,'Dehiaththakandiya','11:00:00',NULL),
(1,4,'Mahiyanganaya','12:30:00',NULL),
(1,5,'Kandy','15:00:00','Arrival'),
(2,1,'Kandy','18:10:00','Departure'),
(2,2,'Mahiyanganaya','20:30:00',NULL),
(2,3,'Dehiaththakandiya','21:15:00',NULL),
(2,4,'Siripura','21:30:00',NULL),
(2,5,'Siripura','21:40:00','Additional Timing Point'),
(2,6,'Nuwaragala','22:00:00','Arrival');

-- BUS 02 Schedule Stop Times
INSERT INTO `schedule_stop_times` (`schedule_id`, `stop_order`, `stop_name`, `stop_time`, `time_note`) VALUES
(3,1,'Siripura','06:35:00','First Timing'),
(3,2,'Yakkure','07:00:00',NULL),
(3,3,'Siripura','07:30:00','Departure from Siripura'),
(3,4,'Dehiaththakandiya','08:00:00',NULL),
(3,5,'Sandunpura','08:15:00',NULL),
(3,6,'Medagama','08:25:00',NULL),
(3,7,'Girandurukotte','08:35:00',NULL),
(3,8,'Bathalayaya','08:55:00',NULL),
(3,9,'Mahiyanganaya','09:30:00','Arrival'),
(4,1,'Mahiyanganaya','13:00:00','Departure'),
(4,2,'Bathalayaya','13:20:00',NULL),
(4,3,'Girandurukotte','13:35:00',NULL),
(4,4,'Medagama','13:50:00',NULL),
(4,5,'Sandunpura','14:00:00',NULL),
(4,6,'Dehiaththakandiya','14:10:00','Arrival'),
(4,7,'Dehiaththakandiya','14:40:00','Departure from Dehiaththakandiya'),
(4,8,'Siripura','15:00:00','Arrival');

-- BUS 03 Schedule Stop Times
INSERT INTO `schedule_stop_times` (`schedule_id`, `stop_order`, `stop_name`, `stop_time`, `time_note`) VALUES
(5,1,'Siripura','09:35:00','Departure'),
(5,2,'Dehiaththakandiya','09:50:00',NULL),
(5,3,'Medagama','10:15:00',NULL),
(5,4,'Girandurukotte','10:35:00',NULL),
(5,5,'Bathalayaya','10:50:00',NULL),
(5,6,'Mahiyanganaya','11:00:00','Arrival'),
(6,1,'Mahiyanganaya','14:20:00','Departure'),
(6,2,'Bathalayaya','14:40:00',NULL),
(6,3,'Girandurukotte','14:55:00',NULL),
(6,4,'Medagama','15:10:00',NULL),
(6,5,'Sandunpura','15:20:00',NULL),
(6,6,'Dehiaththakandiya','15:30:00','Arrival'),
(6,7,'Dehiaththakandiya','16:00:00','Departure from Dehiaththakandiya'),
(6,8,'Siripura','16:20:00','Arrival');

-- ---------------------------------------------------------------------
-- FARE STAGES
-- ---------------------------------------------------------------------

-- BUS 02 Fare Stages (EXACT 31 stages)
INSERT INTO `fare_stages` (`bus_id`, `route_id`, `stage_order`, `stop_name_en`, `stop_name_si`, `fare_amount`) VALUES
(2,2,1,'Nuwaragala','නුවරගල',0.00),
(2,2,2,'Nawagahaela','නවගහඇළ',34.00),
(2,2,3,'Medagampitiya','මැදගම්පිටිය',44.00),
(2,2,4,'Meewathpura','මීවත්පුර',56.00),
(2,2,5,'Paludeniya','පළුදෙණිය',69.00),
(2,2,6,'Siripura','සිරිපුර',82.00),
(2,2,7,'Rathmalkandura','රත්මල්කඳුර',95.00),
(2,2,8,'Hungamalagama','හුංගමාලගම',108.00),
(2,2,9,'Bakmeedeniya','බක්මීදෙණිය',115.00),
(2,2,10,'Dehiaththakandiya','දෙහිඅත්තකණ්ඩිය',123.00),
(2,2,11,'Muwagammana','මුවගම්මන',131.00),
(2,2,12,'Damunuruwa','දමුණුරුව',139.00),
(2,2,13,'Sandunpura','සඳුන්පුර',147.00),
(2,2,14,'33rd Milepost','33 සැතපුම් කණුව',155.00),
(2,2,15,'Kudagama','කුඩාගම',163.00),
(2,2,16,'Kudagama Vidyalaya','කුඩාගම විද්‍යාලය',170.00),
(2,2,17,'New Medagama','නව මැදගම',177.00),
(2,2,18,'Diyawiddagama','දියවිද්දගම',185.00),
(2,2,19,'Theldeniya','තෙල්දෙණිය',192.00),
(2,2,20,'Belaganwewa','බෙලගන්වැව',200.00),
(2,2,21,'Hobarawa','හොබරාව',207.00),
(2,2,22,'Girandurukotte','ගිරාඳුරුකෝට්ටේ',215.00),
(2,2,23,'Millattawa','මිල්ලත්තාව',223.00),
(2,2,24,'Giralagolla','ගිරලගොල්ල',231.00),
(2,2,25,'Bathalayaya','බතලයාය',238.00),
(2,2,26,'Aluththarama','අලුත්තරම',246.00),
(2,2,27,'Nidahangala','නිදහන්ගල',253.00),
(2,2,28,'Halagamuwa','හලගමුව',261.00),
(2,2,29,'Second Junction Bridge','දෙවන හන්දිය පාලම',268.00),
(2,2,30,'Ashokaramaya','අශෝකාරාමය',276.00),
(2,2,31,'Mahiyanganaya','මහියංගණය',284.00);

-- BUS 03 Fare Stages (EXACT 31 stages - independent copy)
INSERT INTO `fare_stages` (`bus_id`, `route_id`, `stage_order`, `stop_name_en`, `stop_name_si`, `fare_amount`) VALUES
(3,3,1,'Nuwaragala','නුවරගල',0.00),
(3,3,2,'Nawagahaela','නවගහඇළ',34.00),
(3,3,3,'Medagampitiya','මැදගම්පිටිය',44.00),
(3,3,4,'Meewathpura','මීවත්පුර',56.00),
(3,3,5,'Paludeniya','පළුදෙණිය',69.00),
(3,3,6,'Siripura','සිරිපුර',82.00),
(3,3,7,'Rathmalkandura','රත්මල්කඳුර',95.00),
(3,3,8,'Hungamalagama','හුංගමාලගම',108.00),
(3,3,9,'Bakmeedeniya','බක්මීදෙණිය',115.00),
(3,3,10,'Dehiaththakandiya','දෙහිඅත්තකණ්ඩිය',123.00),
(3,3,11,'Muwagammana','මුවගම්මන',131.00),
(3,3,12,'Damunuruwa','දමුණුරුව',139.00),
(3,3,13,'Sandunpura','සඳුන්පුර',147.00),
(3,3,14,'33rd Milepost','33 සැතපුම් කණුව',155.00),
(3,3,15,'Kudagama','කුඩාගම',163.00),
(3,3,16,'Kudagama Vidyalaya','කුඩාගම විද්‍යාලය',170.00),
(3,3,17,'New Medagama','නව මැදගම',177.00),
(3,3,18,'Diyawiddagama','දියවිද්දගම',185.00),
(3,3,19,'Theldeniya','තෙල්දෙණිය',192.00),
(3,3,20,'Belaganwewa','බෙලගන්වැව',200.00),
(3,3,21,'Hobarawa','හොබරාව',207.00),
(3,3,22,'Girandurukotte','ගිරාඳුරුකෝට්ටේ',215.00),
(3,3,23,'Millattawa','මිල්ලත්තාව',223.00),
(3,3,24,'Giralagolla','ගිරලගොල්ල',231.00),
(3,3,25,'Bathalayaya','බතලයාය',238.00),
(3,3,26,'Aluththarama','අලුත්තරම',246.00),
(3,3,27,'Nidahangala','නිදහන්ගල',253.00),
(3,3,28,'Halagamuwa','හලගමුව',261.00),
(3,3,29,'Second Junction Bridge','දෙවන හන්දිය පාලම',268.00),
(3,3,30,'Ashokaramaya','අශෝකාරාමය',276.00),
(3,3,31,'Mahiyanganaya','මහියංගණය',284.00);

-- BUS 01 Fare Stages (EXACT 77 stages: Kandy / Mahanuwara -> Nuwaragala)
INSERT INTO `fare_stages` (`bus_id`, `route_id`, `stage_order`, `stop_name_en`, `stop_name_si`, `fare_amount`) VALUES
(1,1,1,'Mahanuwara','මහනුවර',0.00),
(1,1,2,'Swiss Hotel','ස්විස් හෝටලය',34.00),
(1,1,3,'Buwelikada','බූවැලිකඩ',44.00),
(1,1,4,'Thannekubura','තැන්නෙකුඹුර',56.00),
(1,1,5,'Kundasale','කුණ්ඩසාලේ',69.00),
(1,1,6,'Gam Udawa','ගම් උදාව',82.00),
(1,1,7,'Pallekele Army Camp','පල්ලෙකැලේ යුද හමුදා කඳවුර',95.00),
(1,1,8,'Balagolla','බලගොල්ල',108.00),
(1,1,9,'Kongalla','කොංගල්ල',115.00),
(1,1,10,'Digana','දිගන',123.00),
(1,1,11,'Gonawala Junior School','ගෝනවල කනිෂ්ඨ විද්‍යාලය',131.00),
(1,1,12,'Gomagoda Bodhiya','ගෝමගොඩ බෝධිය',139.00),
(1,1,13,'Oruthota Bodhiya','ඔරුතොට බෝධිය',147.00),
(1,1,14,'Madapola','මඩපොළ',155.00),
(1,1,15,'Theldeniya','තෙල්දෙණිය',163.00),
(1,1,16,'Rambukwella Rajamaha Viharaya','රඹුක්වැල්ල රජමහා විහාරය',170.00),
(1,1,17,'26th Milepost','26 සැතපුම් කණුව',177.00),
(1,1,18,'Wegala Bodhiya','වේගල බෝධිය',185.00),
(1,1,19,'Wegala Junior School','වේගල කනිෂ්ඨ විද්‍යාලය',192.00),
(1,1,20,'Galmaloya Vishnu Devalaya','ගල්මල්ඔය විෂ්ණු දේවාලය',200.00),
(1,1,21,'Udathenna','උඩතැන්න',207.00),
(1,1,22,'Meda Mahanuwara','මැද මහනුවර',215.00),
(1,1,23,'Wethalawa','වේතලාව',223.00),
(1,1,24,'Galekale','ගලේකැලේ',231.00),
(1,1,25,'Hunnasgiriya','හුන්නස්ගිරිය',238.00),
(1,1,26,'Kewulgama Junction','කෙවුල්ගම හන්දිය',246.00),
(1,1,27,'Enamalpotha Junction','එනමල්පොත හන්දිය',253.00),
(1,1,28,'Kahatagollaewa Bridge','කහටගොල්ලෑව පාලම',261.00),
(1,1,29,'Udadumbara','උඩදුම්බර',268.00),
(1,1,30,'47th Milepost','47 සැතපුම් කණුව',276.00),
(1,1,31,'Kovilmada Tobacco Store','කෝවිල්මඩ දුම්කොළ ගබඩාව',284.00),
(1,1,32,'49th Milepost','49 සැතපුම් කණුව',292.00),
(1,1,33,'51st Milepost','51 සැතපුම් කණුව',300.00),
(1,1,34,'Thammittiyana','තම්මිට්ටියාන',307.00),
(1,1,35,'53rd Milepost','53 සැතපුම් කණුව',315.00),
(1,1,36,'Poppitiya Junction','පොප්පිටිය හන්දිය',323.00),
(1,1,37,'57th Milepost','57 සැතපුම් කණුව',331.00),
(1,1,38,'59th Milepost','59 සැතපුම් කණුව',338.00),
(1,1,39,'61st Milepost','61 සැතපුම් කණුව',346.00),
(1,1,40,'Gurulupotha School','ගුරුළුපොත පාසල',353.00),
(1,1,41,'Rathna Ella Waterfall Road','රත්න ඇල්ල දියඇල්ල පාර',361.00),
(1,1,42,'65/5 Bridge','65/5 පාලම',368.00),
(1,1,43,'Udu Dawa Irrigation Office','උඩු දාව වාරිමාර්ග කාර්යාලය',376.00),
(1,1,44,'Hasalaka','හසලක',383.00),
(1,1,45,'Pallewatta School','පල්ලෙවත්ත පාසල',391.00),
(1,1,46,'Palam Junction','පාලම් හන්දිය',398.00),
(1,1,47,'Mahiyanganaya','මහියංගණය',406.00),
(1,1,48,'Ashokaramaya','අශෝකාරාමය',413.00),
(1,1,49,'Second Junction Bridge','දෙවන හන්දිය පාලම',421.00),
(1,1,50,'Halagamuwa','හලගමුව',428.00),
(1,1,51,'Nidahangala','නිදහන්ගල',436.00),
(1,1,52,'Aluththarama','අලුත්තරම',445.00),
(1,1,53,'Bathalayaya','බතලයාය',453.00),
(1,1,54,'Giralagolla','ගිරලගොල්ල',462.00),
(1,1,55,'Millattawa School','මිල්ලත්තාව පාසල',470.00),
(1,1,56,'Girandurukotte Bus Stand','ගිරාඳුරුකෝට්ටේ බස් නැවතුම්පොළ',479.00),
(1,1,57,'Hobarawa','හොබරාව',487.00),
(1,1,58,'Belaganwewa Junction','බෙලගන්වැව හන්දිය',496.00),
(1,1,59,'Theldeniya Junction','තෙල්දෙණිය හන්දිය',505.00),
(1,1,60,'Diyawiddagama Junction','දියවිද්දගම හන්දිය',513.00),
(1,1,61,'New Medagama','නව මැදගම',521.00),
(1,1,62,'Kudagama School','කුඩාගම පාසල',530.00),
(1,1,63,'Kudoya Bridge','කුඩඔය පාලම',538.00),
(1,1,64,'33rd Milepost','33 සැතපුම් කණුව',547.00),
(1,1,65,'Sandunpura Army Camp','සඳුන්පුර යුද හමුදා කඳවුර',555.00),
(1,1,66,'Damunuruwa Bridge','දමුණුරුව පාලම',564.00),
(1,1,67,'Muwagammana Bridge','මුවගම්මන පාලම',573.00),
(1,1,68,'Dehiaththakandiya Bus Stand','දෙහිඅත්තකණ්ඩිය බස් නැවතුම්පොළ',582.00),
(1,1,69,'Bakmeedeniya','බක්මීදෙණිය',590.00),
(1,1,70,'Hungamalagama','හුංගමාලගම',598.00),
(1,1,71,'Rathmalkandura','රත්මල්කඳුර',606.00),
(1,1,72,'Siripura','සිරිපුර',615.00),
(1,1,73,'Paludeniya','පළුදෙණිය',624.00),
(1,1,74,'Meewathpura','මීවත්පුර',632.00),
(1,1,75,'Medagampitiya','මැදගම්පිටිය',640.00),
(1,1,76,'Nawagahaela','නවගහඇළ',648.00),
(1,1,77,'Nuwaragala','නුවරගල',656.00);

-- Note: BUS 04 intentionally has NO fare stages until officially approved & entered by Admin.

-- ---------------------------------------------------------------------
-- EXPENSE CATEGORIES & BANK ACCOUNTS
-- ---------------------------------------------------------------------
INSERT INTO `expense_categories` (`id`, `name`, `slug`, `description`, `is_system`) VALUES
(1, 'Fuel', 'fuel', 'Diesel and fuel station purchases', 1),
(2, 'Salaries', 'salaries', 'Staff wages, driver and conductor salaries', 1),
(3, 'Repairs', 'repairs', 'Garage, mechanical repairs and servicing', 1),
(4, 'Tyres', 'tyres', 'Tyre purchases, retreading and wheel alignment', 1),
(5, 'Insurance', 'insurance', 'Vehicle and passenger insurance premiums', 1),
(6, 'Licences', 'licences', 'Revenue licences, NTC permits and fitness fees', 1),
(7, 'Office Expenses', 'office-expenses', 'Stationery, utilities, printing and admin costs', 1),
(8, 'Transport Fees', 'transport-fees', 'Terminal fees, route charges and toll expenses', 1),
(9, 'Loan Interest', 'loan-interest', 'Interest portion of loan repayments', 1),
(10, 'Other Expenses', 'other-expenses', 'Miscellaneous operating expenses', 1);

INSERT INTO `bank_accounts` (`id`, `bank_name`, `branch`, `account_name`, `account_number`, `opening_balance`, `is_active`) VALUES
(1, 'Bank of Ceylon (BOC)', 'Dehiattakandiya', 'JAYATHISSA LANKA ENTERPRISES (PVT) LTD', '0000-JCC-0001', 0.00, 1);

-- ---------------------------------------------------------------------
-- BUSINESS DIVISIONS (12 DIVISIONS)
-- ---------------------------------------------------------------------
INSERT INTO `business_divisions` (`id`, `name`, `tagline`, `description`, `icon_class`, `link_url`, `sort_order`, `is_featured`) VALUES
(1, 'JCC.LK', 'Electronics, Sales & Repairs', 'Quality electronics, computer accessories, gadgets, and dependable technical repair services.', 'fa-solid fa-microchip', 'division.php?slug=electronics', 1, 1),
(2, 'Jayathissa Lanka Super', 'Wholesale & Retail', 'Essential household items, groceries, and everyday supplies serving families and retail partners.', 'fa-solid fa-store', 'division.php?slug=super', 2, 1),
(3, 'EZYMART.LK', 'Beauty & Cosmetics', 'Curated skincare, personal care, beauty products, and lifestyle essentials.', 'fa-solid fa-wand-magic-sparkles', 'division.php?slug=ezymart', 3, 0),
(4, 'SINDU.LK', 'Music & Entertainment', 'Digital entertainment, music services, and creative media platforms for Sri Lankan audiences.', 'fa-solid fa-music', 'division.php?slug=sindu', 4, 0),
(5, 'Jayathissa Lanka Agro', 'Agriculture', 'Supporting local farming communities with agricultural products and practical agro solutions.', 'fa-solid fa-wheat-awn', 'division.php?slug=agro', 5, 0),
(6, 'Jayathissa Lanka Express', 'Passenger Transportation', 'Reliable daily passenger bus services across Nuwaragala, Siripura, Dehiaththakandiya, Mahiyanganaya, Kandy & soon Colombo.', 'fa-solid fa-bus', 'express.php', 6, 1),
(7, 'Jayathissa Lanka Technologies', 'Information Technology', 'Web systems, enterprise software, networking, and digital transformation solutions.', 'fa-solid fa-laptop-code', 'division.php?slug=technologies', 7, 1),
(8, 'Jayathissa Lanka Pay', 'Bill Payment Services', 'Fast, convenient utility bill payments and financial facilitation services.', 'fa-solid fa-credit-card', 'division.php?slug=pay', 8, 0),
(9, 'Jayathissa Lanka Fashion', 'Fashion & Lifestyle', 'Contemporary clothing, footwear, and lifestyle accessories for every generation.', 'fa-solid fa-shirt', 'division.php?slug=fashion', 9, 0),
(10, 'Jayathissa Lanka Spares', 'Heavy Vehicle Spares', 'Reliable heavy vehicle spare parts and commercial fleet components.', 'fa-solid fa-gears', 'division.php?slug=spares', 10, 0),
(11, 'Jayathissa Lanka Lubricants', 'Automotive Lubricants', 'Quality engine oils, gear oils, and automotive lubrication products.', 'fa-solid fa-oil-can', 'division.php?slug=lubricants', 11, 0),
(12, 'Jayathissa Lanka Mobile', 'Mobile Phones & Accessories', 'Smartphones, original accessories, and mobile servicing solutions.', 'fa-solid fa-mobile-screen-button', 'division.php?slug=mobile', 12, 0);

-- ---------------------------------------------------------------------
-- WEBSITE CONTENT (CMS-EDITABLE)
-- ---------------------------------------------------------------------
INSERT INTO `website_content` (`content_key`, `section`, `title`, `content`) VALUES
('hero_title', 'home', 'Hero Headline', 'Building Trust. Creating Opportunities. Connecting Businesses.'),
('hero_subtitle', 'home', 'Hero Subtitle', 'Welcome to JAYATHISSA LANKA ENTERPRISES (PVT) LTD — a diversified Sri Lankan business organisation uniting technology, retail, transportation, agriculture, and essential services under one trusted corporate identity.'),
('company_intro', 'home', 'Company Introduction', 'Welcome to Jayathissa Lanka, a diversified business organisation committed to providing practical products, reliable services and convenient solutions across multiple industries in Sri Lanka. Through a growing portfolio of specialised business divisions, we aim to serve individuals, families, entrepreneurs and organisations with a customer-focused approach.'),
('who_we_are', 'about', 'Who We Are', 'JAYATHISSA LANKA ENTERPRISES (PVT) LTD is the organisation behind the Jayathissa Lanka business portfolio. We bring different business sectors together under one corporate identity, allowing each division to focus on specialised products and services while maintaining a shared commitment to professionalism, customer satisfaction and business development.'),
('vision', 'about', 'Our Vision', 'To develop Jayathissa Lanka into a trusted and recognised Sri Lankan business organisation by building a diversified portfolio of customer-focused businesses, embracing innovation and creating sustainable opportunities for the future.'),
('mission', 'about', 'Our Mission', 'Provide accessible products and dependable services through specialised business divisions while maintaining professionalism, transparency and customer satisfaction.'),
('digital_transformation', 'about', 'Digital Transformation', 'Our website, www.jcc.lk, serves as a central digital presence for the Jayathissa Lanka business portfolio. Depending on the business division, customers may explore services, discover products, access information, make enquiries and use available online facilities.'),
('announcement_bar', 'global', 'Site Announcement', 'Jayathissa Lanka Express 04 (Full A/C Coach: Dehiaththakandiya → Mirigama Expressway → Colombo) — Coming Soon! For bookings & enquiries call 078 39 700 39.'),
('policy_terms', 'policies', 'Terms & Conditions', 'By using www.jcc.lk and booking services with Jayathissa Lanka Express, passengers agree to arrive at the boarding stop at least 15 minutes prior to departure, carry a valid electronic or printed ticket containing a verifiable booking reference, and comply with driver/conductor safety instructions and Sri Lanka National Transport Commission regulations. Tickets are valid only for the specified bus, route, date, and seat number. JAYATHISSA LANKA ENTERPRISES (PVT) LTD reserves the right to reschedule departures in cases of extreme weather, road closures, or mechanical safety requirements.'),
('policy_privacy', 'policies', 'Privacy Policy', 'JAYATHISSA LANKA ENTERPRISES (PVT) LTD respects your privacy. Passenger information such as name, mobile number, email address, and NIC/passport details collected during online reservations or special hire enquiries is used strictly to confirm bookings, issue electronic tickets, provide travel notifications, and fulfil legal transport requirements. We do not sell customer data to third parties. Payment verification is handled securely through configured payment gateways.'),
('policy_refund', 'policies', 'Cancellation & Refund Policy', 'Passengers may submit a cancellation, date-change, or seat-change request via the My Bookings portal using their Booking Reference and registered mobile number. Refunds and rescheduling approvals are subject to seat-release timing and company verification. Cancellations requested at least 24 hours before departure may qualify for partial or full refund minus applicable processing fees. No-shows after departure are non-refundable. Confirmed gateway refunds are processed back to the original payment method.'),
('policy_baggage', 'policies', 'Passenger Baggage Policy', 'Passengers may carry standard personal hand luggage free of charge provided it fits safely in the overhead rack or beneath the seat without obstructing aisles. Oversized luggage, boxes, agricultural produce, or commercial parcels placed in the undercarriage luggage compartment may incur separate luggage/baggage ticket charges as determined by standard transport rules. Flammable, hazardous, illegal, or perishable leaking items are strictly prohibited aboard all Jayathissa Lanka Express coaches.');

-- ---------------------------------------------------------------------
-- FAQs (ALL 13 CATEGORIES)
-- ---------------------------------------------------------------------
INSERT INTO `faqs` (`category`, `question`, `answer`, `sort_order`) VALUES
('About Jayathissa Lanka', 'Who is JAYATHISSA LANKA ENTERPRISES (PVT) LTD?', 'JAYATHISSA LANKA ENTERPRISES (PVT) LTD is a diversified Sri Lankan business organisation headquartered in Dehiattakandiya, operating specialised divisions across electronics, retail, transportation, technology, agriculture, cosmetics, entertainment, fashion, spares, lubricants, mobile, and bill payments.', 1),
('About Jayathissa Lanka', 'Where is the company located and how can I contact you?', 'Our office is located at 367, Muruthagaspitiya, Dehiattakandiya, Sri Lanka. For business and transport enquiries, call 078 39 700 39 or visit www.jcc.lk.', 2),
('Online Bus Reservations', 'How do I book a bus seat online?', 'Visit www.jcc.lk/booking.php, choose your boarding stop, destination stop, travel date, and passenger count, select an available bus and seat from the interactive seat layout, enter passenger details, and complete payment confirmation to receive your QR e-ticket.', 3),
('Online Bus Reservations', 'How long are temporarily selected seats locked?', 'When you proceed to checkout, selected seats are temporarily locked in our database to prevent double booking. If payment confirmation is not completed before the lock expires, the seats automatically become available again.', 4),
('Bus Fleet and Vehicle Information', 'Which buses operate under Jayathissa Lanka Express?', 'We operate four independent coach profiles: Express 01 (EP – NC 7431, 59-seat Leyland DS, Kandy route), Express 02 (EP – ND 3774, 54-seat Leyland DS), Express 03 (EP – HW 9897, 54-seat Leyland DS), and Express 04 (EP – NF 1881, 49-seat Full A/C Coach to Colombo — Coming Soon).', 5),
('Routes and Timetables', 'What are the daily departure times for Kandy (Bus 01)?', 'Bus 01 departs Nuwaragala at 10:20 AM (Siripura 10:35 AM, Dehiaththakandiya 11:00 AM, Mahiyanganaya 12:30 PM, arriving Kandy 03:00 PM). The return trip departs Kandy at 06:10 PM, arriving Nuwaragala at 10:00 PM.', 6),
('Routes and Timetables', 'Do Bus 02 and Bus 03 run at different times?', 'Yes. Bus 02 starts morning service from Siripura at 06:35 AM (Yakkure 07:00 AM, Mahiyanganaya arrival 09:30 AM) and returns at 01:00 PM. Bus 03 departs Siripura at 09:35 AM (Mahiyanganaya arrival 11:00 AM) and returns at 02:20 PM.', 7),
('Bus Fares', 'How are bus ticket fares calculated?', 'Fares follow official fare stages: Ticket Fare = Destination Fare Stage − Boarding Fare Stage. Both English and Sinhala stop names are displayed on the Bus Fares page.', 8),
('Luggage and Baggage Tickets', 'What is the policy for luggage and baggage?', 'Standard personal hand baggage fits in overhead racks free of charge. Oversized luggage or commercial parcels require a separate baggage ticket. Hazardous or flammable items are prohibited.', 9),
('Payments and Electronic Tickets', 'How do I receive and verify my e-ticket?', 'Once your booking is confirmed, you can view and download your PDF/printable electronic ticket containing your booking reference, seat numbers, journey details, and scannable QR verification code.', 10),
('Payments and Electronic Tickets', 'Will my booking be marked paid automatically without verification?', 'No. Online payments are only marked Paid after verified gateway confirmation or authorised administrative verification.', 11),
('Cancellations and Refunds', 'How can I request a cancellation or date change?', 'Open the My Bookings page, enter your Booking Reference and registered mobile number, and submit a cancellation, date-change, or seat-change request for review by our team.', 12),
('Passenger Safety', 'What safety standards do you follow?', 'All vehicles undergo regular maintenance checks, tyre inspections, and compliance tracking for insurance, revenue licences, fitness certificates, and NTC permits, operated by experienced licensed drivers and conductors.', 13),
('Private Bus Hire', 'Can I hire a Jayathissa Lanka Express bus for private trips?', 'Yes! Submit your journey date, pickup location, destination, passenger count, and vehicle preference via the Special Hire page. Our team will prepare an official quotation.', 14),
('Upcoming Colombo Service', 'When will the Dehiaththakandiya to Colombo A/C service launch?', 'JAYATHISSA LANKA EXPRESS 04 (EP – NF 1881, 49-seat Full A/C Coach via Dambulla, Kurunegala & Mirigama Expressway) is currently marked Coming Soon. Official launch dates and approved fares will be published here once finalised.', 15),
('Customer Support', 'How do I contact customer support?', 'Call 078 39 700 39 or use the Contact Us page on www.jcc.lk. Our office is open to assist with bookings, special hires, and corporate enquiries.', 16),
('Passenger Terms and Conditions', 'Do I need to arrive early before departure?', 'Please arrive at your boarding point at least 15 minutes before the scheduled departure time with your e-ticket ready for verification.', 17);

-- ---------------------------------------------------------------------
-- SYSTEM SETTINGS
-- ---------------------------------------------------------------------
INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('company_name', 'JAYATHISSA LANKA ENTERPRISES (PVT) LTD.', 'company'),
('brand_short', 'JCC.LK', 'company'),
('express_brand', 'JAYATHISSA LANKA EXPRESS', 'company'),
('company_tagline', 'Building Trust. Creating Opportunities. Connecting Businesses.', 'company'),
('express_tagline', 'Reliable Journeys. Professional Service.', 'company'),
('company_address', '367, Muruthagaspitiya, Dehiattakandiya, Sri Lanka.', 'company'),
('company_phone', '078 39 700 39', 'company'),
('company_email', 'info@jcc.lk', 'company'),
('website_url', 'https://www.jcc.lk', 'company'),
('currency_code', 'LKR', 'finance'),
('seat_lock_minutes', '15', 'booking'),
('demo_mode_active', '1', 'system'),
('payment_gateway_mode', 'disabled', 'payment'),
('payment_gateway_name', 'PayHere / Configured Gateway', 'payment'),
('payment_merchant_id', '', 'payment'),
('payment_merchant_secret', '', 'payment'),
('smtp_host', '', 'mail'),
('smtp_port', '587', 'mail'),
('smtp_username', '', 'mail'),
('smtp_password', '', 'mail'),
('smtp_encryption', 'tls', 'mail'),
('smtp_from_email', 'noreply@jcc.lk', 'mail'),
('smtp_from_name', 'Jayathissa Lanka Enterprises', 'mail'),
('google_maps_api_key', '', 'gps'),
('gps_webhook_token', 'CHANGE_THIS_GPS_SECRET_TOKEN', 'gps');

-- =====================================================================
-- CLEARLY LABELLED DEMO DATA (is_demo = 1)
-- Sums match EXACTLY the initial UI testing figures requested:
--   Today's Income:        LKR 0.00
--   Today's Expenses:      LKR 0.00
--   Today's Net Profit:    LKR 0.00
--   Total Monthly Income:  LKR 354,310.00
--   Total Monthly Expenses:LKR 183,780.00
--   Monthly Net Profit:    LKR 170,530.00
--   Total Bank Deposits:   LKR 663,056.00
--   Bank Balance:          LKR 663,056.00
--   Cash in Hand:          LKR 166,424.00
--   Outstanding Loans:     LKR 1,800,000.00
--   Pending Staff Payments:LKR 449,800.00
--   Pending Bookings:      1
--   Confirmed Bookings:    3
--   Seats Reserved:        6
-- Note: Uses dates strictly earlier than CURDATE() within current month
-- when DAY(CURDATE()) > 1 so Today stays 0.00 while Month matches exactly!
-- =====================================================================

-- Choose safe date earlier in month (fallback to yesterday if day=1)
SET @d1 = IF(DAY(CURDATE()) > 3, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_SUB(CURDATE(), INTERVAL 1 DAY));
SET @d2 = IF(DAY(CURDATE()) > 2, DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_SUB(CURDATE(), INTERVAL 1 DAY));
SET @d3 = DATE_SUB(CURDATE(), INTERVAL 1 DAY);
SET @m_str = DATE_FORMAT(CURDATE(), '%Y-%m');

-- Demo Daily Operations (Income = 354,310.00, Expenses = 183,780.00, Net Profit = 170,530.00)
INSERT INTO `daily_operations` (`id`, `operation_ref`, `operation_date`, `bus_id`, `route_id`, `driver_id`, `conductor_id`, `trip_number`, `ticket_income`, `other_income`, `total_income`, `fuel_expense`, `driver_expense`, `conductor_expense`, `terminal_fee`, `maintenance_expense`, `other_expense`, `total_expense`, `net_profit`, `banked_amount`, `cash_remaining`, `notes`, `status`, `is_demo`) VALUES
(1, 'DEMO-OP-001', @d1, 1, 1, 2, 3, 'Round Trip', 182500.00, 12000.00, 194500.00, 74200.00, 12000.00, 8500.00, 2800.00, 5000.00, 1500.00, 104000.00, 90500.00, 0.00, 90500.00, '[DEMO DATA] Sample monthly operation record for Bus 01.', 'approved', 1),
(2, 'DEMO-OP-002', @d2, 2, 2, 4, 5, 'Round Trip', 88450.00, 2500.00, 90950.00, 32100.00, 5500.00, 3800.00, 1200.00, 0.00, 680.00, 43280.00, 47670.00, 0.00, 47670.00, '[DEMO DATA] Sample monthly operation record for Bus 02.', 'approved', 1),
(3, 'DEMO-OP-003', @d3, 3, 3, 6, 7, 'Round Trip', 66360.00, 2500.00, 68860.00, 26500.00, 5200.00, 3600.00, 1200.00, 0.00, 0.00, 36500.00, 32360.00, 0.00, 32360.00, '[DEMO DATA] Sample monthly operation record for Bus 03.', 'approved', 1);

-- Corresponding Demo Expenses rows (Total = 183,780.00)
INSERT INTO `expenses` (`expense_ref`, `expense_date`, `category_id`, `bus_id`, `operation_id`, `description`, `amount`, `payment_method`, `status`, `is_demo`) VALUES
('DEMO-EXP-001', @d1, 1, 1, 1, '[DEMO] Bus 01 Fuel & Diesel', 74200.00, 'cash', 'approved', 1),
('DEMO-EXP-002', @d1, 8, 1, 1, '[DEMO] Bus 01 Crew Allowance & Terminal', 23300.00, 'cash', 'approved', 1),
('DEMO-EXP-003', @d1, 3, 1, 1, '[DEMO] Bus 01 Minor Maintenance', 6500.00, 'cash', 'approved', 1),
('DEMO-EXP-004', @d2, 1, 2, 2, '[DEMO] Bus 02 Fuel & Diesel', 32100.00, 'cash', 'approved', 1),
('DEMO-EXP-005', @d2, 8, 2, 2, '[DEMO] Bus 02 Crew Allowance & Terminal', 11180.00, 'cash', 'approved', 1),
('DEMO-EXP-006', @d3, 1, 3, 3, '[DEMO] Bus 03 Fuel & Diesel', 26500.00, 'cash', 'approved', 1),
('DEMO-EXP-007', @d3, 8, 3, 3, '[DEMO] Bus 03 Crew Allowance & Terminal', 10000.00, 'cash', 'approved', 1);

-- Demo Bank Deposits (Transfer of cash to bank — NOT revenue! Total = 663,056.00)
INSERT INTO `bank_deposits` (`deposit_ref`, `deposit_date`, `bank_account_id`, `amount`, `slip_number`, `bus_id`, `reference_note`, `reconciliation_status`, `is_demo`) VALUES
('DEMO-DEP-001', @d1, 1, 363056.00, 'DEMO-SLIP-01', 1, '[DEMO] Opening period & daily cash banking', 'verified', 1),
('DEMO-DEP-002', @d2, 1, 180000.00, 'DEMO-SLIP-02', 2, '[DEMO] Cash deposit transfer', 'verified', 1),
('DEMO-DEP-003', @d3, 1, 120000.00, 'DEMO-SLIP-03', 3, '[DEMO] Cash deposit transfer', 'verified', 1);

-- Demo Cash Book Ledger
-- Opening Cash (658,950.00) + Income (354,310.00) - Expenses (183,780.00) - Bank Deposits (663,056.00) = 166,424.00 EXACT!
INSERT INTO `cash_transactions` (`tx_ref`, `tx_date`, `tx_type`, `direction`, `amount`, `bus_id`, `source_module`, `source_id`, `description`, `is_demo`) VALUES
('DEMO-CSH-OPEN', @d1, 'opening_balance', 'in', 658950.00, NULL, 'demo_seed', NULL, '[DEMO] Prior period brought-forward cash balance', 1),
('DEMO-CSH-INC-1', @d1, 'cash_income', 'in', 194500.00, 1, 'daily_operations', 1, '[DEMO] Bus 01 ticket & other cash income', 1),
('DEMO-CSH-INC-2', @d2, 'cash_income', 'in', 90950.00, 2, 'daily_operations', 2, '[DEMO] Bus 02 ticket & other cash income', 1),
('DEMO-CSH-INC-3', @d3, 'cash_income', 'in', 68860.00, 3, 'daily_operations', 3, '[DEMO] Bus 03 ticket & other cash income', 1),
('DEMO-CSH-EXP-1', @d1, 'cash_expense', 'out', 104000.00, 1, 'daily_operations', 1, '[DEMO] Bus 01 operating cash expenses', 1),
('DEMO-CSH-EXP-2', @d2, 'cash_expense', 'out', 43280.00, 2, 'daily_operations', 2, '[DEMO] Bus 02 operating cash expenses', 1),
('DEMO-CSH-EXP-3', @d3, 'cash_expense', 'out', 36500.00, 3, 'daily_operations', 3, '[DEMO] Bus 03 operating cash expenses', 1),
('DEMO-CSH-DEP-1', @d1, 'bank_deposit', 'out', 363056.00, 1, 'bank_deposits', 1, '[DEMO] Cash banked to BOC account (transfer)', 1),
('DEMO-CSH-DEP-2', @d2, 'bank_deposit', 'out', 180000.00, 2, 'bank_deposits', 2, '[DEMO] Cash banked to BOC account (transfer)', 1),
('DEMO-CSH-DEP-3', @d3, 'bank_deposit', 'out', 120000.00, 3, 'bank_deposits', 3, '[DEMO] Cash banked to BOC account (transfer)', 1);

-- Demo Outstanding Loan (1,800,000.00)
INSERT INTO `loans` (`loan_code`, `lender`, `purpose`, `bus_id`, `principal_amount`, `interest_rate`, `start_date`, `installment_amount`, `payment_frequency`, `next_due_date`, `remaining_principal`, `status`, `notes`, `is_demo`) VALUES
('DEMO-LOAN-001', 'Sample Commercial Finance', '[DEMO] Fleet vehicle financing', 1, 2000000.00, 14.50, DATE_SUB(CURDATE(), INTERVAL 60 DAY), 68500.00, 'monthly', DATE_ADD(CURDATE(), INTERVAL 12 DAY), 1800000.00, 'active', '[DEMO DATA] Remove or replace with actual loan records.', 1);

-- Demo Pending Staff Payments (95,000 + 68,000 + 88,000 + 62,800 + 78,000 + 58,000 = 449,800.00 EXACT!)
INSERT INTO `salaries` (`staff_id`, `salary_month`, `basic_salary`, `allowances`, `advance_deduction`, `other_deductions`, `net_salary`, `paid_amount`, `status`, `notes`, `is_demo`) VALUES
(2, @m_str, 95000.00, 0.00, 0.00, 0.00, 95000.00, 0.00, 'pending', '[DEMO DATA] Pending salary', 1),
(3, @m_str, 68000.00, 0.00, 0.00, 0.00, 68000.00, 0.00, 'pending', '[DEMO DATA] Pending salary', 1),
(4, @m_str, 88000.00, 0.00, 0.00, 0.00, 88000.00, 0.00, 'pending', '[DEMO DATA] Pending salary', 1),
(5, @m_str, 62800.00, 0.00, 0.00, 0.00, 62800.00, 0.00, 'pending', '[DEMO DATA] Pending salary', 1),
(6, @m_str, 78000.00, 0.00, 0.00, 0.00, 78000.00, 0.00, 'pending', '[DEMO DATA] Pending salary', 1),
(7, @m_str, 58000.00, 0.00, 0.00, 0.00, 58000.00, 0.00, 'pending', '[DEMO DATA] Pending salary', 1);

-- Demo Bookings (1 Pending + 3 Confirmed = 6 Reserved Seats total)
INSERT INTO `bookings` (`id`, `booking_ref`, `bus_id`, `route_id`, `schedule_id`, `travel_date`, `boarding_stop`, `destination_stop`, `departure_time`, `passenger_count`, `fare_per_seat`, `total_fare`, `contact_name`, `contact_phone`, `contact_email`, `booking_status`, `payment_status`, `qr_token`, `is_demo`) VALUES
(1, 'JCC-DEMO-001', 1, 1, 1, DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'Dehiaththakandiya Bus Stand', 'Mahanuwara', '11:00:00', 1, 582.00, 582.00, 'Demo Passenger 1', '0770000001', 'demo1@jcc.lk', 'pending', 'pending', 'DEMO-QR-0001', 1),
(2, 'JCC-DEMO-002', 1, 1, 1, DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'Siripura', 'Mahanuwara', '10:35:00', 2, 615.00, 1230.00, 'Demo Passenger 2', '0770000002', 'demo2@jcc.lk', 'confirmed', 'paid', 'DEMO-QR-0002', 1),
(3, 'JCC-DEMO-003', 2, 2, 3, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Siripura', 'Mahiyanganaya', '07:30:00', 2, 202.00, 404.00, 'Demo Passenger 3', '0770000003', 'demo3@jcc.lk', 'confirmed', 'paid', 'DEMO-QR-0003', 1),
(4, 'JCC-DEMO-004', 3, 3, 5, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Dehiaththakandiya', 'Mahiyanganaya', '09:50:00', 1, 161.00, 161.00, 'Demo Passenger 4', '0770000004', 'demo4@jcc.lk', 'confirmed', 'paid', 'DEMO-QR-0004', 1);

INSERT INTO `booking_seats` (`booking_id`, `bus_id`, `schedule_id`, `travel_date`, `seat_number`, `seat_status`, `lock_key`) VALUES
(1, 1, 1, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '12', 'reserved', CONCAT('1|1|', DATE_ADD(CURDATE(), INTERVAL 2 DAY), '|12')),
(2, 1, 1, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '5', 'confirmed', CONCAT('1|1|', DATE_ADD(CURDATE(), INTERVAL 2 DAY), '|5')),
(2, 1, 1, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '6', 'confirmed', CONCAT('1|1|', DATE_ADD(CURDATE(), INTERVAL 2 DAY), '|6')),
(3, 2, 3, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '1', 'confirmed', CONCAT('2|3|', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '|1')),
(3, 2, 3, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '2', 'confirmed', CONCAT('2|3|', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '|2')),
(4, 3, 5, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '4', 'confirmed', CONCAT('3|5|', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '|4'));

INSERT INTO `booking_passengers` (`booking_id`, `full_name`, `phone`, `seat_number`) VALUES
(1, 'Demo Passenger 1', '0770000001', '12'),
(2, 'Demo Passenger 2A', '0770000002', '5'),
(2, 'Demo Passenger 2B', '0770000002', '6'),
(3, 'Demo Passenger 3A', '0770000003', '1'),
(3, 'Demo Passenger 3B', '0770000003', '2'),
(4, 'Demo Passenger 4', '0770000004', '4');

INSERT INTO `payments` (`booking_id`, `payment_ref`, `gateway`, `amount`, `currency`, `payment_method`, `status`, `paid_at`, `is_demo`) VALUES
(2, 'DEMO-PAY-002', 'demo_verified', 1230.00, 'LKR', 'card', 'paid', @d2, 1),
(3, 'DEMO-PAY-003', 'demo_verified', 404.00, 'LKR', 'bank_transfer', 'paid', @d2, 1),
(4, 'DEMO-PAY-004', 'demo_verified', 161.00, 'LKR', 'qr_pay', 'paid', @d3, 1);

-- Notifications
INSERT INTO `notifications` (`type`, `title`, `message`, `link`) VALUES
('warning', 'Demo Data Active', 'Dashboard is currently showing clearly labelled DEMO DATA. Add real records or clear demo data in Settings once ready.', 'admin/settings/index.php'),
('info', 'Bus 04 Pending Fares', 'JAYATHISSA LANKA EXPRESS 04 (Colombo A/C Coach) is marked Coming Soon. Enter approved fares when finalised.', 'admin/buses/fares.php?bus_id=4');

SET FOREIGN_KEY_CHECKS = 1;
