-- JCC.LK - Public "Our Team" Showcase Table
-- Safe, additive migration keeping private staff HR records strictly separated from public website profiles.

CREATE TABLE IF NOT EXISTS team_members (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id INT UNSIGNED NULL,
    full_name VARCHAR(150) NOT NULL,
    role_title VARCHAR(120) NOT NULL,
    category ENUM('leadership','driver','conductor','operations','technical','support') NOT NULL DEFAULT 'driver',
    bus_id INT UNSIGNED NULL,
    experience_years SMALLINT UNSIGNED NULL,
    languages VARCHAR(100) NULL DEFAULT 'Sinhala, English',
    public_phone VARCHAR(40) NULL,
    bio TEXT NULL,
    photo_path VARCHAR(255) NULL,
    display_order INT NOT NULL DEFAULT 10,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_team_cat (category),
    INDEX idx_team_active (is_active, display_order),
    CONSTRAINT fk_team_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE SET NULL,
    CONSTRAINT fk_team_bus FOREIGN KEY (bus_id) REFERENCES buses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
