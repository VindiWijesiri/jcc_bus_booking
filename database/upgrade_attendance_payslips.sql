-- JCC.LK - Staff Attendance, Auto-Sync from Daily Ops & Pay Slip Generator Schema
-- Safe, additive migration preserving all existing HR & payroll records.

CREATE TABLE IF NOT EXISTS staff_attendance (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id INT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    bus_id INT UNSIGNED NULL,
    operation_id BIGINT UNSIGNED NULL,
    status ENUM('present','half_day','absent','leave','off') NOT NULL DEFAULT 'present',
    daily_rate DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    source ENUM('daily_ops','manual') NOT NULL DEFAULT 'manual',
    notes VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_staff_work_date (staff_id, work_date),
    INDEX idx_att_date (work_date),
    INDEX idx_att_op (operation_id),
    CONSTRAINT fk_att_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_payslips (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payslip_ref VARCHAR(40) NOT NULL,
    staff_id INT UNSIGNED NOT NULL,
    pay_month CHAR(7) NOT NULL,
    salary_method ENUM('daily','monthly') NOT NULL DEFAULT 'monthly',
    rate_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    working_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    gross_salary DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    allowances DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    bonus DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_advances DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    other_deductions DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    net_payable DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    payment_method ENUM('cash','bank','cheque','card') NOT NULL DEFAULT 'cash',
    payment_ref VARCHAR(80) NULL,
    payment_status ENUM('draft','verified','paid') NOT NULL DEFAULT 'draft',
    paid_at DATETIME NULL,
    notes VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    verified_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_staff_pay_month (staff_id, pay_month),
    INDEX idx_ps_month (pay_month),
    CONSTRAINT fk_ps_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
